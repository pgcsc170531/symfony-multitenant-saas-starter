<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.2 — Landlord console: the provisioning queue and its step log.
 *
 * Port of `application/models/landlord/Provisioning_model.php`. Registering a
 * business writes the queue row here; the worker (F7.3) claims it. Having the
 * row already there is what makes the console sentence "queued for provisioning"
 * true.
 */
final class LandlordProvisioningRepository
{
    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * Queue one business for provisioning; returns the queue row id.
     *
     * `$payload` is the identity the worker must finish with (a signup's
     * password hash, shop type and language). It is only written when there is
     * something to carry, so a console 'register' row stays exactly as it was
     * before the column existed (migration 009).
     *
     * @param array<string,mixed>|null $payload
     */
    public function enqueue(int $tenantId, ?array $payload = null): int
    {
        $now = date('Y-m-d H:i:s');

        $row = [
            'tenant_id' => $tenantId,
            'status' => 'queued',
            'attempts' => 0,
            'available_at' => $now,
            'created_datetime' => $now,
            'updated_datetime' => $now,
        ];

        if ($payload !== null && $payload !== []) {
            $row['payload'] = json_encode($payload, JSON_UNESCAPED_UNICODE);
        }

        $this->db()->insert('provisioning_queue', $row);

        return (int) $this->db()->lastInsertId();
    }

    /** @return array<string,mixed>|null the latest queue row for a business */
    public function queueFor(int $tenantId): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT * FROM provisioning_queue WHERE tenant_id = ? ORDER BY id DESC LIMIT 1',
            [$tenantId]
        );

        return $row === false ? null : $row;
    }

    /**
     * The whole queue, newest first, with the business it belongs to — the
     * `/landlord/jobs` screen (F7.3).
     *
     * @return array<int,array<string,mixed>>
     */
    public function queueAll(int $limit = 50): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT q.*, t.tenant_key, t.name, t.status AS tenant_status, t.db_name'
            . ' FROM provisioning_queue q JOIN tenants t ON t.id = q.tenant_id'
            . ' ORDER BY q.id DESC LIMIT ' . max(1, $limit)
        );
    }

    /** @return array<int,array<string,mixed>> the provisioning story, oldest first */
    public function logFor(int $tenantId, int $limit = 30): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT * FROM provisioning_log WHERE tenant_id = ? ORDER BY id ASC LIMIT ' . max(1, $limit),
            [$tenantId]
        );
    }

    /** True when a business already has an unfinished job (guards double clicks). */
    public function hasOpenJob(int $tenantId): bool
    {
        return (int) $this->db()->fetchOne(
            "SELECT COUNT(*) FROM provisioning_queue WHERE tenant_id = ? AND status IN ('queued','processing')",
            [$tenantId]
        ) > 0;
    }
}
