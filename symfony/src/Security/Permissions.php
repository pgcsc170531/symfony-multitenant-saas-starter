<?php

namespace App\Security;

use App\Tenancy\TenantContext;

/**
 * Permission checks — a port of `Constant_model::can()`.
 *
 * The keys are unchanged (`customers.edit`, `pos.discount`, …) so the roles a
 * shop already configured keep working. The legacy fallbacks are kept on
 * purpose, because dropping them would lock real shops out of their own data:
 *
 *   • role 1 (super admin) bypasses every check;
 *   • an empty role is nobody;
 *   • a tenant without the `role_permissions` table is permissive (pre-roles
 *     installs);
 *   • a role with no mapped permissions is permissive (not yet migrated).
 */
final class Permissions
{
    /** @var array<string,array<int,string>>|null role => keys, per request */
    private ?array $byRole = null;

    public function __construct(private readonly TenantContext $tenant)
    {
    }

    public function can(SessionUser $user, string $permission): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->role <= 0) {
            return false;
        }

        $map = $this->rolePermissions();

        if ($map === null) {
            return true;          // no role_permissions table
        }

        if (!isset($map[$user->role]) || $map[$user->role] === []) {
            return true;          // role not mapped yet
        }

        return array_intersect(self::variants($permission), $map[$user->role]) !== [];
    }

    /**
     * The map the Alpine layer receives as `window.APP.perms` — one entry per
     * key the shell actually asks about, so the payload stays small.
     *
     * @param  array<int,string> $keys
     * @return array<string,bool>
     */
    public function flags(SessionUser $user, array $keys): array
    {
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $this->can($user, $key);
        }

        return $out;
    }

    /**
     * Variants of a key, because the legacy catalogue contains both canonical
     * and older spellings of the same permission.
     *
     * @return array<int,string>
     */
    public static function variants(string $permission): array
    {
        $keys = [$permission];

        // `settings.users` <-> `users`, `customers.add` <-> `add_customer`
        if (str_contains($permission, '.')) {
            [$module, $action] = explode('.', $permission, 2);
            $keys[] = $action;
            $keys[] = $action . '_' . $module;
            $keys[] = $module . '_' . $action;
        }

        return array_values(array_unique($keys));
    }

    /** @return array<int,array<int,string>>|null null when the table is absent */
    private function rolePermissions(): ?array
    {
        if ($this->byRole !== null) {
            return $this->byRole;
        }

        try {
            if (!$this->tenant->db()->createSchemaManager()->tablesExist(['role_permissions'])) {
                return $this->byRole = null;
            }

            $rows = $this->tenant->db()->fetchAllAssociative('SELECT role_id, permission FROM role_permissions');
        } catch (\Throwable) {
            return $this->byRole = null;
        }

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['role_id']][] = (string) $row['permission'];
        }

        return $this->byRole = $map;
    }
}
