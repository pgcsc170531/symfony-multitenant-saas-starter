<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.2 — `billing_notices`: what the platform told a business, and whether it
 * arrived.
 *
 * The notifier writes a row for every attempt (sent / skipped / failed), which
 * is what makes "did we tell them?" a query instead of a memory. This class is
 * the read side: the recent-notices list on `/landlord/billing` and a
 * business's own history on its page.
 */
final class BillingNoticeRepository
{
    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * The last notices the platform sent, newest first, with the business they
     * were about.
     *
     * @return array<int,array<string,mixed>>
     */
    public function recent(int $limit = 20): array
    {
        $limit = max(1, min(200, $limit));

        return $this->db()->fetchAllAssociative(
            'SELECT n.id, n.notice, n.status, n.detail, n.sent_to, n.invoice_id,'
            . '       n.created_datetime, t.name, t.tenant_key'
            . ' FROM billing_notices n'
            . ' LEFT JOIN tenants t ON t.id = n.tenant_id'
            . ' ORDER BY n.id DESC LIMIT ' . $limit
        );
    }

    /**
     * One business's notice history.
     *
     * @return array<int,array<string,mixed>>
     */
    public function forTenant(int $tenantId, int $limit = 20): array
    {
        $limit = max(1, min(200, $limit));

        return $this->db()->fetchAllAssociative(
            'SELECT id, notice, status, detail, sent_to, invoice_id, created_datetime'
            . ' FROM billing_notices WHERE tenant_id = ? ORDER BY id DESC LIMIT ' . $limit,
            [$tenantId]
        );
    }
}
