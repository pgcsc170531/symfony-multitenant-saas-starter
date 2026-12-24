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

    /** Queue one business for provisioning; returns the queue row id. */
    public function enqueue(int $tenantId): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db()->insert('provisioning_queue', [
            'tenant_id' => $tenantId,
            'status' => 'queued',
            'attempts' => 0,
            'available_at' => $now,
            'created_datetime' => $now,
            'updated_datetime' => $now,
        ]);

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
