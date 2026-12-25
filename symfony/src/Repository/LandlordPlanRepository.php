<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.2 — Landlord console: the plan catalogue.
 *
 * Port of `application/models/landlord/Plan_model.php`. Editing a plan changes
 * what NEW subscriptions sell at: an existing tenant keeps the price on its own
 * subscription snapshot, never this catalogue row.
 */
final class LandlordPlanRepository
{
    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /** @return array<int,array<string,mixed>> */
    public function all(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM plans';

        if ($activeOnly) {
            $sql .= ' WHERE status = 1';
        }

        return $this->db()->fetchAllAssociative($sql . ' ORDER BY price_monthly ASC');
    }

    /** @return array<string,mixed>|null */
    public function get(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM plans WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /** @return array<string,mixed>|null */
    public function byCode(string $code): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM plans WHERE code = ?', [$code]);

        return $row === false ? null : $row;
    }

    /**
     * 10 — the plan an agency signs up on: the cheapest active plan whose tier
     * is `agency`. NULL when the console has not published one yet, in which
     * case the agency is registered without a plan (the console attaches one).
     *
     * @return array<string,mixed>|null
     */
    public function agencyPlan(): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                "SELECT * FROM plans WHERE tier = 'agency' AND status = 1 ORDER BY price_monthly ASC, id ASC LIMIT 1"
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /**
     * Create (null id) or update a plan.
     *
     * @param array<string,mixed> $data
     */
    public function save(array $data, ?int $id = null): int
    {
        $row = [
            'code' => (string) $data['code'],
            'name' => (string) $data['name'],
            'price_monthly' => (string) $data['price_monthly'],
            'price_yearly' => (string) $data['price_yearly'],
            'max_users' => (int) $data['max_users'],
            'max_outlets' => (int) $data['max_outlets'],
            'max_products' => (int) $data['max_products'],
            'features' => (string) $data['features'],
            'status' => ((int) $data['status'] === 1) ? 1 : 0,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ];

        if ($id === null) {
            $row['created_datetime'] = date('Y-m-d H:i:s');
            $this->db()->insert('plans', $row);

            return (int) $this->db()->lastInsertId();
        }

        $this->db()->update('plans', $row, ['id' => $id]);

        return $id;
    }

    /** How many businesses sit on this plan (why a plan is kept rather than deleted). */
    public function tenantCount(int $id): int
    {
        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM tenants WHERE plan_id = ?', [$id]);
    }
}
