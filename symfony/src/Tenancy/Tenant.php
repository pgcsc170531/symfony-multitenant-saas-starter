<?php

namespace App\Tenancy;

/**
 * One resolved tenant — the Symfony twin of the constants `SP_TENANT_KEY`,
 * `SP_TENANT_DB` and `SP_TENANT_STATUS` that the CI3 hook defines.
 *
 * Immutable on purpose: a tenant cannot change mid-request, and nothing can
 * "set" a database name on it later (docs/migration/03 §2).
 */
final class Tenant
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly string $dbName,
        public readonly string $status,
        public readonly string $host,
    ) {
    }

    /**
     * Statuses allowed to reach the application — identical to
     * TenantResolver::$serviceable in the legacy app.
     */
    public function isServiceable(): bool
    {
        return \in_array($this->status, ['active', 'suspended', 'provisioning'], true);
    }

    /** Read-only tenants may look but not write (suspended, provisioning). */
    public function isReadOnly(): bool
    {
        return $this->status !== 'active';
    }

    /** @return array<string,string> what /health reports; never a secret. */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'name' => $this->name,
            'db' => $this->dbName,
            'status' => $this->status,
            'host' => $this->host,
        ];
    }
}
