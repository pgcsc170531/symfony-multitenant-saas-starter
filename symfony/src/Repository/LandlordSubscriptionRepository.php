<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.2 — Landlord console: a business's agreements.
 *
 * Port of `application/models/landlord/Subscription_model.php` (the read side;
 * selling a period lives with the invoice work). An agreement is a row with the
 * price at the moment it was sold — editing a plan never rewrites it.
 */
final class LandlordSubscriptionRepository
{
    /** The statuses that mean "this agreement is in play". */
    public const OPEN_STATUSES = ['trialing', 'active', 'past_due'];

    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * The agreement that is in play: open, the latest period end, the newest
     * row.
     *
     * @return array<string,mixed>|null
     */
    public function current(int $tenantId): ?array
    {
        // A RUNNING agreement wins over an unsold draft. Selling the next period
        // while the current one is still paid opens a `past_due` row with no
        // dates; without this ordering that draft became "the current plan" and
        // a shop that had paid up to 2027-03-05 read "past_due, period ends —".
        $row = $this->db()->fetchAssociative(
            "SELECT * FROM subscriptions
              WHERE tenant_id = ? AND status IN ('trialing','active','past_due')
              ORDER BY CASE WHEN status = 'past_due' THEN 1 ELSE 0 END ASC,
                       COALESCE(period_end, '9999-12-31') DESC, id DESC
              LIMIT 1",
            [$tenantId]
        );

        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> newest first */
    public function history(int $tenantId): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT * FROM subscriptions WHERE tenant_id = ? ORDER BY id DESC',
            [$tenantId]
        );
    }

    /**
     * Open an agreement for a period being sold: replace any unsold draft with a
     * `past_due` row that has NO dates (an unpaid period has no dates — the
     * invoice states the term the payment buys), and make the plan the tenant's
     * current one for fast listing. The subscription row stays the
     * price-of-record.
     *
     * WHAT IT MUST NOT CLOSE: a running `active`/`trialing` agreement. Selling
     * the next period a week early used to close the term the business had
     * already paid for, so its own billing desk went from "active until 5 March"
     * to "past_due" the moment we invoiced the next month. The running term is
     * closed by `settlePeriod()` — when the payment that replaces it arrives.
     *
     * Port of `Subscription_model::open_agreement()`.
     *
     * @param array<string,mixed> $plan plans row
     */
    public function openAgreement(int $tenantId, array $plan, string $cycle, string $note = ''): int
    {
        $cycle = ($cycle === 'yearly') ? 'yearly' : 'monthly';
        $price = ($cycle === 'yearly') ? (float) $plan['price_yearly'] : (float) $plan['price_monthly'];
        $now = date('Y-m-d H:i:s');

        // Drafts only: an unsold agreement is replaced, a paid one is left alone.
        $this->db()->executeStatement(
            'UPDATE subscriptions SET status = ?, cancelled_at = ?, updated_datetime = ?'
            . " WHERE tenant_id = ? AND status = 'past_due'",
            ['closed', $now, $now, $tenantId]
        );

        $this->db()->insert('subscriptions', [
            'tenant_id' => $tenantId,
            'plan_id' => (int) $plan['id'],
            'plan_code' => (string) $plan['code'],
            'plan_name' => (string) $plan['name'],
            'price_snapshot' => number_format($price, 2, '.', ''),
            'currency' => empty($plan['currency']) ? 'NGN' : (string) $plan['currency'],
            'billing_cycle' => $cycle,
            'period_start' => null,
            'period_end' => null,
            'grace_days' => 7,
            'status' => 'past_due',
            'note' => $note,
            'created_datetime' => $now,
        ]);

        $id = (int) $this->db()->lastInsertId();

        $this->db()->update('tenants', [
            'plan_id' => (int) $plan['id'],
            'updated_datetime' => $now,
        ], ['id' => $tenantId]);

        return $id;
    }

    /**
     * Start (or extend) the paid period. The term begins at the latest of: the
     * day the money arrived, the first day the invoice said it would buy
     * (`$notBefore`) and the day after this agreement's own period ends — so
     * paying early never loses days, paying late is not back-dated, and a
     * renewal never overlaps the term it extends.
     *
     * Port of `Subscription_model::settle_period()`.
     *
     * @return string|null the new period end (Y-m-d), or null when the row is gone
     */
    public function settlePeriod(int $subscriptionId, string $paidDate, ?string $notBefore = null): ?string
    {
        $sub = $this->db()->fetchAssociative('SELECT * FROM subscriptions WHERE id = ?', [$subscriptionId]);

        if ($sub === false) {
            return null;
        }

        $paidTs = strtotime($paidDate . ' 00:00:00');

        if ($paidTs === false) {
            $paidTs = time();
        }

        $startTs = $paidTs;

        if (!empty($notBefore)) {
            $anchorTs = strtotime((string) $notBefore . ' 00:00:00');

            if ($anchorTs !== false && $anchorTs > $startTs) {
                $startTs = $anchorTs;
            }
        }

        if (!empty($sub['period_end'])) {
            $afterEndTs = strtotime((string) $sub['period_end'] . ' +1 day');

            if ($afterEndTs !== false && $afterEndTs > $startTs) {
                $startTs = $afterEndTs;
            }
        }

        $days = ((string) $sub['billing_cycle'] === 'yearly') ? 365 : 30;
        $end = date('Y-m-d', (int) strtotime('+' . ($days - 1) . ' days', $startTs));

        $this->db()->update('subscriptions', [
            'status' => 'active',
            'period_start' => date('Y-m-d', $startTs),
            'period_end' => $end,
            'cancelled_at' => null,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $subscriptionId]);

        // The term this one replaces is over: close every other open agreement of
        // this business, now that the money for the new period has arrived. This
        // is the counterpart of `openAgreement()` leaving the running term alone.
        $now = date('Y-m-d H:i:s');

        $this->db()->executeStatement(
            'UPDATE subscriptions SET status = ?, cancelled_at = ?, updated_datetime = ?'
            . ' WHERE tenant_id = ? AND id <> ? AND status IN (?, ?, ?)',
            [
                'closed', $now, $now,
                (int) $sub['tenant_id'], $subscriptionId,
                'trialing', 'active', 'past_due',
            ]
        );

        return $end;
    }
}
