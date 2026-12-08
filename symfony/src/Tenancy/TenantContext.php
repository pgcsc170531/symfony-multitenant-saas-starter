<?php

namespace App\Tenancy;

use Doctrine\DBAL\Connection;

/**
 * The tenant of THIS request: who it is, and its database connection.
 *
 * This is the only sanctioned way for application code to touch data
 * (docs/migration/03 §2). A controller that asks for a database name is a
 * review reject; a controller that injects this and calls `db()` is not.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    public function __construct(private readonly Registry $registry)
    {
    }

    public function isResolved(): bool
    {
        return $this->tenant !== null;
    }

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function tenant(): Tenant
    {
        if ($this->tenant === null) {
            throw new \LogicException('No tenant is resolved for this request.');
        }

        return $this->tenant;
    }

    public function key(): string
    {
        return $this->tenant()->key;
    }

    public function dbName(): string
    {
        return $this->tenant()->dbName;
    }

    public function isReadOnly(): bool
    {
        return $this->tenant()->isReadOnly();
    }

    /** The connection for this tenant. Memoised by the Registry. */
    public function db(): Connection
    {
        return $this->registry->connectionFor($this->dbName());
    }

    public function registry(): Registry
    {
        return $this->registry;
    }
}
