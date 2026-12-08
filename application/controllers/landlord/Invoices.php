<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/Landlord_Controller.php';

/**
 * Platform invoices (landlord tier, stage S4).
 *
 *   GET  landlord/invoices              list + filters
 *   POST landlord/invoices/generate     bill the period already sold to a tenant
 *   POST landlord/invoices/renew        sell the NEXT period and bill it
 *   POST landlord/invoices/mark_paid    record a bank transfer (reference required)
 *   POST landlord/invoices/void         cancel an unpaid invoice (number is kept)
 *
 * Invoice-first billing (§10): the normal payment is a transfer, so a payment
 * without a reference is refused — it could not be reconciled.
 */
class Invoices extends Landlord_Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->load->model('landlord/Invoice_model', 'invoices');
        $this->load->model('landlord/Tenant_model', 'tenants');
        $this->load->model('landlord/Plan_model', 'plans');
        $this->load->model('landlord/Subscription_model', 'subscriptions');
        $this->load->model('landlord/Audit_model', 'audit_log');
    }

    public function index()
    {
        $q      = trim((string) $this->input->get('q'));
        $status = trim((string) $this->input->get('status'));

        $data = array(
            'page'      => 'invoices',
            'operator'  => $this->ll_user,
            'invoices'  => $this->invoices->search($q, $status),
            'totals'    => $this->invoices->totals(),
            'q'         => $q,
            'status'    => $status,
            'statuses'  => array('issued', 'paid', 'void'),
        );

        $this->load->view('landlord/layout/header', $data);
        $this->load->view('landlord/invoices/index', $data);
        $this->load->view('landlord/layout/footer', $data);
    }

    /**
     * Bill the period a tenant is already on (first invoice, or a re-issue
     * after a void).
     */
    public function generate()
    {
        $this->post_only();

        $tenant = $this->tenants->get((int) api_input('tenant_id'));

        if (empty($tenant)) {
            $this->respond(false, 'That business does not exist.');
        }

        if (!empty($this->invoices->open_for_tenant($tenant->id))) {
            $this->respond(false, 'This business already has an unpaid invoice. Settle or void it first.');
        }

        $current = $this->subscriptions->current($tenant->id);

        if (!empty($current)) {
            if ($this->invoices->is_billed($current->id)) {
                $this->respond(false, 'That agreement is already invoiced.');
            }

            $price    = (float) $current->price_snapshot;
            $currency = empty($current->currency) ? 'NGN' : $current->currency;
            $cycle    = $current->billing_cycle;
            $sub_id   = $current->id;
        } elseif (!empty($tenant->plan_id) && ($plan = $this->plans->get($tenant->plan_id))) {
            $price    = (float) $plan->price_monthly;
            $currency = empty($plan->currency) ? 'NGN' : $plan->currency;
            $cycle    = 'monthly';
            $sub_id   = null;
        } else {
            $this->respond(false, 'This business has no plan and no agreement, so there is nothing to bill yet.');
        }

        $days         = ($cycle === 'yearly') ? 365 : 30;
        $period_start = !empty($current) && !empty($current->period_start) ? $current->period_start : date('Y-m-d');
        $period_end   = !empty($current) && !empty($current->period_end)
            ? $current->period_end
            : date('Y-m-d', strtotime('+' . ($days - 1) . ' days'));

        // Itemised since S9: the document names what is being bought, and VAT /
        // the due date come from platform settings rather than being typed in.
        require_once APPPATH . 'libraries/Tenancy/BillingInvoice.php';
        $billing = new BillingInvoice();

        $plan_label = !empty($current) ? $current->plan_name
            : (!empty($plan) ? $plan->name : 'Subscription');

        $created = $billing->create(array(
            'tenant_id'       => $tenant->id,
            'subscription_id' => $sub_id,
            'currency'        => $currency,
            'issued_date'     => date('Y-m-d'),
            'period_start'    => $period_start,
            'period_end'      => $period_end,
            'note'            => 'Pays ' . $period_start . ' to ' . $period_end,
            'created_user_id' => (int) $this->ll_user->id,
        ), array(
            array(
                'description' => 'Plan ' . $plan_label . ' — ' . $cycle
                    . ' (' . $period_start . ' to ' . $period_end . ')',
                'quantity'    => 1,
                'unit_price'  => (float) $price,
            ),
        ));

        if (empty($created['ok'])) {
            $this->respond(false, $created['message']);
        }

        $id      = (int) $created['id'];
        $invoice = $created['invoice'];

        $this->audit('invoice.created', 'invoice', $id,
            'Issued ' . $invoice->invoice_no . ' to ' . $tenant->name . ' for ' . number_format((float) $invoice->total, 2));

        $this->respond(true, 'Invoice ' . $invoice->invoice_no . ' issued.',
            array('id' => $id, 'invoice_no' => $invoice->invoice_no),
            base_url('landlord/tenant/' . $tenant->id));
    }

    /**
     * Sell the next period: a new subscription row (price snapshot) plus its
     * invoice. The period starts the day after the last one ends.
     */
    public function renew()
    {
        $this->post_only();

        $tenant = $this->tenants->get((int) api_input('tenant_id'));

        if (empty($tenant)) {
            $this->respond(false, 'That business does not exist.');
        }

        if ($tenant->status === 'closed') {
            $this->respond(false, 'A closed business cannot be renewed.');
        }

        $current = $this->subscriptions->current($tenant->id);

        $plan_id = (int) api_input('plan_id');
        if ($plan_id <= 0 && !empty($current)) {
            $plan_id = (int) $current->plan_id;
        }
        if ($plan_id <= 0 && !empty($tenant->plan_id)) {
            $plan_id = (int) $tenant->plan_id;
        }

        $plan = $this->plans->get($plan_id);

        if (empty($plan)) {
            $this->respond(false, 'Choose a plan for this business first.');
        }

        $cycle = ((string) api_input('cycle') === 'yearly') ? 'yearly' : 'monthly';

        $this->load->library('Tenancy/PlatformBilling', null, 'platform_billing');
        $sold = $this->platform_billing->sell_period(
            $tenant, $plan, $cycle, (int) $this->ll_user->id, 'Renewal sold from the console'
        );

        $this->audit('subscription.renewed', 'tenant', $tenant->id,
            'Sold ' . $plan->name . ' (' . $cycle . ') for ' . $tenant->name
            . '; invoice ' . $sold['invoice']->invoice_no
            . '; term ' . $sold['period_start'] . ' to ' . $sold['period_end'] . ' starts on payment');

        $this->respond(true, 'Invoice ' . $sold['invoice']->invoice_no . ' issued for '
                . $sold['period_start'] . ' to ' . $sold['period_end']
                . '. The term starts when the payment is recorded.',
            array(
                'subscription_id' => $sold['subscription_id'],
                'invoice_no'      => $sold['invoice']->invoice_no,
                'period_start'    => $sold['period_start'],
                'period_end'      => $sold['period_end'],
            ),
            base_url('landlord/tenant/' . $tenant->id));
    }

    /**
     * Issue a numbered credit note against an invoice.
     *
     * Used when we billed the wrong amount (a plan changed mid-term, a good-will
     * gesture, a duplicate charge). The invoice document never changes; the note
     * does, and the ledger records both.
     */
    public function credit()
    {
        $this->post_only();

        $id     = (int) api_input('id');
        $amount = (float) api_input('amount');
        $reason = trim((string) api_input('reason'));

        $invoice = $this->invoices->get($id);

        if (empty($invoice)) {
            $this->respond(false, 'That invoice does not exist.');
        }

        if ($amount <= 0) {
            $this->respond(false, 'Enter a credit greater than zero.');
        }

        $this->load->library('Tenancy/PlatformBilling', null, 'platform_billing');
        $result = $this->platform_billing->apply_credit($id, $amount, $reason, (int) $this->ll_user->id);

        if (empty($result['ok'])) {
            $this->respond(false, $result['message']);
        }

        $this->audit('billing.credit_note', 'invoice', $id,
            $result['note_no'] . ': ' . number_format($amount, 2)
            . ' credited against ' . $invoice->invoice_no
            . ($reason !== '' ? ' — ' . $reason : ''));

        $this->respond(true, $result['message'], array(
            'note_no'    => $result['note_no'],
            'period_end' => $result['period_end'],
        ));
    }

    /**
     * A printable invoice or receipt for the operator, using the same document
     * the shop sees (one renderer, one layout, one verification code).
     *
     * @param int $id
     */
    public function print_invoice($id = 0)    {
        require_once APPPATH . 'libraries/Tenancy/BillingInvoice.php';

        $billing = new BillingInvoice();
        $doc     = $billing->document((int) $id);

        if (empty($doc)) {
            show_404();
        }

        $tenant = $this->tenants->get($doc['invoice']->tenant_id);

        $this->load->view('subscription_document', array(
            'tenant'     => $tenant,
            'doc'        => $doc,
            'code'       => $billing->verify_code($doc['invoice']),
            'settings'   => $doc['settings'],
            'bank_lines' => $doc['settings']->bank_lines(),
            'receipt'    => ($doc['invoice']->status === 'paid'),
        ));
    }

    /**
     * Record a bank transfer against an unpaid invoice.
     */
    public function mark_paid()
    {
        $this->post_only();

        $id        = (int) api_input('id');
        $reference = trim((string) api_input('reference'));
        $paid_date = trim((string) api_input('paid_date'));

        $invoice = $this->invoices->get($id);

        if (empty($invoice)) {
            $this->respond(false, 'That invoice does not exist.');
        }

        if ($invoice->status === 'paid') {
            $this->respond(false, 'That invoice is already marked paid.');
        }

        if ($invoice->status === 'void') {
            $this->respond(false, 'A void invoice cannot be paid. Issue a new one instead.');
        }

        if (strlen($reference) < 3) {
            $this->respond(false, 'Enter the bank transfer reference: a payment without one cannot be reconciled.');
        }

        if ($paid_date === '' || strtotime($paid_date) === false) {
            $paid_date = date('Y-m-d');
        } else {
            $paid_date = date('Y-m-d', strtotime($paid_date));
        }

        // One settlement path: the invoice is marked paid AND the paid term is
        // started in the same place (copied from PaySync's Settlement class), so
        // a later gateway callback cannot settle the money and forget the term.
        $this->load->library('Tenancy/PlatformBilling', null, 'platform_billing');
        $settled = $this->platform_billing->settle((int) $invoice->tenant_id, $id, $reference, $paid_date);

        if (!$settled['ok']) {
            $this->respond(false, $settled['message']);
        }

        $this->audit('invoice.paid', 'invoice', $id,
            'Recorded ' . $invoice->invoice_no . ' as paid on ' . $paid_date
            . ' (ref ' . $reference . ') for ' . $invoice->tenant_name
            . (empty($settled['period_end']) ? '' : '; period ends ' . $settled['period_end']));

        $this->respond(true, 'Payment recorded against ' . $invoice->invoice_no . '.'
                . (empty($settled['period_end']) ? '' : ' The paid term now ends ' . $settled['period_end'] . '.'),
            array('status' => 'paid', 'paid_date' => $paid_date, 'period_end' => $settled['period_end']));
    }

    /**
     * Cancel an unpaid invoice. The number stays used and the row stays visible.
     */
    public function void()
    {
        $this->post_only();

        $id      = (int) api_input('id');
        $invoice = $this->invoices->get($id);

        if (empty($invoice)) {
            $this->respond(false, 'That invoice does not exist.');
        }

        if (!$this->invoices->void($id)) {
            $this->respond(false, 'Only an issued invoice can be voided.');
        }

        $this->audit('invoice.voided', 'invoice', $id,
            'Voided ' . $invoice->invoice_no . ' for ' . $invoice->tenant_name);

        $this->respond(true, 'Invoice ' . $invoice->invoice_no . ' voided. The number is kept.');
    }

    /* ------------------------------------------------------------------ */

    private function post_only()
    {
        if ($this->input->method() !== 'post') {
            show_error('Method not allowed.', 405);
        }
    }
}
