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
        $row = $this->db()->fetchAssociative(
            "SELECT * FROM subscriptions
              WHERE tenant_id = ? AND status IN ('trialing','active','past_due')
              ORDER BY COALESCE(period_end, '9999-12-31') DESC, id DESC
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
}
