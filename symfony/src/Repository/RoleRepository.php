<?php

declare(strict_types=1);

namespace App\Repository;

use App\Security\PermissionCatalogue;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F1.3 — roles and permissions: data access.
 *
 * Port of the reads in `Setting::roles()` (roles, their permissions, and how
 * many users sit on each) and the writes in `Setting::save_role()` /
 * `Setting::delete_role()`.
 *
 * Two differences, both deliberate and both recorded on the feature page:
 *   • permissions are folded to their canonical key on read, so a role written
 *     before the upgrade ('sales') and one written now ('sales.view') tick the
 *     same box — and un-ticking it actually revokes it;
 *   • keys the catalogue does not know are preserved on save instead of being
 *     silently dropped (a module this build has not ported yet must not lose
 *     its grant because somebody renamed a role).
 */
final class RoleRepository
{
    /** @var bool|null `role_permissions` presence, resolved once per request */
    private ?bool $hasPermissionsTable = null;

    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /**
     * Pre-roles installs (and the F0 bootstrap database) have `roles` but no
     * `role_permissions`; the screen then shows the roles with no grants rather
     * than a 500.
     */
    private function hasPermissionsTable(): bool
    {
        if ($this->hasPermissionsTable !== null) {
            return $this->hasPermissionsTable;
        }

        try {
            $this->hasPermissionsTable = $this->db()
                ->createSchemaManager()
                ->tablesExist(['role_permissions']);
        } catch (\Throwable) {
            $this->hasPermissionsTable = false;
        }

        return $this->hasPermissionsTable;
    }

    /**
     * Every role, oldest first (the legacy order), each with its canonical
     * permission keys and the number of users on it.
     *
     * @return array<int,array{id:int,name:string,description:string,is_system:int,permissions:array<int,string>,user_count:int}>
     */
    public function all(): array
    {
        $roles = $this->db()->fetchAllAssociative(
            'SELECT id, name, description, is_system FROM roles ORDER BY id ASC'
        );

        $permissions = $this->permissionsByRole();
        $counts = $this->userCounts();

        $out = [];

        foreach ($roles as $role) {
            $id = (int) $role['id'];

            $out[] = [
                'id' => $id,
                'name' => (string) $role['name'],
                'description' => (string) ($role['description'] ?? ''),
                'is_system' => (int) ($role['is_system'] ?? 0),
                'permissions' => $permissions[$id] ?? [],
                'user_count' => $counts[$id] ?? 0,
            ];
        }

        return $out;
    }

    /**
     * @return array{id:int,name:string,description:string,is_system:int,permissions:array<int,string>,user_count:int}|null
     */
    public function find(int $id): ?array
    {
        $role = $this->db()->fetchAssociative(
            'SELECT id, name, description, is_system FROM roles WHERE id = ?',
            [$id]
        );

        if ($role === false) {
            return null;
        }

        return [
            'id' => (int) $role['id'],
            'name' => (string) $role['name'],
            'description' => (string) ($role['description'] ?? ''),
            'is_system' => (int) ($role['is_system'] ?? 0),
            'permissions' => $this->permissionsByRole()[$id] ?? [],
            'user_count' => $this->userCounts()[$id] ?? 0,
        ];
    }

    /** How many accounts are on this role — the "cannot delete" guard. */
    public function usersUsing(int $id): int
    {
        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM users WHERE role_id = ?', [$id]);
    }

    public function create(string $name, string $description, int $createdUserId): int
    {
        $this->db()->insert('roles', [
            'name' => $name,
            'description' => $description,
            // A role made here is never a built-in one, so it may be deleted.
            'is_system' => 0,
            'created_user_id' => $createdUserId,
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db()->lastInsertId();
    }

    public function update(int $id, string $name, string $description): void
    {
        $this->db()->update('roles', [
            'name' => $name,
            'description' => $description,
        ], ['id' => $id]);
    }

    /**
     * Replace a role's grants with the ticked ones, keeping any key the
     * catalogue does not know (see the class note). One transaction, so a
     * failure can never leave a role half-granted.
     *
     * @param array<int,string> $checked canonical keys coming from the matrix
     */
    public function savePermissions(int $id, array $checked): void
    {
        if (!$this->hasPermissionsTable()) {
            return;
        }

        $stored = $this->permissionsByRole()[$id] ?? [];
        $unknown = PermissionCatalogue::split($stored)['unknown'];

        $final = [];

        foreach (array_merge($checked, $unknown) as $permission) {
            $permission = trim((string) $permission);

            if ($permission !== '' && !\in_array($permission, $final, true)) {
                $final[] = $permission;
            }
        }

        $db = $this->db();
        $db->beginTransaction();

        try {
            $db->delete('role_permissions', ['role_id' => $id]);

            foreach ($final as $permission) {
                $db->insert('role_permissions', [
                    'role_id' => $id,
                    'permission' => $permission,
                ]);
            }

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();

            throw $e;
        }
    }

    /** Delete the role and its grants together (the legacy deleted both). */
    public function delete(int $id): void
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            if ($this->hasPermissionsTable()) {
                $db->delete('role_permissions', ['role_id' => $id]);
            }

            $db->delete('roles', ['id' => $id]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();

            throw $e;
        }
    }

    /**
     * @return array<int,array<int,string>> role id => canonical permission keys
     */
    private function permissionsByRole(): array
    {
        if (!$this->hasPermissionsTable()) {
            return [];
        }

        $rows = $this->db()->fetchAllAssociative(
            'SELECT role_id, permission FROM role_permissions ORDER BY id ASC'
        );

        $byRole = [];

        foreach ($rows as $row) {
            $byRole[(int) $row['role_id']][] = (string) $row['permission'];
        }

        foreach ($byRole as $roleId => $stored) {
            $byRole[$roleId] = PermissionCatalogue::split($stored)['known'];
        }

        return $byRole;
    }

    /** @return array<int,int> role id => number of users on it */
    private function userCounts(): array
    {
        $rows = $this->db()->fetchAllAssociative(
            'SELECT role_id, COUNT(*) AS c FROM users GROUP BY role_id'
        );

        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row['role_id']] = (int) $row['c'];
        }

        return $counts;
    }
}
