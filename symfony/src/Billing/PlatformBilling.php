<?php

declare(strict_types=1);

namespace App\Billing;

use App\Repository\LandlordInvoiceRepository;
use App\Repository\LandlordPlanRepository;
use App\Repository\LandlordSubscriptionRepository;
use App\Repository\LandlordTenantRepository;

/**
 * F7.2 — the ONE place that sells a period and the ONE place that settles an
 * invoice.
 *
 * Port of `application/libraries/Tenancy/PlatformBilling.php` (itself reduced
 * from PaySync's `OrganisationBilling::assignPlan()` +
 * `Settlement::markPaid()`). Why one class and not two controller methods:
 * selling raises an agreement AND an invoice, settling marks the invoice AND
 * starts the clock. Two implementations of "what does this plan cost / when does
 * the term begin" is how a console renewal and a gateway callback end up
 * disagreeing about the same month.
 *
 * Two rules it enforces, unchanged:
 *
 *  1. AN UNPAID PERIOD HAS NO DATES. The agreement opens `past_due` with no
 *     period; the invoice states the term the payment buys; `settle()` copies it
 *     onto the subscription.
 *  2. THE TERM STARTS AT THE LATER OF payment day, the invoice's period start
 *     and the day after the current term ends — paying early never loses days
 *     and paying late is never back-dated.
 *
 * Difference from the CI3 original: `settle()` runs in a transaction and locks
 * the invoice row, so two operators pressing "Mark paid" at the same moment
 * cannot both pass the status check. That is the whole of the
 * "an invoice cannot be settled twice" rule.
 */
final class PlatformBilling
{
    public function __construct(
        private readonly LandlordInvoiceRepository $invoices,
        private readonly LandlordSubscriptionRepository $subscriptions,
        private readonly LandlordTenantRepository $tenants,
        private readonly LandlordPlanRepository $plans,
        private readonly BillingInvoice $billing,
    ) {
    }

    /**
     * Propose the next period for the businesses whose term is about to end.
     *
     * WHY A PROPOSAL AND NOT AN INVOICE. An invoice is a document a customer
     * receives; sending one by machine and letting a human press a button are
     * different things. So this raises a `draft` — the price, the term and the
     * due date are computed exactly as `sellPeriod()` would, but the business
     * cannot see it, cannot pay it, and it does not count as money owed until
     * an operator reads it and presses "Issue".
     *
     * Rules, unchanged from `sellPeriod()`:
     *   • one open thing at a time — a business with an issued invoice or a
     *     proposal already waiting is skipped, so a daily scan is safe;
     *   • the term begins the day after the running one ends (never back-dated);
     *   • the price is the plan's price TODAY, snapshotted into the invoice —
     *     the agreement itself is opened when the money arrives, by
     *     `openAgreementFor()`, exactly as for an invoice raised by hand.
     *
     * @return int number of proposals raised
     */
    public function proposeRenewals(int $leadDays, int $userId): int
    {
        $leadDays = max(0, $leadDays);
        $today = date('Y-m-d');
        $cutoff = date('Y-m-d', (int) strtotime('+' . $leadDays . ' days'));

        $made = 0;

        foreach ($this->tenants->search('', 'active') as $tenant) {
            $tenantId = (int) $tenant['id'];

            // 07 — a branch in `group` billing is never invoiced on its own: its
            // line belongs on the head office's invoice (proposed below, when
            // the head office is reached).
            if (($tenant['billing_mode'] ?? 'self') === 'group') {
                continue;
            }

            if ($this->invoices->hasOpenOrDraft($tenantId)) {
                continue;
            }

            // A head office with branches gets ONE invoice for the group.
            if ($this->groupChildren($tenantId) !== []) {
                if ($this->proposeGroupRenewal($tenant, $cutoff, $userId) !== null) {
                    $made++;
                }

                continue;
            }

            $current = $this->subscriptions->current($tenantId);

            if ($current === null || empty($current['period_end'])) {
                continue;
            }

            // Only a term that is inside the lead window, or already over.
            if ((string) $current['period_end'] > $cutoff) {
                continue;
            }

            $planId = (int) ($current['plan_id'] ?? $tenant['plan_id'] ?? 0);
            $plan = $planId > 0 ? $this->plans->get($planId) : null;

            if ($plan === null) {
                continue;
            }

            $cycle = ((string) ($current['billing_cycle'] ?? 'monthly') === 'yearly') ? 'yearly' : 'monthly';
            $days = ($cycle === 'yearly') ? 365 : 30;
            $price = ($cycle === 'yearly') ? (float) $plan['price_yearly'] : (float) $plan['price_monthly'];

            $anchor = strtotime((string) $current['period_end'] . ' +1 day') ?: time();
            $anchor = max($anchor, strtotime($today) ?: time());

            $periodStart = date('Y-m-d', $anchor);
            $periodEnd = date('Y-m-d', (int) strtotime('+' . ($days - 1) . ' days', $anchor));

            $created = $this->billing->create([
                'tenant_id' => $tenantId,
                'currency' => empty($plan['currency']) ? 'NGN' : $plan['currency'],
                // Dated the day it is ISSUED — `issueDraft()` rewrites both.
                'issued_date' => $today,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'status' => 'draft',
                'note' => 'Proposed renewal — pays ' . $periodStart . ' to ' . $periodEnd,
                'created_user_id' => $userId,
            ], [[
                'description' => 'Plan ' . $plan['name'] . ' — ' . $cycle
                    . ' (' . $periodStart . ' to ' . $periodEnd . ')',
                'quantity' => 1,
                'unit_price' => $price,
            ]]);

            if (!empty($created['ok'])) {
                $made++;
            }
        }

        return $made;
    }

    /**
     * 07 §6.1 — ONE proposal for a whole group: a line per branch due for a new
     * period (priced from its own agreement's snapshot, never from today's
     * catalogue) and one more for the head office itself.
     *
     * @param array<string,mixed> $hq the head office tenants row
     *
     * @return int|null the draft invoice id, or null when nothing is due
     */
    public function proposeGroupRenewal(array $hq, string $cutoff, int $userId): ?int
    {
        $hqId = (int) $hq['id'];
        $today = date('Y-m-d');
        $lines = [];
        $earliest = '';
        $latest = '';

        // The head office's own period is one more line (G-Q2).
        $subjects = array_merge([$hq], $this->groupChildren($hqId));

        foreach ($subjects as $tenant) {
            $tenantId = (int) $tenant['id'];
            $current = $this->subscriptions->current($tenantId);

            if ($current === null || empty($current['period_end'])) {
                continue;
            }

            if ((string) $current['period_end'] > $cutoff) {
                continue;
            }

            $cycle = ((string) ($current['billing_cycle'] ?? 'monthly') === 'yearly') ? 'yearly' : 'monthly';
            $days = ($cycle === 'yearly') ? 365 : 30;
            $price = (float) ($current['price_snapshot'] ?? 0);

            if ($price <= 0) {
                $plan = $this->plans->get((int) ($current['plan_id'] ?? 0));

                if ($plan === null) {
                    continue;
                }

                $price = ($cycle === 'yearly') ? (float) $plan['price_yearly'] : (float) $plan['price_monthly'];
            }

            $anchor = strtotime((string) $current['period_end'] . ' +1 day') ?: time();
            $anchor = max($anchor, strtotime($today) ?: time());

            $start = date('Y-m-d', $anchor);
            $end = date('Y-m-d', (int) strtotime('+' . ($days - 1) . ' days', $anchor));

            $lines[] = [
                'tenant_id' => $tenantId,
                'description' => (string) ($current['plan_name'] ?? 'Plan') . ' — ' . $tenant['name']
                    . ' (' . $start . ' to ' . $end . ')',
                'quantity' => 1,
                'unit_price' => $price,
            ];

            $earliest = $earliest === '' || $start < $earliest ? $start : $earliest;
            $latest = $latest === '' || $end > $latest ? $end : $latest;
        }

        if ($lines === []) {
            return null;
        }

        $created = $this->billing->create([
            'tenant_id' => $hqId,
            'payer_tenant_id' => $hqId,
            'currency' => empty($hq['currency']) ? 'NGN' : $hq['currency'],
            'issued_date' => $today,
            'period_start' => $earliest,
            'period_end' => $latest,
            'status' => 'draft',
            'note' => 'Proposed group renewal — ' . \count($lines) . ' line(s), ' . $earliest . ' to ' . $latest,
            'created_user_id' => $userId,
        ], $lines);

        return empty($created['ok']) ? null : (int) $created['id'];
    }

    /**
     * The branches a head office is billed for: `parent_tenant_id` = HQ and
     * `billing_mode = 'group'`.
     *
     * @return list<array<string,mixed>>
     */
    private function groupChildren(int $hqId): array
    {
        return $this->tenants->groupChildren($hqId);
    }

    /**
     * Sell a period: close the open agreement, open a new `past_due` one with no
     * dates, and raise the invoice that states the term the payment will buy.
     *
     * @param  array<string,mixed> $tenant tenants row
     * @param  array<string,mixed> $plan   plans row
     * @return array<string,mixed>
     */
    public function sellPeriod(array $tenant, array $plan, string $cycle, int $userId, string $note = '', float $credit = 0.0): array
    {
        // One unpaid invoice at a time. A second sale before the first is paid
        // would replace the draft agreement the open invoice points at.
        if ($this->invoices->openForTenant((int) $tenant['id']) !== null) {
            return [
                'subscription_id' => 0,
                'invoice_id' => 0,
                'invoice' => null,
                'period_start' => '',
                'period_end' => '',
                'amount' => '0.00',
                'message' => 'This business already has an unpaid invoice. Settle or void it first.',
            ];
        }

        $cycle = ($cycle === 'yearly') ? 'yearly' : 'monthly';
        $days = ($cycle === 'yearly') ? 365 : 30;
        $price = ($cycle === 'yearly') ? (float) $plan['price_yearly'] : (float) $plan['price_monthly'];

        // Where the bought term will begin. Read BEFORE the new agreement is
        // opened, because opening it closes the current one.
        $current = $this->subscriptions->current((int) $tenant['id']);
        $anchor = strtotime(date('Y-m-d')) ?: time();

        if ($current !== null && !empty($current['period_end'])) {
            $currentEnd = strtotime((string) $current['period_end'] . ' +1 day');

            if ($currentEnd !== false && $currentEnd > $anchor) {
                $anchor = $currentEnd;
            }
        }

        $periodStart = date('Y-m-d', $anchor);
        $periodEnd = date('Y-m-d', (int) strtotime('+' . ($days - 1) . ' days', $anchor));

        $subscriptionId = $this->subscriptions->openAgreement((int) $tenant['id'], $plan, $cycle, $note);

        $lines = [[
            'description' => 'Plan ' . $plan['name'] . ' — ' . $cycle
                . ' (' . $periodStart . ' to ' . $periodEnd . ')',
            'quantity' => 1,
            'unit_price' => $price,
        ]];

        if ($credit > 0) {
            $lines[] = [
                'description' => 'Credit for unused days on the previous period',
                'quantity' => 1,
                'unit_price' => -1 * round($credit, 2),
            ];
        }

        $created = $this->billing->create([
            'tenant_id' => (int) $tenant['id'],
            'subscription_id' => $subscriptionId,
            'currency' => empty($plan['currency']) ? 'NGN' : $plan['currency'],
            'issued_date' => date('Y-m-d'),
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'note' => ($note !== '' ? $note . ' — ' : '') . 'Pays ' . $periodStart . ' to ' . $periodEnd,
            'created_user_id' => $userId,
        ], $lines);

        if (empty($created['ok'])) {
            return [
                'subscription_id' => $subscriptionId,
                'invoice_id' => 0,
                'invoice' => null,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'amount' => '0.00',
                'message' => (string) $created['message'],
            ];
        }

        $invoice = $created['invoice'];

        return [
            'subscription_id' => $subscriptionId,
            'invoice_id' => (int) $created['id'],
            'invoice' => $invoice,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'amount' => number_format((float) $invoice['total'], 2, '.', ''),
            'message' => '',
        ];
    }

    /**
     * Settle an issued invoice exactly once.
     *
     * @return array{ok:bool,message:string,period_end:?string,invoice:?array<string,mixed>}
     */
    public function settle(int $tenantId, int $invoiceId, string $reference, string $paidDate, string $method = 'bank_transfer', ?float $amount = null): array
    {
        return $this->invoices->transactional(function () use ($tenantId, $invoiceId, $reference, $paidDate, $method, $amount): array {
            // The row is locked for the length of the transaction: a second
            // operator's "Mark paid" waits here and then reads `paid`.
            $locked = $this->invoices->lockForUpdate($invoiceId);

            if ($locked === null || (int) $locked['tenant_id'] !== $tenantId) {
                return ['ok' => false, 'message' => 'That invoice does not belong to this business.', 'period_end' => null, 'invoice' => null];
            }

            if ((string) $locked['status'] === 'paid') {
                return ['ok' => false, 'message' => 'That invoice is already marked paid.', 'period_end' => null, 'invoice' => $this->invoices->get($invoiceId)];
            }

            if ((string) $locked['status'] !== 'issued') {
                return ['ok' => false, 'message' => 'A void invoice cannot be paid. Issue a new one instead.', 'period_end' => null, 'invoice' => $this->invoices->get($invoiceId)];
            }

            $outstanding = $this->billing->outstanding($locked);
            $amount = $amount === null ? $outstanding : min($amount, $outstanding);

            $movement = $this->billing->recordPayment($invoiceId, $amount, $method, $reference, '', 'console');

            if (empty($movement['ok'])) {
                return ['ok' => false, 'message' => (string) $movement['message'], 'period_end' => null, 'invoice' => $this->invoices->get($invoiceId)];
            }

            // Only a fully paid invoice starts (or extends) the paid term. A
            // part payment is money recorded, not a period sold.
            if ($movement['status'] !== 'paid') {
                $fresh = $this->invoices->get($invoiceId);

                return [
                    'ok' => true,
                    'message' => 'Part payment recorded; '
                        . number_format($this->billing->outstanding($fresh ?? $locked), 2) . ' still outstanding.',
                    'period_end' => null,
                    'invoice' => $fresh,
                ];
            }

            $periodEnd = $this->activatePaidInvoice($locked, $paidDate);

            return [
                'ok' => true,
                'message' => 'Payment recorded.',
                'period_end' => $periodEnd,
                'invoice' => $this->invoices->get($invoiceId),
            ];
        });
    }

    /**
     * A credit note reduces what an invoice asks for, and a credit that covers
     * the balance is money in every sense the shop cares about — so it starts
     * the term exactly like a transfer does.
     *
     * @return array{ok:bool,message:string,note_no:string,period_end:?string}
     */
    public function applyCredit(int $invoiceId, float $amount, string $reason, int $userId, ?string $paidDate = null): array
    {
        return $this->invoices->transactional(function () use ($invoiceId, $amount, $reason, $userId, $paidDate): array {
            $note = $this->billing->issueCreditNote($invoiceId, $amount, $reason, $userId);

            if (empty($note['ok'])) {
                return ['ok' => false, 'message' => (string) $note['message'], 'note_no' => '', 'period_end' => null];
            }

            $invoice = $this->invoices->get($invoiceId);
            $periodEnd = null;

            if ($invoice !== null && (string) $invoice['status'] === 'paid') {
                $periodEnd = $this->activatePaidInvoice($invoice, $paidDate ?: date('Y-m-d'));
            }

            return [
                'ok' => true,
                'message' => (string) $note['message'],
                'note_no' => (string) $note['note_no'],
                'period_end' => $periodEnd,
            ];
        });
    }

    /**
     * An invoice is fully paid: start the term it bought and make the shop live.
     * Called by the operator path and (later) by the gateway callback, so
     * "money arrived" has exactly one answer.
     *
     * @param array<string,mixed> $invoice
     */
    public function activatePaidInvoice(array $invoice, string $paidDate): ?string
    {
        $periodEnd = null;
        $owner = (int) $invoice['tenant_id'];

        // 07 §6.2 — a group invoice PAYS FOR ITS BRANCHES: every tenant named on
        // one of its lines gets its own period. The branches' agreements stay
        // per tenant (there is no such thing as a group subscription).
        $subscribers = [$owner];

        foreach ($this->invoices->subscriberTenants((int) $invoice['id']) as $tenantId) {
            if ($tenantId !== $owner) {
                $subscribers[] = $tenantId;
            }
        }

        foreach ($subscribers as $tenantId) {
            $subscriptionId = $this->subscriptionForInvoice($invoice, $tenantId);

            if ($subscriptionId <= 0) {
                continue;
            }

            $end = $this->subscriptions->settlePeriod(
                $subscriptionId,
                $paidDate,
                empty($invoice['period_start']) ? null : (string) $invoice['period_start']
            );

            if ($tenantId === $owner) {
                $periodEnd = $end;
            }
        }

        foreach ($subscribers as $tenantId) {
            $this->resumeTenant($tenantId);
        }

        return $periodEnd;
    }

    /**
     * The agreement an invoice settles for one tenant of it: the invoice's own
     * link when there is one, else the running agreement the invoice covers,
     * else a fresh one opened from the tenant's plan.
     *
     * @param array<string,mixed> $invoice
     */
    private function subscriptionForInvoice(array $invoice, int $tenantId): int
    {
        $owner = (int) $invoice['tenant_id'] === $tenantId;

        if ($owner && !empty($invoice['subscription_id'])) {
            return (int) $invoice['subscription_id'];
        }

        $opened = $this->openAgreementFor($invoice, $tenantId);

        if ($owner && $opened > 0) {
            $invoice['subscription_id'] = $opened;
        }

        return $opened;
    }

    /**
     * A business waiting for activation goes live when its first invoice is
     * settled; a billing suspension is lifted by the same proof of payment.
     * A MANUAL suspension carries a `status_reason`, so it is left to the
     * operator — the console never quietly undoes a decision a human made.
     */
    private function resumeTenant(int $tenantId): void
    {
        $tenant = $this->tenants->get($tenantId);

        if ($tenant === null) {
            return;
        }

        $status = (string) $tenant['status'];
        $resumable = \in_array($status, ['requested', 'provisioning', 'active'], true);
        $billingSuspension = $status === 'suspended' && empty($tenant['status_reason']);

        if ($resumable || $billingSuspension) {
            $this->tenants->setStatus($tenantId, 'active');
        }
    }

    /**
     * An invoice raised outside `sellPeriod()` carries no agreement. Money
     * arriving on it must still start the term the invoice states.
     *
     * If the shop already has a running term this invoice covers, the invoice is
     * only linked to it: paying for a term you are in must not buy a second one.
     *
     * `$tenantId` is the tenant the line pays for: the invoice's own business,
     * or a branch on a group invoice (07 §6.2).
     *
     * @param array<string,mixed> $invoice
     */
    private function openAgreementFor(array $invoice, int $tenantId): int
    {
        $tenant = $this->tenants->get($tenantId);

        if ($tenant === null || empty($tenant['plan_id'])) {
            return 0;
        }

        $current = $this->subscriptions->current($tenantId);

        if ($current !== null && !empty($current['period_end'])) {
            $coversRunningTerm = !empty($invoice['period_start'])
                && (string) $invoice['period_start'] <= (string) $current['period_end'];

            if ($coversRunningTerm) {
                if ($tenantId === (int) $invoice['tenant_id']) {
                    $this->invoices->linkSubscription((int) $invoice['id'], (int) $current['id']);
                }

                return (int) $current['id'];
            }
        }

        $plan = $this->plans->get((int) $tenant['plan_id']);

        if ($plan === null) {
            return 0;
        }

        $days = 0;

        if (!empty($invoice['period_start']) && !empty($invoice['period_end'])) {
            $days = (int) round((strtotime((string) $invoice['period_end']) - strtotime((string) $invoice['period_start'])) / 86400) + 1;
        }

        $id = $this->subscriptions->openAgreement(
            $tenantId,
            $plan,
            $days > 200 ? 'yearly' : 'monthly',
            'Opened when ' . $invoice['invoice_no'] . ' was paid'
        );

        if ($id > 0 && $tenantId === (int) $invoice['tenant_id']) {
            $this->invoices->linkSubscription((int) $invoice['id'], $id);
        }

        return $id;
    }
}
