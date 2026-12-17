<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * Gift cards — port of the queries in `application/controllers/Gift_card.php`.
 *
 * A card is created UNUSED (`status = 0`), is marked used (`status = 1`) by the
 * POS when redeemed, and may only be deleted while unused. The list is newest
 * first, exactly like the legacy `SELECT * FROM gift_card ORDER BY id DESC`.
 */
final class GiftCardRepository
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /** @return array<int,array<string,mixed>> */
    public function page(int $limit, int $offset = 0): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT id, card_number, value, expiry_date, status, created_datetime'
                . ' FROM gift_card ORDER BY id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset)
            );
        } catch (\Throwable) {
            return [];
        }
    }

    public function count(): int
    {
        try {
            return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM gift_card');
        } catch (\Throwable) {
            return 0;
        }
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                'SELECT id, card_number, value, expiry_date, status, created_datetime'
                . ' FROM gift_card WHERE id = ? LIMIT 1',
                [$id]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    public function numberTaken(string $cardNumber, ?int $exceptId = null): bool
    {
        $sql = 'SELECT id FROM gift_card WHERE card_number = ?';
        $params = [$cardNumber];

        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }

        try {
            return $this->db()->fetchOne($sql . ' LIMIT 1', $params) !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        $this->db()->insert('gift_card', $data);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Delete only an unused card. A redeemed card is part of a sale's records and
     * must stay; the legacy form only offered Delete on unused rows too.
     */
    public function deleteUnused(int $id): bool
    {
        try {
            $affected = $this->db()->executeStatement(
                "DELETE FROM gift_card WHERE id = ? AND status = '0'",
                [$id]
            );
        } catch (\Throwable) {
            return false;
        }

        return $affected > 0;
    }
}