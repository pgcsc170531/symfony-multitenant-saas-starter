<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Tenancy/BillingInvoice.php';
require_once APPPATH . 'libraries/Tenancy/BillingSettings.php';
require_once APPPATH . 'libraries/Tenancy/PlatformBilling.php';
require_once APPPATH . 'libraries/Tenancy/Paystack.php';
require_once APPPATH . 'libraries/Tenancy/PlanLimits.php';

/**
 * The shop's own billing desk (stage S9).
 *
 * Until this existed a business could not see its plan, its period, its
 * invoices or its receipts — it learned about money only when the console
 * suspended it. This is the other half of the conversation the references
 * model (edus `Tenant/SubscriptionController`): what am I on, what do I owe,
 * how do I pay, prove it, and what did I pay before.
 *
 * It is deliberately NOT an admin screen: the shop cannot change its plan or
 * price here. It can pay, claim a bank transfer with evidence, and download the
 * documents. Changing a plan stays an operator act, because a price is not
 * something a tenant should be able to edit.
 *
 * Routes (all on the business host):
 *   GET  subscription                 plan, period, invoices, pay
 *   GET  subscription/invoice/{id}    printable invoice / receipt
 *   POST subscription/claim           "I have paid" + proof upload (JSON)
 *   POST subscription/pay             start an online payment (JSON)
 *   GET  subscription/callback        return from the gateway
 */
class Subscription extends CI_Controller
{
    /** Roles allowed to see the shop's billing (super admin / admin / manager). */
    const MAX_ROLE = 3;

    /** @var CI_DB_driver registry */
    private $ll;

    /** @var object tenant row */
    private $tenant;

    public function __construct()
    {
        parent::__construct();

        $this->load->library('session');
        $this->load->helper(array('url', 'form', 'api'));
        $this->load->database();
        $this->load->model('Constant_model');

        $this->ll = $this->load->database('landlord', TRUE);

        if (empty($this->session->userdata('user_id'))) {
            redirect(base_url(), 'refresh');
        }

        if ((int) $this->session->userdata('user_role') > self::MAX_ROLE) {
            show_error('Your role does not include billing.', 403);
        }

        if (!defined('SP_TENANT_KEY') || SP_TENANT_KEY === '') {
            show_404();
        }

        $this->tenant = $this->ll->where('tenant_key', SP_TENANT_KEY)->get('tenants')->row();

        if (empty($this->tenant)) {
            show_404();
        }
    }

    /* ===================================================================== */
    /* The page                                                              */
    /* ===================================================================== */

    public function index()
    {
        $billing  = new BillingInvoice();
        $settings = new BillingSettings();
        $gateway  = new Paystack();

        $this->load->model('landlord/Subscription_model', 'subscriptions');
        $this->load->model('landlord/Plan_model', 'plans');
        $this->load->model('landlord/Invoice_model', 'invoices');

        $current = $this->subscriptions->current($this->tenant->id);
        $plan    = !empty($this->tenant->plan_id) ? $this->plans->get($this->tenant->plan_id) : null;

        $invoices = $this->invoices->for_tenant($this->tenant->id);
        $open     = $billing->open_invoices($this->tenant->id);

        $outstanding = 0.0;
        foreach ($open as $invoice) {
            $outstanding += $billing->outstanding($invoice);
        }

        $claims = $this->ll->where('tenant_id', (int) $this->tenant->id)
                            ->order_by('id', 'DESC')->limit(20)
                            ->get('billing_claims')->result();

        $data = array(
            'tenant'      => $this->tenant,
            'plan'        => $plan,
            'current'     => $current,
            'invoices'    => $invoices,
            'open'        => $open,
            'outstanding' => $outstanding,
            'claims'      => $claims,
            'settings'    => $settings,
            'bank_lines'  => $settings->bank_lines(),
            'online'      => $gateway->enabled(),
            'gateway_mode'=> $gateway->key_mode(),
            'days_left'   => $this->days_left($current),
            'trial_ends'  => $this->tenant->trial_ends,
            'suspended'   => ($this->tenant->status === 'suspended'),
            'reason'      => (string) $this->tenant->status_reason,
        );

        $this->load->view('subscription', $data);
    }

    /**
     * A printable invoice or receipt. The verification code is allocated once
     * per invoice, so a reprint matches the copy already filed.
     *
     * @param int $id
     */
    public function invoice($id = 0)
    {
        $billing = new BillingInvoice();
        $invoice = $billing->document((int) $id);

        if (empty($invoice) || (int) $invoice['invoice']->tenant_id !== (int) $this->tenant->id) {
            show_404();
        }

        $data = array(
            'tenant'  => $this->tenant,
            'doc'     => $invoice,
            'code'    => $billing->verify_code($invoice['invoice']),
            'settings'=> $invoice['settings'],
            'bank_lines' => $invoice['settings']->bank_lines(),
            'receipt' => ($invoice['invoice']->status === 'paid'),
        );

        $this->load->view('subscription_document', $data);
    }

    /* ===================================================================== */
    /* Claiming a bank transfer                                              */
    /* ===================================================================== */

    public function claim()
    {
        if (strtoupper((string) $this->input->method()) !== 'POST') {
            $this->respond(false, 'This action must be sent as a POST request.');
        }

        $billing = new BillingInvoice();

        $invoice_id = (int) $this->input->post('invoice_id');
        $invoice    = $billing->document($invoice_id);

        if (empty($invoice) || (int) $invoice['invoice']->tenant_id !== (int) $this->tenant->id) {
            $this->respond(false, 'That invoice does not belong to this shop.');
        }

        if ($invoice['invoice']->status !== 'issued') {
            $this->respond(false, 'That invoice is already settled.');
        }

        $amount    = round((float) $this->input->post('amount'), 2);
        $reference = trim((string) $this->input->post('reference'));
        $note      = trim((string) $this->input->post('note'));
        $method    = (string) $this->input->post('method');

        if (!in_array($method, array('transfer', 'cash', 'card', 'other'), true)) {
            $method = 'transfer';
        }

        if ($amount <= 0) {
            $this->respond(false, 'Enter the amount you paid.');
        }

        $outstanding = $billing->outstanding($invoice['invoice']);

        if ($amount > $outstanding + 0.01) {
            $this->respond(false, 'The amount is more than this invoice. Pay ' . number_format($outstanding, 2) . ' or less.');
        }

        if ($reference === '') {
            $this->respond(false, 'Enter the bank reference or teller number — without it the payment cannot be matched.');
        }

        $pending = $this->ll->where('invoice_id', (int) $invoice['invoice']->id)
                             ->where('status', 'pending')
                             ->count_all_results('billing_claims');

        if ($pending > 0) {
            $this->respond(false, 'A claim for this invoice is already waiting for review. We will answer it shortly.');
        }

        /* Proof is optional but strongly encouraged; a claim without evidence
           is still better than a phone call nobody wrote down. */
        $proof = $this->store_proof($this->tenant->tenant_key);

        $this->ll->insert('billing_claims', array(
            'tenant_id'        => (int) $this->tenant->id,
            'invoice_id'       => (int) $invoice['invoice']->id,
            'amount'           => number_format($amount, 2, '.', ''),
            'method'           => $method,
            'reference'        => substr($reference, 0, 120),
            'proof_path'       => $proof,
            'note'             => $note === '' ? null : substr($note, 0, 255),
            'status'           => 'pending',
            'created_datetime' => date('Y-m-d H:i:s'),
        ));

        $claim_id = (int) $this->ll->insert_id();

        // Tell the operator immediately; a claim nobody notices is worse than
        // no claim form at all.
        require_once APPPATH . 'libraries/Tenancy/BillingNotifier.php';
        $notifier = new BillingNotifier();
        $settings = new BillingSettings();

        $to = $settings->get('company_email');

        if ($to !== '') {
            $notifier->send(
                (object) array(
                    'id' => (int) $this->tenant->id,
                    'name' => 'Platform team',
                    'tenant_key' => $this->tenant->tenant_key,
                    'contact_email' => $to,
                ),
                'claim_submitted',
                'Payment claim: ' . $invoice['invoice']->invoice_no . ' from ' . $this->tenant->name,
                $notifier->body(
                    'A shop says it has paid',
                    array(
                        $this->tenant->name . ' submitted a claim for ' . $invoice['invoice']->invoice_no . '.',
                        'Reference: ' . $reference . ' — amount ' . $settings->get('currency', 'NGN') . ' ' . number_format($amount, 2) . '.',
                        'Review it in the console under Billing → Claims.',
                    ),
                    array('Shop' => $this->tenant->tenant_key, 'Invoice' => $invoice['invoice']->invoice_no),
                    'Open claims',
                    $this->console_url('/landlord/claims')
                ),
                (int) $invoice['invoice']->id
            );
        }

        $this->respond(true, 'Thank you — we will confirm your payment and update the invoice.', array(
            'claim_id' => $claim_id,
            'redirect' => base_url('subscription'),
        ));
    }

    /* ===================================================================== */
    /* Paying online                                                         */
    /* ===================================================================== */

    public function pay()
    {
        if (strtoupper((string) $this->input->method()) !== 'POST') {
            $this->respond(false, 'This action must be sent as a POST request.');
        }

        $gateway = new Paystack();

        if (!$gateway->enabled()) {
            $this->respond(false, 'Online payment is not available. Use the bank details on the invoice.');
        }

        $billing = new BillingInvoice();
        $doc     = $billing->document((int) api_input('invoice_id'));

        if (empty($doc) || (int) $doc['invoice']->tenant_id !== (int) $this->tenant->id) {
            $this->respond(false, 'That invoice does not belong to this shop.');
        }

        $invoice     = $doc['invoice'];
        $outstanding = $billing->outstanding($invoice);

        if ($outstanding <= 0) {
            $this->respond(false, 'There is nothing left to pay on this invoice.');
        }

        $email = (string) $this->session->userdata('user_email');

        $reference = 'SP' . (int) $invoice->id . '-' . substr((string) $invoice->public_token, 0, 10);

        $init = $gateway->init(
            $reference,
            $outstanding,
            $email,
            base_url('subscription/callback?invoice=' . (int) $invoice->id . '&token=' . substr((string) $invoice->public_token, 0, 10)),
            array('invoice' => $invoice->invoice_no, 'tenant' => $this->tenant->tenant_key)
        );

        if (!$init['ok']) {
            $this->respond(false, $init['message']);
        }

        $this->respond(true, 'Opening the payment page…', array('authorization_url' => $init['authorization_url']));
    }

    /**
     * Return from the gateway. The amount is verified server-side against the
     * invoice before a single row is written.
     */
    public function callback()
    {
        $gateway = new Paystack();

        $reference = trim((string) $this->input->get('reference'));
        $reference = $reference === '' ? trim((string) $this->input->get('trxref')) : $reference;

        $invoice_id = (int) $this->input->get('invoice');
        $token      = (string) $this->input->get('token');

        $billing = new BillingInvoice();
        $invoice = $billing->document($invoice_id);

        if (empty($invoice)
            || (int) $invoice['invoice']->tenant_id !== (int) $this->tenant->id
            || substr((string) $invoice['invoice']->public_token, 0, 10) !== $token) {
            show_error('That payment reference could not be matched to this shop.', 400);
        }

        if (!$gateway->enabled()) {
            show_error('Online payment is not enabled.', 400);
        }

        $verified = $gateway->verify($reference);

        if (!$verified['ok']) {
            redirect(base_url('subscription?pay=failed'), 'refresh');
        }

        $this->settle_gateway_payment($invoice['invoice'], $reference, $verified['amount'], 'Paystack', $verified['fee']);

        redirect(base_url('subscription?pay=ok'), 'refresh');
    }

    /**
     * Shared by the callback here and by the webhook on the apex host.
     *
     * @param object $invoice
     * @param string $reference
     * @param float  $amount  verified amount in major units
     * @param string $actor
     * @return array{ok:bool,message:string}
     */
    public function settle_gateway_payment($invoice, $reference, $amount, $actor, $fee = 0.0)
    {
        $billing = new BillingInvoice();

        // A verified amount below the balance is a failed payment wearing a
        // success status; leave a trace instead of banking it.
        if (round((float) $amount, 2) + 0.01 < $billing->outstanding($invoice)) {
            $this->ll->insert('billing_notices', array(
                'tenant_id'        => (int) $invoice->tenant_id,
                'invoice_id'       => (int) $invoice->id,
                'notice'           => 'gateway_mismatch',
                'channel'          => 'gateway',
                'sent_to'          => '',
                'status'           => 'failed',
                'detail'           => 'Verified ' . number_format((float) $amount, 2)
                                    . ' against ' . number_format($billing->outstanding($invoice), 2)
                                    . ' outstanding (' . $reference . ')',
                'created_datetime' => date('Y-m-d H:i:s'),
            ));
        }

        $platform = new PlatformBilling();
        $result   = $platform->settle_gateway($invoice, $reference, $amount, $actor, $fee);

        return array('ok' => $result['ok'], 'message' => $result['message']);
    }

    /* ===================================================================== */
    /* Helpers                                                               */
    /* ===================================================================== */

    /**
     * @param object|null $current
     * @return int|null
     */
    private function days_left($current)
    {
        $end = null;

        if (!empty($current) && !empty($current->period_end)) {
            $end = $current->period_end;
        } elseif (!empty($this->tenant->trial_ends)) {
            $end = $this->tenant->trial_ends;
        }

        if ($end === null) {
            return null;
        }

        return (int) floor((strtotime($end . ' 00:00:00') - strtotime(date('Y-m-d') . ' 00:00:00')) / 86400);
    }

    /**
     * Optional proof-of-payment file. Kept outside the web root's executable
     * paths and served only through the console.
     *
     * @param string $tenant_key
     * @return string|null relative path
     */
    private function store_proof($tenant_key)
    {
        if (empty($_FILES['proof']['name'])) {
            return null;
        }

        $dir = FCPATH . 'assets/upload/billing_proofs/' . preg_replace('/[^a-z0-9_-]/', '', strtolower($tenant_key));

        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            return null;
        }

        $name = $_FILES['proof']['name'];
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (!in_array($ext, array('pdf', 'jpg', 'jpeg', 'png'), true)) {
            return null;
        }

        if ((int) $_FILES['proof']['size'] > 4 * 1024 * 1024) {
            return null;
        }

        $file = 'claim-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;

        if (!@move_uploaded_file($_FILES['proof']['tmp_name'], $dir . '/' . $file)) {
            return null;
        }

        return 'assets/upload/billing_proofs/' . basename($dir) . '/' . $file;
    }

    /**
     * @param string $path
     * @return string
     */
    private function console_url($path)
    {
        $base   = getenv('SP_BASE_DOMAIN');
        $base   = ($base === false || $base === '') ? 'salepoint.ng' : $base;
        $hosts  = getenv('SP_LANDLORD_HOSTS');
        $host   = 'app.' . $base;

        if ($hosts !== false && trim($hosts) !== '') {
            $list = array_filter(array_map('trim', explode(',', $hosts)));
            if ($list) {
                $host = reset($list);
            }
        }

        $scheme = getenv('SP_ENV') === 'production' ? 'https' : 'http';

        return $scheme . '://' . $host . $path;
    }

    /**
     * @param bool   $success
     * @param string $message
     * @param mixed  $data
     * @param string $redirect
     */
    private function respond($success, $message, $data = null, $redirect = null)
    {
        api_response($success, $message, $data, $redirect);

        $ci = &get_instance();
        $ci->output->_display();
        exit;
    }
}
