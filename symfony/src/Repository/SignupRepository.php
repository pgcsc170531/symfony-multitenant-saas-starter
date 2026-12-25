<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.4 — Self-service signup: data access.
 *
 * Port of the registry queries in `application/controllers/Signup.php`
 * (stage S6). The three questions the form asks — is this address free, is this
 * email already registered, and what has become of the shop I just made — are
 * the whole file. Everything else is the provisioner's job.
 *
 * The registry is the only database touched here: the business database does
 * not exist yet when the form is submitted, and by the time it does the worker
 * owns it.
 */
final class SignupRepository
{
    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /** Is the requested shop address (`tenant_key`) already someone's? */
    public function keyExists(string $key): bool
    {
        return (int) $this->db()->fetchOne(
            'SELECT COUNT(*) FROM tenants WHERE tenant_key = ?',
            [$key]
        ) > 0;
    }

    /** Is one shop already registered with this email? It is the sign-in name. */
    public function emailExists(string $email): bool
    {
        return (int) $this->db()->fetchOne(
            'SELECT COUNT(*) FROM tenants WHERE contact_email = ?',
            [$email]
        ) > 0;
    }

    /**
     * Register the business. It starts as `requested`: a row with no database
     * until the worker (or the inline attempt right after this insert) builds
     * it.
     *
     * @param array<string,mixed> $data
     */
    public function create(array $data): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db()->insert('tenants', [
            'tenant_key' => (string) $data['tenant_key'],
            'name' => (string) $data['name'],
            'db_name' => (string) $data['db_name'],
            'status' => 'requested',
            // 10 — an agency signs up through the same door: the kind decides
            // which surface the tenant gets, nothing else.
            'kind' => (string) ($data['kind'] ?? 'business'),
            'plan_id' => empty($data['plan_id']) ? null : (int) $data['plan_id'],
            'contact_name' => (string) ($data['contact_name'] ?? ''),
            'contact_email' => (string) ($data['contact_email'] ?? ''),
            'contact_phone' => (string) ($data['contact_phone'] ?? ''),
            'notes' => (string) ($data['notes'] ?? ''),
            'created_datetime' => $now,
            'updated_datetime' => $now,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * The four facts the waiting page and its poll need.
     *
     * @return array<string,mixed>|null
     */
    public function byKey(string $key): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT tenant_key, name, status, status_reason, db_name'
            . ' FROM tenants WHERE tenant_key = ? LIMIT 1',
            [$key]
        );

        return $row === false ? null : $row;
    }
}
