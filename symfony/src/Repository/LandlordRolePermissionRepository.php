<?php

declare(strict_types=1);

namespace App\Repository;

use App\Security\ConsolePermissionCatalogue;
use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.2 — the console's role → permission rows.
 *
 * Mirror of the tenant app's `role_permissions` (F1.3), for the registry: a
 * flat table of `(role, permission)` pairs. Roles are the values of
 * `landlord_users.role`; the keys are `ConsolePermissionCatalogue::KEYS`.
 *
 * A registry that has not run `landlord_003_console_permissions.sql` yet has no
 * such table — the lookup then answers with the catalogue's built-in seeds, so
 * a half-migrated deployment keeps working instead of locking every operator
 * out. Anything that is not `owner` and not seeded is still refused.
 */
final class LandlordRolePermissionRepository
{
    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * The keys stored for one role.
     *
     * @return array<int,string>
     */
    public function forRole(string $role): array
    {
        try {
            $rows = $this->db()->fetchFirstColumn(
                'SELECT permission FROM landlord_role_permissions WHERE role = ?',
                [$role]
            );
        } catch (\Throwable) {
            return ConsolePermissionCatalogue::ROLES[$role] ?? [];
        }

        return array_map(static fn ($value): string => (string) $value, $rows);
    }

    /**
     * Replace a role's permissions (used by the seeder and by tests).
     *
     * @param array<int,string> $permissions
     */
    public function replace(string $role, array $permissions): void
    {
        $db = $this->db();
        $db->delete('landlord_role_permissions', ['role' => $role]);

        foreach (array_values(array_unique($permissions)) as $permission) {
            $db->insert('landlord_role_permissions', [
                'role' => $role,
                'permission' => $permission,
            ]);
        }
    }
}
