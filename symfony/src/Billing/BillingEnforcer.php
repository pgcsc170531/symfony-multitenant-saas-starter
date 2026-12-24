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
            "SELECT * FROM tenants WHERE status IN ('active','suspended') ORDER BY id ASC"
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
        $grace = max(0, (int) ($subscription['grace_days'] ?? self::DEFAULT_GRACE_DAYS));
        $status = (string) ($tenant['status'] ?? '');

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

        $days = (int) floor(((int) strtotime($anchor . ' 00:00:00') - (int) strtotime($today . ' 00:00:00')) / 86400);
        $graceUntil = date('Y-m-d', (int) strtotime($anchor . ' +' . $grace . ' days'));
        $subscriptionId = $subscription !== null ? (int) ($subscription['id'] ?? 0) : null;

        /* Paid and in date — recover a business that was suspended for money. */
        if ($days >= 0) {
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
