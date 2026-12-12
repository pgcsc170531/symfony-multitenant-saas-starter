<?php

declare(strict_types=1);

namespace App\Repository;

use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F1.1 — outlets.
 *
 * Port of `Setting_model::fetch_outlet_data()` / `record_outlet_count()` and the
 * direct writes in `Setting::insertOutlet/updateOutlet/deleteOutlet`.
 *
 * The list is scoped exactly like the legacy query: a role above 1 sees only
 * their own outlet; role 1 sees every outlet, newest first.
 */
final class OutletRepository
{
    private const COLUMNS = 'id, name, address, contact_number, receipt_footer, status';

    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /** @return array<int,array<string,mixed>> */
    public function page(SessionUser $user, int $limit, int $offset): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM outlets';
        $params = [];

        if ($user->role > 1) {
            $sql .= ' WHERE id = ?';
            $params[] = $user->outlet;
        }

        $sql .= ' ORDER BY id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);

        return $this->db()->fetchAllAssociative($sql, $params);
    }

    public function count(SessionUser $user): int
    {
        $sql = 'SELECT COUNT(*) FROM outlets';
        $params = [];

        if ($user->role > 1) {
            $sql .= ' WHERE id = ?';
            $params[] = $user->outlet;
        }

        return (int) $this->db()->fetchOne($sql, $params);
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT ' . self::COLUMNS . ' FROM outlets WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        $this->db()->insert('outlets', $data);

        return (int) $this->db()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        $this->db()->update('outlets', $data, ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db()->delete('outlets', ['id' => $id]);
    }
}
