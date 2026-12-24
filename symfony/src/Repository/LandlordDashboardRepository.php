<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.1 — Landlord console: the overview figures.
 *
 * The SQL is ported verbatim from the legacy models, because the dashboard is
 * where "is the platform healthy" is answered and a different query would give
 * a different answer:
 *
 *   runRateByCurrency() ← Subscription_model::run_rate_by_currency()
 *   invoiceTotals()     ← Invoice_model::totals()
 *
 * The tenant counts and the expiring periods live with the businesses
 * (`LandlordTenantRepository`) since F7.2 — one query, one owner.
 *
 * Everything here reads the registry only.
 */
final class LandlordDashboardRepository
{
    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /** Is the registry reachable? The console's read-only liveness probe. */
    public function registryUp(): bool
    {
        try {
            $this->db()->fetchOne('SELECT 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * The monthly run rate, one figure per currency: every tenant's latest
     * agreement, a yearly price divided by twelve.
     *
     * @return array<string,float> currency code => amount
     */
    public function runRateByCurrency(): array
    {
        $sql = 'SELECT s.currency, COALESCE(SUM(CASE WHEN s.billing_cycle = \'yearly\''
            . ' THEN s.price_snapshot / 12 ELSE s.price_snapshot END), 0) AS mrr'
            . ' FROM subscriptions s'
            . ' INNER JOIN (SELECT tenant_id, MAX(id) AS id FROM subscriptions'
            . '             WHERE status IN (\'trialing\',\'active\',\'past_due\')'
            . '             GROUP BY tenant_id) latest'
            . ' ON latest.id = s.id'
            . ' GROUP BY s.currency'
            . ' ORDER BY s.currency';

        try {
            $rows = $this->db()->fetchAllAssociative($sql);
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            $code = (string) ($row['currency'] ?? '');

            $out[$code === '' ? 'NGN' : $code] = (float) $row['mrr'];
        }

        return $out;
    }

    /**
     * What is owed and what came in this month.
     *
     * @return array{unpaid_count:int,unpaid_amount:float,paid_month:float}
     */
    public function invoiceTotals(): array
    {
        $out = ['unpaid_count' => 0, 'unpaid_amount' => 0.0, 'paid_month' => 0.0];

        try {
            $unpaid = $this->db()->fetchAssociative(
                'SELECT COUNT(*) AS total, COALESCE(SUM(total), 0) AS amount FROM invoices WHERE status = \'issued\''
            );

            $paid = $this->db()->fetchAssociative(
                'SELECT COALESCE(SUM(total), 0) AS amount FROM invoices WHERE status = \'paid\' AND paid_date >= ?',
                [date('Y-m-01')]
            );
        } catch (\Throwable) {
            return $out;
        }

        $out['unpaid_count'] = (int) ($unpaid['total'] ?? 0);
        $out['unpaid_amount'] = (float) ($unpaid['amount'] ?? 0);
        $out['paid_month'] = (float) ($paid['amount'] ?? 0);

        return $out;
    }
}
