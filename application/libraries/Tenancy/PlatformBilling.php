<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Platform billing operations (landlord tier) — the ONE place that sells a
 * period and the ONE place that settles an invoice.
 *
 * Why a library and not two controller methods: selling a period raises an
 * agreement AND an invoice, and settling it marks the invoice AND starts the
 * clock. Two implementations of "what does this plan cost / when does the term
 * begin" is how a console renewal and a future gateway callback end up
 * disagreeing about the same month. The shape is copied from the PaySync
 * reference (`Landlord\Billing\OrganisationBilling::assignPlan()` and
 * `Settlement::markPaid()`), reduced to what this product needs today.
 *
 * Two rules it exists to enforce:
 *
 *  1. AN UNPAID PERIOD HAS NO DATES. The agreement opens as `past_due`; the
 *     invoice states the term the payment buys; `settle()` copies it onto the
 *     subscription. A term dated from an unpaid invoice sells the customer less
 *     than they are paying for.
 *  2. THE TERM STARTS AT THE LATER OF payment day and the day the previous term
 *     ends, so paying early never loses days and paying late is not back-dated.
 *
 * Stage S4 (reconciled with the PaySync reference on 2026-12-05).
 */
class PlatformBilling
{
    /** @var CI_Controller */
    private $ci;

    /** @var BillingInvoice */
    private $billing;

    public function __construct()
    {
        $this->ci = &get_instance();
        $this->ci->load->model('landlord/Invoice_model', 'invoices');
        $this->ci->load->model('landlord/Subscription_model', 'subscriptions');
        $this->ci->load->model('landlord/Tenant_model', 'tenants');

        require_once APPPATH . 'libraries/Tenancy/BillingInvoice.php';
        $this->billing = new BillingInvoice();
    }

    /**
     * Sell a period: close the open agreement, open a new `past_due` one with no
     * dates, and raise the invoice that states the term the payment will buy.
     *
     * The invoice is itemised (stage S9): the plan is a line, and a mid-term
     * change carries the unused days of the old period as a negative line, so
     * the customer can see the credit instead of being told about it.
     *
     * @param object $tenant tenants row
     * @param object $plan   active plans row
     * @param string $cycle  monthly|yearly
     * @param int    $user_id operator id (audit trail on the invoice)
     * @param string $note
     * @param float  $credit unused-days credit to apply (see BillingInvoice::proration_credit)
     * @return array
     */
    public function sell_period($tenant, $plan, $cycle, $user_id, $note = '', $credit = 0.0)
    {
        $cycle = ($cycle === 'yearly') ? 'yearly' : 'monthly';
        $days  = ($cycle === 'yearly') ? 365 : 30;
        $price = ($cycle === 'yearly') ? $plan->price_yearly : $plan->price_monthly;

        // Where the bought term will begin. Read BEFORE the new agreement is
        // opened, because opening it closes the current one.
        $current    = $this->ci->subscriptions->current($tenant->id);
        $today      = strtotime(date('Y-m-d'));
        $anchor_ts  = $today;

        if (!empty($current) && !empty($current->period_end)) {
            $current_end = strtotime($current->period_end . ' +1 day');
            if ($current_end > $anchor_ts) {
                $anchor_ts = $current_end;
            }
        }

        $period_start = date('Y-m-d', $anchor_ts);
        $period_end   = date('Y-m-d', strtotime('+' . ($days - 1) . ' days', $anchor_ts));

        $subscription_id = $this->ci->subscriptions->open_agreement($tenant->id, $plan, $cycle, $note);

        $lines = array(
            array(
                'description' => 'Plan ' . $plan->name . ' — ' . $cycle
                    . ' (' . $period_start . ' to ' . $period_end . ')',
                'quantity'    => 1,
                'unit_price'  => (float) $price,
            ),
        );

        if ($credit > 0) {
            $lines[] = array(
                'description' => 'Credit for unused days on the previous period',
                'quantity'    => 1,
                'unit_price'  => -1 * round((float) $credit, 2),
            );
        }

        $created = $this->billing->create(array(
            'tenant_id'       => $tenant->id,
            'subscription_id' => $subscription_id,
            'currency'        => empty($plan->currency) ? 'NGN' : $plan->currency,
            'issued_date'     => date('Y-m-d'),
            'period_start'    => $period_start,
            'period_end'      => $period_end,
            'note'            => ($note !== '' ? $note . ' — ' : '')
                               . 'Pays ' . $period_start . ' to ' . $period_end,
            'created_user_id' => (int) $user_id,
        ), $lines);

        if (empty($created['ok'])) {
            return array(
                'subscription_id' => $subscription_id,
                'invoice_id'      => 0,
                'invoice'         => null,
                'period_start'    => $period_start,
                'period_end'      => $period_end,
                'amount'          => '0.00',
                'message'         => $created['message'],
            );
        }

        $invoice = $created['invoice'];

        return array(
            'subscription_id' => $subscription_id,
            'invoice_id'      => (int) $created['id'],
            'invoice'         => $invoice,
            'period_start'    => $period_start,
            'period_end'      => $period_end,
            'amount'          => number_format((float) $invoice->total, 2, '.', ''),
            'message'         => '',
        );
    }

    /**
     * Settle an issued invoice exactly once.
     *
     * Marking the invoice and starting the period happen together; a settlement
     * that moved the invoice but not the term (or the reverse) is the kind of
     * half-truth this method exists to prevent.
     *
     * @param int    $tenant_id
     * @param int    $invoice_id
     * @param string $reference bank or gateway reference (required by the caller)
     * @param string $paid_date Y-m-d
     * @param string $method    bank_transfer|card|transfer|cash
     * @param float|null $amount null = settle the whole outstanding balance
     * @return array{ok:bool,message:string,period_end:?string,invoice:?object}
     */
    public function settle($tenant_id, $invoice_id, $reference, $paid_date, $method = 'bank_transfer', $amount = null)
    {
        $invoice = $this->ci->invoices->get($invoice_id);

        if (empty($invoice) || (int) $invoice->tenant_id !== (int) $tenant_id) {
            return array('ok' => false, 'message' => 'That invoice does not belong to this business.', 'period_end' => null, 'invoice' => null);
        }

        if ($invoice->status === 'paid') {
            return array('ok' => false, 'message' => 'That invoice is already marked paid.', 'period_end' => null, 'invoice' => $invoice);
        }

        if ($invoice->status !== 'issued') {
            return array('ok' => false, 'message' => 'A void invoice cannot be paid. Issue a new one instead.', 'period_end' => null, 'invoice' => $invoice);
        }

        $outstanding = $this->billing->outstanding($invoice);
        $amount      = $amount === null ? $outstanding : min((float) $amount, $outstanding);

        $movement = $this->billing->record_payment(
            (int) $invoice->id,
            $amount,
            $method,
            $reference,
            '',
            'console',
            null
        );

        if (empty($movement['ok'])) {
            return array('ok' => false, 'message' => $movement['message'], 'period_end' => null, 'invoice' => $invoice);
        }

        // Only a fully paid invoice starts (or extends) the paid term. A part
        // payment is money recorded, not a period sold.
        if ($movement['status'] !== 'paid') {
            return array(
                'ok'         => true,
                'message'    => 'Part payment recorded; ' . $this->billing->outstanding($this->ci->invoices->get($invoice->id)) . ' still outstanding.',
                'period_end' => null,
                'invoice'    => $this->ci->invoices->get($invoice->id),
            );
        }

        $period_end = $this->activate_paid_invoice($invoice, $paid_date);

        return array(
            'ok'         => true,
            'message'    => 'Payment recorded.',
            'period_end' => $period_end,
            'invoice'    => $this->ci->invoices->get($invoice->id),
        );
    }

    /**
     * A credit note reduces what an invoice asks for, and a credit that covers
     * the balance is money in every sense the shop cares about — so it starts
     * the term exactly like a transfer does.
     *
     * @param int    $invoice_id
     * @param float  $amount
     * @param string $reason
     * @param int    $user_id operator id
     * @param string|null $paid_date
     * @return array{ok:bool,message:string,note_no:string,period_end:?string}
     */
    public function apply_credit($invoice_id, $amount, $reason, $user_id, $paid_date = null)
    {
        $note = $this->billing->issue_credit_note($invoice_id, $amount, $reason, $user_id);

        if (empty($note['ok'])) {
            return array('ok' => false, 'message' => $note['message'], 'note_no' => '', 'period_end' => null);
        }

        $invoice    = $this->ci->invoices->get((int) $invoice_id);
        $period_end = null;

        if (!empty($invoice) && $invoice->status === 'paid') {
            $period_end = $this->activate_paid_invoice($invoice, $paid_date ?: date('Y-m-d'));
        }

        return array(
            'ok'         => true,
            'message'    => $note['message'],
            'note_no'    => $note['note_no'],
            'period_end' => $period_end,
        );
    }

    /**
     * Money arrived from a gateway (browser callback or webhook). The amount is
     * the provider's verified figure, and it must cover the invoice: a payment
     * that reports success for less than is owed is recorded as nothing and
     * left for a human.
     *
     * @param object $invoice
     * @param string $reference gateway reference (also the idempotency key)
     * @param float  $amount    verified amount, major units
     * @param string $actor     'gateway' or 'webhook'
     * @return array{ok:bool,message:string,duplicate:bool}
     */
    public function settle_gateway($invoice, $reference, $amount, $actor = 'gateway', $fee = null)
    {
        $outstanding = $this->billing->outstanding($invoice);

        if (round((float) $amount, 2) + 0.01 < $outstanding) {
            return array(
                'ok'        => false,
                'message'   => 'The amount received (' . number_format((float) $amount, 2)
                             . ') does not cover this invoice (' . number_format($outstanding, 2) . ').',
                'duplicate' => false,
            );
        }

        $movement = $this->billing->record_payment(
            (int) $invoice->id,
            (float) $amount,
            'card',
            $reference,
            'Paid online',
            $actor,
            null
        );

        if (empty($movement['ok'])) {
            return array('ok' => false, 'message' => $movement['message'], 'duplicate' => false);
        }

        // The provider's cut. Stored on the invoice so the printed document and
        // the reconciliation can name it; it never changes what the shop owes.
        if (empty($movement['duplicate']) && $fee !== null && (float) $fee > 0) {
            $this->ci->invoices->record_gateway_fee((int) $invoice->id, (float) $fee);
        }

        if (empty($movement['duplicate']) && $movement['status'] === 'paid') {
            $this->activate_paid_invoice($invoice, date('Y-m-d'));
        }

        return array(
            'ok'        => true,
            'message'   => $movement['message'],
            'duplicate' => !empty($movement['duplicate']),
        );
    }

    /**
     * An invoice is fully paid: start the term it bought and make the shop
     * live. Called by the operator path above and by the gateway callback, so
     * "money arrived" has exactly one answer.
     *
     * @param object $invoice
     * @param string $paid_date
     * @return string|null period end
     */
    public function activate_paid_invoice($invoice, $paid_date)
    {
        $period_end = null;

        if (empty($invoice->subscription_id)) {
            $subscription_id = $this->open_agreement_for($invoice);
            $invoice->subscription_id = $subscription_id ?: null;
        }

        if (!empty($invoice->subscription_id)) {
            $period_end = $this->ci->subscriptions->settle_period(
                (int) $invoice->subscription_id,
                $paid_date,
                $invoice->period_start
            );
        }

        // A business waiting for provisioning/activation goes live when its
        // first invoice is settled; a billing suspension is lifted by the same
        // proof of payment. A manual suspension has status_reason, so it is
        // left to the operator.
        $tenant = $this->ci->tenants->get($invoice->tenant_id);

        if (!empty($tenant)) {
            $resumable = in_array($tenant->status, array('requested', 'provisioning', 'active'), true);
            $billing_suspension = ($tenant->status === 'suspended' && empty($tenant->status_reason));

            if ($resumable) {
                $this->ci->tenants->set_status($tenant->id, 'active');
            } elseif ($billing_suspension) {
                $this->ci->tenants->set_status($tenant->id, 'active');
            }
        }

        return $period_end;
    }

    /**
     * An invoice raised outside `sell_period()` carries no agreement. Money
     * arriving on it must still start the term the invoice states, otherwise
     * the shop reads "paid" and no period — exactly the half-truth this class
     * exists to prevent.
     *
     * If the shop already has a running term that this invoice covers, the
     * invoice is only linked to it (paying for a term you are in must not buy a
     * second one).
     *
     * @param object $invoice
     * @return int subscription id (0 when it could not be determined)
     */
    private function open_agreement_for($invoice)
    {
        $tenant = $this->ci->tenants->get((int) $invoice->tenant_id);

        if (empty($tenant) || empty($tenant->plan_id)) {
            return 0;
        }

        $current = $this->ci->subscriptions->current((int) $tenant->id);

        if (!empty($current) && !empty($current->period_end)) {
            $covers_running_term = !empty($invoice->period_start)
                && $invoice->period_start <= $current->period_end;

            if ($covers_running_term) {
                $this->ci->invoices->link_subscription((int) $invoice->id, (int) $current->id);

                return (int) $current->id;
            }
        }

        $this->ci->load->model('landlord/Plan_model', 'plans');
        $plan = $this->ci->plans->get((int) $tenant->plan_id);

        if (empty($plan)) {
            return 0;
        }

        $days = 0;
        if (!empty($invoice->period_start) && !empty($invoice->period_end)) {
            $days = (int) round((strtotime($invoice->period_end) - strtotime($invoice->period_start)) / 86400) + 1;
        }

        $id = $this->ci->subscriptions->open_agreement(
            (int) $tenant->id,
            $plan,
            $days > 200 ? 'yearly' : 'monthly',
            'Opened when ' . $invoice->invoice_no . ' was paid'
        );

        if ($id > 0) {
            $this->ci->invoices->link_subscription((int) $invoice->id, $id);
        }

        return (int) $id;
    }
}
