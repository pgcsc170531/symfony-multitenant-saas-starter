<?php

declare(strict_types=1);

namespace App\Billing;

use App\Repository\LandlordAuditRepository;
use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.3 — the billing ladder: makes the subscription actually mean something.
 *
 * Port of `application/libraries/Tenancy/BillingEnforcer.php` (stage S8).
 * Without this the only thing that ever changed a business's status was an
 * operator pressing Suspend, so a shop could stop paying and keep selling for
 * ever — which makes the billing model decorative. This class is the clock:
 *
 *   paid period covers today        → active
 *   period ended, inside grace      → still trading, warned (subscription `past_due`)
 *   grace expired                   → suspended (the tenant gate makes it read-only)
 *   a later payment covers today    → back to active, automatically
 *
 * The grace window is per agreement (`subscriptions.grace_days`, 7 by default),
 * the same idea edus uses as ACTIVE → GRACE → EXPIRED, except the money rule
 * stays PaySync's: a period is only "paid" when an invoice settles it.
 *
 * It never deletes anything, and a suspended shop can still sign in, read,
 * report and print — the difference between a billing problem and a data loss.
 *
 * A manual suspension (by an operator, for another reason) is left alone: only
 * a paid period brings a business back, and this never relabels somebody else's
 * decision as billing.
 */
final class BillingEnforcer
{
    /** Grace when an agreement does not carry one. */
    public const DEFAULT_GRACE_DAYS = 7;

    public function __construct(
        private readonly Registry $registry,
        private readonly LandlordAuditRepository $audit,
    ) {
    }

    /**
     * Walk every business and apply the ladder.
     *
     * @return array{checked:int,dry_run:bool,actions:array<int,array<string,mixed>>}
     */
    public function run(string $actor = 'system', bool $dryRun = false): array
    {
        $today = date('Y-m-d');
        $tenants = $this->db()->fetchAllAssociative(
            "SELECT * FROM tenants WHERE status IN ('active','suspended','pending_activation')"
            . ' ORDER BY id ASC'
        );

        $actions = [];

        foreach ($tenants as $tenant) {
            $decision = $this->decide($tenant, $this->currentAgreement((int) $tenant['id']), $today);

            if ($decision === null) {
                continue;
            }

            $decision['tenant_id'] = (int) $tenant['id'];
            $decision['tenant_key'] = (string) $tenant['tenant_key'];
            $decision['business'] = (string) $tenant['name'];
            $decision['tenant_state'] = (string) $tenant['status'];

            $actions[] = $decision;

            if (!$dryRun) {
                $this->apply($tenant, $decision, $actor);
            }
        }

        return ['checked' => \count($tenants), 'dry_run' => $dryRun, 'actions' => $actions];
    }

    /**
     * Where every business sits on the ladder TODAY — the read-only view the
     * console shows beside the two buttons.
     *
     * One row per business that is trading (or suspended), with the date the
     * clock runs from, the rung it is on and what the next real run would do.
     * The ladder is otherwise invisible: an operator sees a suspension and never
     * the week of grace that preceded it.
     *
     * @return array<int,array<string,mixed>>
     */
    public function positions(): array
    {
        $today = date('Y-m-d');
        $tenants = $this->db()->fetchAllAssociative(
            "SELECT * FROM tenants WHERE status IN ('active','suspended','pending_activation')"
            . ' ORDER BY id ASC'
        );

        $rows = [];

        foreach ($tenants as $tenant) {
            $subscription = $this->currentAgreement((int) $tenant['id']);
            $measure = $this->measure($tenant, $subscription, $today);
            $decision = $this->decide($tenant, $subscription, $today);

            if ($measure === null) {
                $rung = 'none';
            } elseif ($measure['days'] >= 0) {
                $rung = 'paid';
            } elseif (-$measure['days'] <= $measure['grace']) {
                $rung = 'grace';
            } else {
                $rung = 'overdue';
            }

            $rows[] = [
                'tenant_id' => (int) $tenant['id'],
                'tenant_key' => (string) $tenant['tenant_key'],
                'business' => (string) $tenant['name'],
                'status' => (string) $tenant['status'],
                'rung' => $rung,
                'source' => $measure['source'] ?? '',
                'anchor' => $measure['anchor'] ?? '',
                'grace_until' => $measure['grace_until'] ?? '',
                'days' => $measure['days'] ?? null,
                'action' => $decision['action'] ?? '',
            ];
        }

        return $rows;
    }

    /**
     * What should happen to this business today?
     *
     * Pure on purpose: the whole ladder is one function of the tenant row, its
     * agreement and the date, so the unit suite can walk every rung without a
     * database (tests/Billing/BillingEnforcerTest).
     *
     * @param array<string,mixed>      $tenant
     * @param array<string,mixed>|null $subscription the current agreement
     *
     * @return array{action:string,source:string,anchor:string,days:int,reason:string,subscription_id:?int}|null
     *         null when there is nothing to say
     */
    public function decide(array $tenant, ?array $subscription, string $today): ?array
    {
        $measure = $this->measure($tenant, $subscription, $today);

        if ($measure === null) {
            return null;
        }

        $grace = $measure['grace'];
        $status = (string) ($tenant['status'] ?? '');
        $anchor = $measure['anchor'];
        $days = $measure['days'];
        $source = $measure['source'];
        $graceUntil = $measure['grace_until'];
        $subscriptionId = $measure['subscription_id'];

        /* Paid and in date — recover a business that was suspended for money,
           and switch on one that was waiting for its first payment. */
        if ($days >= 0) {
            if ($status === 'pending_activation') {
                return [
                    'action' => 'activate',
                    'source' => $source,
                    'anchor' => $anchor,
                    'days' => $days,
                    'reason' => 'First payment received; period covers today.',
                    'subscription_id' => $subscriptionId,
                ];
            }

            if ($status === 'suspended') {
                return [
                    'action' => 'resume',
                    'source' => $source,
                    'anchor' => $anchor,
                    'days' => $days,
                    'reason' => 'Period paid through ' . $anchor . '; access restored.',
                    'subscription_id' => $subscriptionId,
                ];
            }

            if ($subscription !== null && $source === 'subscription'
                && (string) ($subscription['status'] ?? '') === 'past_due'
            ) {
                return [
                    'action' => 'recovered',
                    'source' => $source,
                    'anchor' => $anchor,
                    'days' => $days,
                    'reason' => 'Within the paid period again (through ' . $anchor . ').',
                    'subscription_id' => $subscriptionId,
                ];
            }

            // An agreement with no paid period stays past_due while the grace
            // window runs; it is not "recovered" until money buys a period.
            return null;
        }

        // Already off: only a paid period brings a business back (above), so
        // there is nothing to repeat every night.
        if ($status === 'suspended') {
            return null;
        }

        // Never switched on: it cannot trade, so there is nothing to take away.
        // Warning it or suspending it would only relabel the same fact.
        if ($status === 'pending_activation') {
            return null;
        }

        $overdue = -$days;

        /* Inside the grace window: warned, still trading. */
        if ($overdue <= $grace) {
            $reason = ($source === 'unpaid_invoice')
                ? 'Invoice not paid yet; grace until ' . $graceUntil . '.'
                : 'Payment overdue since ' . $anchor . '; grace until ' . $graceUntil . '.';

            $already = ((string) ($tenant['status_reason'] ?? '') === $reason)
                && ($subscription === null || (string) ($subscription['status'] ?? '') === 'past_due');

            if ($already) {
                return null;
            }

            return [
                'action' => 'grace',
                'source' => $source,
                'anchor' => $anchor,
                'days' => $days,
                'reason' => $reason,
                'subscription_id' => $subscriptionId,
            ];
        }

        /* Grace over: read-only until the money arrives. */
        return [
            'action' => 'suspend',
            'source' => $source,
            'anchor' => $anchor,
            'days' => $days,
            'reason' => 'Ended ' . $anchor . '; grace expired ' . $graceUntil . '.',
            'subscription_id' => $subscriptionId,
        ];
    }

    /**
     * The clock behind both `decide()` and `positions()`: which date the ladder
     * counts from, how many days are left and when the grace window closes.
     *
     * @param array<string,mixed>      $tenant
     * @param array<string,mixed>|null $subscription
     *
     * @return array{source:string,anchor:string,days:int,grace:int,grace_until:string,subscription_id:?int}|null
     */
    private function measure(array $tenant, ?array $subscription, string $today): ?array
    {
        $grace = max(0, (int) ($subscription['grace_days'] ?? self::DEFAULT_GRACE_DAYS));

        if ($subscription !== null && !empty($subscription['period_end'])) {
            $anchor = (string) $subscription['period_end'];
            $source = 'subscription';
        } elseif ($subscription !== null) {
            // An unpaid agreement has no dates by design (PlatformBilling): the
            // grace window runs from the day it was opened.
            $anchor = date('Y-m-d', (int) strtotime((string) $subscription['created_datetime'] . ' +' . $grace . ' days'));
            $source = 'unpaid_invoice';
        } elseif (!empty($tenant['trial_ends'])) {
            $anchor = (string) $tenant['trial_ends'];
            $source = 'trial';
        } else {
            // Registered by hand and never provisioned: nothing to enforce.
            return null;
        }

        return [
            'source' => $source,
            'anchor' => $anchor,
            'days' => (int) floor(((int) strtotime($anchor . ' 00:00:00') - (int) strtotime($today . ' 00:00:00')) / 86400),
            'grace' => $grace,
            'grace_until' => date('Y-m-d', (int) strtotime($anchor . ' +' . $grace . ' days')),
            'subscription_id' => $subscription !== null ? (int) ($subscription['id'] ?? 0) : null,
        ];
    }

    /** @param array<string,mixed> $tenant @param array<string,mixed> $decision */
    private function apply(array $tenant, array $decision, string $actor): void
    {
        $db = $this->db();
        $now = date('Y-m-d H:i:s');
        $tenantId = (int) $tenant['id'];
        $subscriptionId = (int) ($decision['subscription_id'] ?? 0);

        switch ($decision['action']) {
            case 'suspend':
                $db->update('tenants', [
                    'status' => 'suspended',
                    'status_reason' => $this->trim((string) $decision['reason'], 190),
                    'updated_datetime' => $now,
                ], ['id' => $tenantId]);

                if ($subscriptionId > 0) {
                    $db->update('subscriptions', [
                        'status' => 'suspended',
                        'updated_datetime' => $now,
                    ], ['id' => $subscriptionId]);
                }

                break;

            case 'grace':
                // Status stays `active`: inside the window the shop keeps
                // trading, and only the reason and the agreement say it is late.
                $db->update('tenants', [
                    'status_reason' => $this->trim((string) $decision['reason'], 190),
                    'updated_datetime' => $now,
                ], ['id' => $tenantId]);

                if ($subscriptionId > 0) {
                    $db->update('subscriptions', [
                        'status' => 'past_due',
                        'updated_datetime' => $now,
                    ], ['id' => $subscriptionId]);
                }

                break;

            case 'activate':
            case 'resume':
            case 'recovered':
                $db->update('tenants', [
                    'status' => 'active',
                    'status_reason' => null,
                    'updated_datetime' => $now,
                ], ['id' => $tenantId]);

                if ($subscriptionId > 0) {
                    $db->update('subscriptions', [
                        'status' => 'active',
                        'updated_datetime' => $now,
                    ], ['id' => $subscriptionId]);
                }

                break;
        }

        $this->audit->log(
            'billing.' . $decision['action'],
            'tenant',
            $tenantId,
            $decision['reason'] . ' (source: ' . $decision['source'] . ')',
            0,
            $this->trim($actor, 190),
            ''
        );
    }

    /** @return array<string,mixed>|null the agreement that is running now */
    private function currentAgreement(int $tenantId): ?array
    {
        $row = $this->db()->fetchAssociative(
            "SELECT * FROM subscriptions WHERE tenant_id = ? AND status IN ('trialing','active','past_due')"
            . ' ORDER BY id DESC LIMIT 1',
            [$tenantId]
        );

        return $row === false ? null : $row;
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    private function trim(string $value, int $limit): string
    {
        return \strlen($value) > $limit ? substr($value, 0, $limit) : $value;
    }
}
