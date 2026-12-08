<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Tenancy/Paystack.php';
require_once APPPATH . 'libraries/Tenancy/PlatformBilling.php';
require_once APPPATH . 'libraries/Tenancy/BillingInvoice.php';

/**
 * Gateway endpoints that must be reachable without a shop session (stage S9).
 *
 * Only the webhook lives here. The customer's browser return goes to the SHOP's
 * own host (`subscription/callback`), because that is where the customer is and
 * where their session cookie lives. Paystack, however, posts to one URL for the
 * whole platform, so it posts to the apex.
 *
 * Both paths end in `PlatformBilling::settle_gateway()`, which is idempotent on
 * the provider reference: a webhook that arrives after the browser already
 * settled the invoice changes nothing.
 *
 * Apex only. On a business host this controller is a 404 — a shop's domain must
 * never accept payment callbacks for another shop.
 */
class Billing extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        if (defined('SP_TENANT_KEY') && SP_TENANT_KEY !== '') {
            show_404();
        }

        $this->load->helper('url');
        $this->load->database();
        $this->ll = $this->load->database('landlord', TRUE);
    }

    /** @var CI_DB_driver */
    private $ll;

    /**
     * POST /billing/webhook — Paystack charge events.
     */
    public function webhook()
    {
        if (strtoupper((string) $this->input->method()) !== 'POST') {
            $this->plain(405, 'POST only');
            return;
        }

        $raw = file_get_contents('php://input');
        $raw = $raw === false ? '' : $raw;

        $signature = isset($_SERVER['HTTP_X_PAYSTACK_SIGNATURE'])
            ? (string) $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] : '';

        $paystack = new Paystack();

        if (!$paystack->signature_ok($raw, $signature)) {
            $this->plain(401, 'Invalid signature');
            return;
        }

        $event = json_decode($raw, true);

        if (!is_array($event) || !isset($event['event'])) {
            $this->plain(400, 'Unreadable event');
            return;
        }

        if ($event['event'] !== 'charge.success') {
            $this->plain(200, 'Ignored ' . $event['event']);
            return;
        }

        $data      = isset($event['data']) && is_array($event['data']) ? $event['data'] : array();
        $reference = isset($data['reference']) ? (string) $data['reference'] : '';
        $amount    = isset($data['amount']) ? ((int) $data['amount']) / 100 : 0.0;
        $fee       = isset($data['fees']) ? ((int) $data['fees']) / 100 : 0.0;

        // Our references are SP<invoice id>-<first 10 chars of the public token>.
        if (!preg_match('/^SP(\d+)-([a-f0-9]{10})$/', $reference, $m)) {
            $this->plain(200, 'Not one of our references');
            return;
        }

        $this->load->model('landlord/Invoice_model', 'invoices');
        $invoice = $this->invoices->get((int) $m[1]);

        if (empty($invoice)
            || substr((string) $invoice->public_token, 0, 10) !== $m[2]) {
            $this->plain(200, 'Unknown invoice');
            return;
        }

        $billing  = new BillingInvoice();
        $platform = new PlatformBilling();

        if (round($amount, 2) + 0.01 < $billing->outstanding($invoice)) {
            $this->ll->insert('billing_notices', array(
                'tenant_id'        => (int) $invoice->tenant_id,
                'invoice_id'       => (int) $invoice->id,
                'notice'           => 'gateway_mismatch',
                'channel'          => 'webhook',
                'sent_to'          => '',
                'status'           => 'failed',
                'detail'           => 'Webhook verified ' . number_format($amount, 2)
                                    . ' against ' . number_format($billing->outstanding($invoice), 2)
                                    . ' outstanding (' . $reference . ')',
                'created_datetime' => date('Y-m-d H:i:s'),
            ));

            $this->plain(400, 'Amount does not cover the invoice');
            return;
        }

        $result = $platform->settle_gateway($invoice, $reference, $amount, 'webhook', $fee);

        $this->plain($result['ok'] ? 200 : 400, $result['message']);
    }

    /**
     * A webhook answer is for the provider, not a browser: text, tiny, and
     * always a status code it can act on.
     *
     * @param int    $status
     * @param string $message
     */
    private function plain($status, $message)
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/plain; charset=UTF-8');
            header('Cache-Control: no-store');
        }

        echo $message;
    }
}
