<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.2 — Landlord console: businesses.
 *
 * Port of `application/models/landlord/Tenant_model.php`. Every query reads the
 * REGISTRY (`tenants`, `tenant_domains`) and never a business database: the
 * console manages the register, not the shop's books.
 */
final class LandlordTenantRepository
{
    /** The states a tenant row can carry, in the console's display order. */
    public const STATUSES = [
        'requested', 'provisioning', 'pending_activation', 'active', 'suspended', 'closed', 'failed',
    ];

    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * The register, with the two facts an operator asks first: the plan and the
     * period end — plus the unpaid invoice count and the primary host.
     *
     * @return array<int,array<string,mixed>>
     */
    public function search(string $q = '', string $status = ''): array
    {
        $sql = 'SELECT t.*, p.name AS plan_name,'
            . ' (SELECT MAX(s.period_end) FROM subscriptions s'
            . '   WHERE s.tenant_id = t.id'
            . '     AND s.status IN (\'trialing\',\'active\',\'past_due\')) AS period_end,'
            . ' (SELECT COUNT(*) FROM invoices i'
            . '   WHERE i.tenant_id = t.id AND i.status = \'issued\') AS unpaid_invoices,'
            . ' (SELECT d.host FROM tenant_domains d'
            . '   WHERE d.tenant_id = t.id ORDER BY d.is_primary DESC, d.id ASC LIMIT 1) AS primary_host'
            . ' FROM tenants t'
            . ' LEFT JOIN plans p ON p.id = t.plan_id'
            . ' WHERE 1 = 1';

        $params = [];

        if ($q !== '') {
            $sql .= ' AND (t.name LIKE ? OR t.tenant_key LIKE ? OR t.db_name LIKE ?'
                . ' OR EXISTS (SELECT 1 FROM tenant_domains d2'
                . '             WHERE d2.tenant_id = t.id AND d2.host LIKE ?))';
            $like = '%' . $q . '%';
            $params = [$like, $like, $like, $like];
        }

        if ($status !== '') {
            $sql .= ' AND t.status = ?';
            $params[] = $status;
        }

        $sql .= ' ORDER BY t.created_datetime DESC, t.id DESC';

        return $this->db()->fetchAllAssociative($sql, $params);
    }

    /** @return array<string,mixed>|null */
    public function get(int $id): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT t.*, p.name AS plan_name, p.code AS plan_code
               FROM tenants t LEFT JOIN plans p ON p.id = t.plan_id
              WHERE t.id = ? LIMIT 1',
            [$id]
        );

        return $row === false ? null : $row;
    }

    public function keyExists(string $key): bool
    {
        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM tenants WHERE tenant_key = ?', [$key]) > 0;
    }

    /**
     * 07 — the branches a head office is billed for: `parent_tenant_id` = HQ,
     * `billing_mode = 'group'`, and still trading.
     *
     * @return list<array<string,mixed>>
     */
    public function groupChildren(int $hqId): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                "SELECT * FROM tenants
                  WHERE parent_tenant_id = ? AND billing_mode = 'group' AND status = 'active'
               ORDER BY name ASC",
                [$hqId]
            );
        } catch (\Throwable) {
            return [];
        }
    }
    public function dbExists(string $dbName): bool
    {
        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM tenants WHERE db_name = ?', [$dbName]) > 0;
    }

    /**
     * The business by its address (`tenant_key`) — how a shop's own screens
     * find their registry row, since the tenant context carries the key rather
     * than the id.
     *
     * @return array<string,mixed>|null
     */
    public function byKey(string $tenantKey): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT t.*, p.name AS plan_name, p.code AS plan_code
               FROM tenants t LEFT JOIN plans p ON p.id = t.plan_id
              WHERE t.tenant_key = ? LIMIT 1',
            [$tenantKey]
        );

        return $row === false ? null : $row;
    }

    /**
     * Register a business. It starts as `requested`: it has no database until
     * the worker provisions it.
     *
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        $this->db()->insert('tenants', [
            'tenant_key' => (string) $data['tenant_key'],
            'name' => (string) $data['name'],
            'db_name' => (string) $data['db_name'],
            'status' => 'requested',
            'plan_id' => !empty($data['plan_id']) ? (int) $data['plan_id'] : null,
            // NULL = the platform's 14-day trial; 0 = none, so provisioning
            // finishes in `pending_activation` (migration 010).
            'trial_days' => isset($data['trial_days']) ? (int) $data['trial_days'] : null,
            'contact_name' => (string) ($data['contact_name'] ?? ''),
            'contact_email' => (string) ($data['contact_email'] ?? ''),
            'contact_phone' => (string) ($data['contact_phone'] ?? ''),
            'notes' => (string) ($data['notes'] ?? ''),
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Contact details and notes only. The key and database name are immutable
     * once a business is live: both are part of its address.
     *
     * @param array<string,mixed> $data
     */
    public function updateContact(int $id, array $data): void
    {
        $this->db()->update('tenants', [
            'name' => (string) $data['name'],
            'contact_name' => (string) ($data['contact_name'] ?? ''),
            'contact_email' => (string) ($data['contact_email'] ?? ''),
            'contact_phone' => (string) ($data['contact_phone'] ?? ''),
            'notes' => (string) ($data['notes'] ?? ''),
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $id]);
    }

    public function setStatus(int $id, string $status): void
    {
        $this->db()->update('tenants', [
            'status' => $status,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $id]);
    }

    /** @return array<int,array<string,mixed>> */
    public function domains(int $tenantId): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT * FROM tenant_domains WHERE tenant_id = ? ORDER BY is_primary DESC, id ASC',
            [$tenantId]
        );
    }

    /** False when the host already belongs to somebody. */
    public function addDomain(int $tenantId, string $host, bool $primary = false): bool
    {
        $host = strtolower(trim($host, " \t\n\r."));

        if ((int) $this->db()->fetchOne('SELECT COUNT(*) FROM tenant_domains WHERE host = ?', [$host]) > 0) {
            return false;
        }

        // "Main address" is one host per business: an operator attaching the
        // host a migrated shop's links point at takes the star from the old one
        // (08 §4, E7 — the 301 reads `is_primary`, so two stars would be a coin
        // toss).
        if ($primary) {
            $this->db()->executeStatement('UPDATE tenant_domains SET is_primary = 0 WHERE tenant_id = ?', [$tenantId]);
        }

        $this->db()->insert('tenant_domains', [
            'tenant_id' => $tenantId,
            'host' => $host,
            'is_primary' => $primary ? 1 : 0,
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return true;
    }

    /**
     * 08 §4 — the operator's "this one is the main address now".
     *
     * Same rule as the owner's screen and the console's attach form: one star
     * per business (E7's 301 reads it, so two stars would be a coin toss).
     *
     * @return int|null the tenant it belongs to, null when the domain is unknown
     */
    public function makePrimaryByDomain(int $domainId): ?int
    {
        $tenantId = (int) $this->db()->fetchOne('SELECT tenant_id FROM tenant_domains WHERE id = ?', [$domainId]);

        if ($tenantId <= 0) {
            return null;
        }

        $this->db()->beginTransaction();

        try {
            $this->db()->executeStatement('UPDATE tenant_domains SET is_primary = 0 WHERE tenant_id = ?', [$tenantId]);
            $this->db()->executeStatement('UPDATE tenant_domains SET is_primary = 1 WHERE id = ?', [$domainId]);
            $this->db()->commit();
        } catch (\Throwable) {
            try {
                $this->db()->rollBack();
            } catch (\Throwable) {
                // nothing to undo twice
            }

            return null;
        }

        return $tenantId;
    }

    /**
     * 08 §6 — ask for the certificate again: back to `pending`, and the next
     * `app:domains:verify` looks at it with fresh eyes.
     */
    public function retrySsl(int $domainId): bool
    {
        if ((int) $this->db()->fetchOne('SELECT COUNT(*) FROM tenant_domains WHERE id = ?', [$domainId]) === 0) {
            return false;
        }

        $this->db()->update('tenant_domains', [
            'ssl_status' => 'pending',
            'ssl_checked_at' => null,
        ], ['id' => $domainId]);

        return true;
    }

    /**
     * Tenant count per status, for the overview (and the fleet chips).
     *
     * @return array<string,int> every status present, zero-filled
     */
    public function countsByStatus(): array
    {
        $out = array_fill_keys(self::STATUSES, 0);

        try {
            $rows = $this->db()->fetchAllAssociative('SELECT status, COUNT(*) AS total FROM tenants GROUP BY status');
        } catch (\Throwable) {
            return $out;
        }

        foreach ($rows as $row) {
            $out[(string) $row['status']] = (int) $row['total'];
        }

        return $out;
    }

    /**
     * Active businesses whose paid period ends within `$days` days.
     *
     * @return array<int,array<string,mixed>>
     */
    public function expiringWithin(int $days = 14): array
    {
        $sql = 'SELECT t.id, t.tenant_key, t.name, t.status,'
            . ' (SELECT MAX(s.period_end) FROM subscriptions s'
            . '   WHERE s.tenant_id = t.id'
            . '     AND s.status IN (\'trialing\',\'active\',\'past_due\')) AS period_end'
            . ' FROM tenants t'
            . ' WHERE t.status = \'active\''
            . ' HAVING period_end IS NOT NULL'
            . ' AND period_end <= DATE_ADD(CURDATE(), INTERVAL ? DAY)'
            . ' ORDER BY period_end ASC';

        try {
            return $this->db()->fetchAllAssociative($sql, [$days]);
        } catch (\Throwable) {
            return [];
        }
    }
}