<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/Landlord_Controller.php';
require_once APPPATH . 'libraries/Tenancy/PlatformBilling.php';
require_once APPPATH . 'libraries/Tenancy/BillingInvoice.php';
require_once APPPATH . 'libraries/Tenancy/BillingNotifier.php';
require_once APPPATH . 'libraries/Tenancy/BillingSettings.php';

/**
 * Payment claims — the shop's side of a bank transfer, answered (stage S9).
 *
 * The edus pattern: the customer may TELL us they paid, but money is only
 * recorded when an operator confirms it against the bank. Approving a claim
 * calls the same settlement path as every other payment, so the invoice, the
 * period and the shop's status move together.
 *
 *   GET  landlord/claims              pending + recent
 *   POST landlord/claims/approve/{id} record the money and answer the shop
 *   POST landlord/claims/decline/{id} refuse it with a reason
 *   GET  landlord/claims/proof/{id}   the uploaded slip (signed-in operators only)
 */
class Claims extends Landlord_Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->load->model('landlord/Invoice_model', 'invoices');
        $this->load->model('landlord/Tenant_model', 'tenants');
    }

    public function index()
    {
        $pending = $this->ll->query(
            'SELECT c.*, t.name AS tenant_name, t.tenant_key, i.invoice_no, i.total, i.amount_paid'
            . ' FROM billing_claims c'
            . ' JOIN tenants t ON t.id = c.tenant_id'
            . ' JOIN invoices i ON i.id = c.invoice_id'
            . ' WHERE c.status = \'pending\' ORDER BY c.id ASC'
        )->result();

        $recent = $this->ll->query(
            'SELECT c.*, t.name AS tenant_name, t.tenant_key, i.invoice_no'
            . ' FROM billing_claims c'
            . ' JOIN tenants t ON t.id = c.tenant_id'
            . ' JOIN invoices i ON i.id = c.invoice_id'
            . ' WHERE c.status <> \'pending\' ORDER BY c.id DESC LIMIT 40'
        )->result();

        $data = array(
            'page'     => 'claims',
            'operator' => $this->ll_user,
            'pending'  => $pending,
            'recent'   => $recent,
        );

        $this->load->view('landlord/layout/header', $data);
        $this->load->view('landlord/claims/index', $data);
        $this->load->view('landlord/layout/footer', $data);
    }

    /**
     * @param int $id
     */
    public function approve($id = 0)
    {
        $this->post_only();

        $claim = $this->claim($id);

        if ($claim->status !== 'pending') {
            $this->respond(false, 'That claim has already been answered.');
        }

        $invoice = $this->invoices->get($claim->invoice_id);

        if (empty($invoice) || (int) $invoice->tenant_id !== (int) $claim->tenant_id) {
            $this->respond(false, 'The invoice for this claim no longer matches.');
        }

        if ($invoice->status === 'void') {
            $this->respond(false, 'That invoice was voided. Issue a new invoice instead.');
        }

        $platform = new PlatformBilling();

        $reference = trim((string) $claim->reference);
        $reference = ($reference === '' ? 'claim' : $reference) . ' · claim #' . (int) $claim->id;

        $result = $platform->settle(
            (int) $claim->tenant_id,
            (int) $claim->invoice_id,
            $reference,
            date('Y-m-d'),
            $claim->method,
            (float) $claim->amount
        );

        if (empty($result['ok'])) {
            $this->respond(false, $result['message']);
        }

        $this->review($claim, 'approved', '');

        $this->audit('billing.claim_approved', 'invoice', (int) $claim->invoice_id,
            'Claim #' . (int) $claim->id . ' approved: ' . number_format((float) $claim->amount, 2));

        $this->notify_shop($claim, 'claim_approved',
            'Payment confirmed — ' . $invoice->invoice_no,
            array(
                'We have confirmed your payment of ' . number_format((float) $claim->amount, 2) . ' against '
                . $invoice->invoice_no . '.',
                'Thank you. Your account is up to date with the period shown on the invoice.',
            ));

        $this->respond(true, 'Payment recorded and the shop has been told.', array(
            'invoice_status' => $result['invoice'] ? $result['invoice']->status : 'issued',
            'period_end'     => $result['period_end'],
        ));
    }

    /**
     * @param int $id
     */
    public function decline($id = 0)
    {
        $this->post_only();

        $claim = $this->claim($id);

        if ($claim->status !== 'pending') {
            $this->respond(false, 'That claim has already been answered.');
        }

        $note = trim((string) api_input('note'));

        if ($note === '') {
            $this->respond(false, 'Say why it was declined — the shop sees this sentence.');
        }

        $this->review($claim, 'declined', $note);

        $this->audit('billing.claim_declined', 'invoice', (int) $claim->invoice_id,
            'Claim #' . (int) $claim->id . ' declined: ' . $note);

        $this->notify_shop($claim, 'claim_declined',
            'We could not match your payment',
            array(
                'We looked for the payment you reported and could not match it to the invoice.',
                'Reason: ' . $note,
                'If you believe this is wrong, reply with the bank receipt and we will check again.',
            ));

        $this->respond(true, 'Claim declined and the shop has been told.');
    }

    /**
     * Serve the uploaded slip. Operators only (the base controller guarantees
     * that) and never outside the proof folder.
     *
     * @param int $id
     */
    public function proof($id = 0)
    {
        $claim = $this->claim($id);

        $relative = (string) $claim->proof_path;

        if ($relative === '') {
            show_404();
        }

        $root = realpath(FCPATH . 'assets/upload/billing_proofs');
        $path = realpath(FCPATH . $relative);

        if ($root === false || $path === false || strpos($path, $root) !== 0 || !is_file($path)) {
            show_404();
        }

        $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $type = 'application/octet-stream';

        if ($ext === 'pdf') {
            $type = 'application/pdf';
        } elseif (in_array($ext, array('jpg', 'jpeg'), true)) {
            $type = 'image/jpeg';
        } elseif ($ext === 'png') {
            $type = 'image/png';
        }

        header('Content-Type: ' . $type);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline; filename="' . basename($path) . '"');
        header('X-Content-Type-Options: nosniff');

        readfile($path);
        exit;
    }

    /* ------------------------------------------------------------------ */

    /**
     * @param int $id
     * @return object
     */
    private function claim($id)
    {
        $claim = $this->ll->where('id', (int) $id)->get('billing_claims')->row();

        if (empty($claim)) {
            $this->respond(false, 'No such claim.');
        }

        return $claim;
    }

    /**
     * @param object $claim
     * @param string $status
     * @param string $note
     */
    private function review($claim, $status, $note)
    {
        $this->ll->where('id', (int) $claim->id)->update('billing_claims', array(
            'status'      => $status,
            'reviewed_by' => (string) ($this->ll_user ? $this->ll_user->email : 'operator'),
            'reviewed_at' => date('Y-m-d H:i:s'),
            'review_note' => $note === '' ? null : substr($note, 0, 255),
        ));
    }

    /**
     * @param object $claim
     * @param string $notice
     * @param string $subject
     * @param array  $paragraphs
     */
    private function notify_shop($claim, $notice, $subject, array $paragraphs)
    {
        $tenant = $this->tenants->get($claim->tenant_id);

        if (empty($tenant)) {
            return;
        }

        $invoice = $this->invoices->get($claim->invoice_id);
        $notifier = new BillingNotifier();

        $notifier->send(
            $tenant,
            $notice,
            $subject,
            $notifier->body(
                $subject,
                $paragraphs,
                array(
                    'Business' => $tenant->name,
                    'Invoice'  => $invoice ? $invoice->invoice_no : '',
                    'Amount'   => number_format((float) $claim->amount, 2),
                ),
                'Open billing',
                $this->shop_url($tenant->tenant_key)
            ),
            (int) $claim->invoice_id
        );
    }

    /**
     * @param string $key
     * @return string
     */
    private function shop_url($key)
    {
        $base   = getenv('SP_BASE_DOMAIN');
        $base   = ($base === false || $base === '') ? 'salepoint.ng' : $base;
        $scheme = getenv('SP_ENV') === 'production' ? 'https' : 'http';

        return $scheme . '://' . $key . '.' . $base . '/subscription';
    }

    private function post_only()
    {
        if (strtoupper((string) $this->input->method()) !== 'POST') {
            $this->respond(false, 'This action must be sent as a POST request.');
        }
    }
}
