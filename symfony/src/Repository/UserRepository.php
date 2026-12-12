<?php

declare(strict_types=1);

namespace App\Repository;

use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F1.2 — users and staff.
 *
 * Port of `Setting_model::fetch_user_data()` / `record_user_count()` and the
 * writes in `Setting::insertUser/updateUser/deleteUser`.
 *
 * List scoping is the legacy rule, not a new one:
 *   role 1 -> every user
 *   role 2 -> users in the operator's outlet
 *   role 3 -> only the operator (the legacy query also applies the outlet
 *             filter; this port uses `id` alone so a role 3 with no outlet
 *             still sees their own account, which is what the screen means)
 *   role >3 -> users in the operator's outlet
 *
 * Role and outlet names are joined here instead of the N+1 lookups the legacy
 * view performed per row.
 */
final class UserRepository
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /** @return array{0:array<int,string>,1:array<int,mixed>} */
    private function scope(SessionUser $operator): array
    {
        $where = [];
        $params = [];

        // A manager sees only their own account; the outlet filter the legacy
        // also applied hid a manager whose outlet was 0 from their own profile.
        if ($operator->role === 3) {
            $where[] = 'u.id = ?';
            $params[] = $operator->id;

            return [$where, $params];
        }

        if ($operator->role > 1) {
            $where[] = 'u.outlet_id = ?';
            $params[] = $operator->outlet;
        }

        return [$where, $params];
    }

    private const SELECT = 'SELECT u.id, u.fullname, u.email, u.role_id, u.outlet_id, u.status,
                                  r.name AS role_name, o.name AS outlet_name
                             FROM users u
                        LEFT JOIN roles r ON r.id = u.role_id
                        LEFT JOIN outlets o ON o.id = u.outlet_id';

    /** @return array<int,array<string,mixed>> */
    public function page(SessionUser $operator, int $limit, int $offset): array
    {
        [$where, $params] = $this->scope($operator);

        $sql = self::SELECT
            . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . ' ORDER BY u.id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);

        return $this->db()->fetchAllAssociative($sql, $params);
    }

    public function count(SessionUser $operator): int
    {
        [$where, $params] = $this->scope($operator);

        $sql = 'SELECT COUNT(*) FROM users u'
            . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where));

        return (int) $this->db()->fetchOne($sql, $params);
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db()->fetchAssociative(self::SELECT . ' WHERE u.id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> all roles, oldest first (legacy order) */
    public function roles(): array
    {
        return $this->db()->fetchAllAssociative('SELECT id, name FROM roles ORDER BY id ASC');
    }

    public function roleExists(int $roleId): bool
    {
        return (bool) $this->db()->fetchOne('SELECT 1 FROM roles WHERE id = ? LIMIT 1', [$roleId]);
    }

    /**
     * The stored hash of one account, for the "current password" check on the
     * change-password screen. `find()` deliberately does not carry it: a list row
     * has no business holding a credential.
     */
    public function passwordHash(int $id): ?string
    {
        $hash = $this->db()->fetchOne('SELECT password FROM users WHERE id = ? LIMIT 1', [$id]);

        return \is_string($hash) && $hash !== '' ? $hash : null;
    }

    /**
     * The outlet choices for the form: role 1 gets every active outlet, anyone
     * else gets only their own (even if it is marked inactive, as the legacy).
     *
     * @return array<int,array<string,mixed>>
     */
    public function outletsFor(SessionUser $operator): array
    {
        if ($operator->role === 1) {
            return $this->db()->fetchAllAssociative(
                'SELECT id, name FROM outlets WHERE status = 1 ORDER BY name ASC'
            );
        }

        return $this->db()->fetchAllAssociative(
            'SELECT id, name FROM outlets WHERE id = ?',
            [$operator->outlet]
        );
    }

    public function emailTaken(string $email, ?int $exceptId = null): bool
    {
        if ($exceptId === null) {
            return (bool) $this->db()->fetchOne('SELECT 1 FROM users WHERE email = ? LIMIT 1', [$email]);
        }

        return (bool) $this->db()->fetchOne(
            'SELECT 1 FROM users WHERE email = ? AND id <> ? LIMIT 1',
            [$email, $exceptId]
        );
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        $this->db()->insert('users', $data);

        return (int) $this->db()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        $this->db()->update('users', $data, ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db()->delete('users', ['id' => $id]);
    }
}
