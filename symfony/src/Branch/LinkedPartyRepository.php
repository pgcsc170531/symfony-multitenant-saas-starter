<?php

declare(strict_types=1);

namespace App\Branch;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * The shadow rows each side of a supply link needs in its own books
 * (db_upgrade_048 added the columns):
 *
 *   • supplier side: one `customers` row, kind='linked_tenant' — the buyer
 *     appears in the POS customer picker and on its customer ledger.
 *   • buyer side: one `suppliers` row, kind='linked_tenant' — the supplier
 *     appears on purchase orders and the supplier ledger.
 *
 * Both are keyed by `linked_link_id` (the registry link id), never by name.
 */
final class LinkedPartyRepository
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /** @return int|null customer id in the supplier's database */
    public function ensureCustomerForLink(int $linkId, string $buyerKey, string $buyerName): ?int
    {
        if ($linkId <= 0 || !$this->hasColumn('customers', 'linked_link_id')) {
            return null;
        }

        $existing = $this->existingId('customers', $linkId);

        if ($existing !== null) {
            return $existing;
        }

        $now = date('Y-m-d H:i:s');

        try {
            $this->db()->insert('customers', [
                'fullname' => mb_substr($buyerName !== '' ? $buyerName : $buyerKey, 0, 499),
                'email' => '',
                'mobile' => '',
                'kind' => 'linked_tenant',
                'linked_link_id' => $linkId,
                'linked_tenant' => $buyerKey,
                'created_user_id' => 0,
                'created_datetime' => $now,
                'current_balance' => 0,
                'branch' => 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->existingId('customers', $linkId);
        } catch (\Throwable) {
            return null;
        }

        return (int) $this->db()->lastInsertId();
    }

    /** @return int|null supplier id in the buyer's database */
    public function ensureSupplierForLink(int $linkId, string $supplierKey, string $supplierName): ?int
    {
        if ($linkId <= 0 || !$this->hasColumn('suppliers', 'linked_link_id')) {
            return null;
        }

        $existing = $this->existingId('suppliers', $linkId);

        if ($existing !== null) {
            return $existing;
        }

        $now = date('Y-m-d H:i:s');

        try {
            $this->db()->insert('suppliers', [
                'name' => mb_substr($supplierName !== '' ? $supplierName : $supplierKey, 0, 499),
                'tax' => 0,
                'email' => '',
                'address' => '',
                'tel' => '',
                'fax' => '',
                'kind' => 'linked_tenant',
                'linked_link_id' => $linkId,
                'linked_tenant' => $supplierKey,
                'created_user_id' => 0,
                'created_datetime' => $now,
                'updated_user_id' => 0,
                'updated_datetime' => $now,
                'status' => 1,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->existingId('suppliers', $linkId);
        } catch (\Throwable) {
            return null;
        }

        return (int) $this->db()->lastInsertId();
    }

    private function existingId(string $table, int $linkId): ?int
    {
        try {
            $value = $this->db()->fetchOne(
                'SELECT id FROM ' . $table . ' WHERE linked_link_id = ? LIMIT 1',
                [$linkId]
            );
        } catch (\Throwable) {
            return null;
        }

        return $value === false || $value === null ? null : (int) $value;
    }

    private function hasColumn(string $table, string $column): bool
    {
        try {
            return (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            ) > 0;
        } catch (\Throwable) {
            return false;
        }
    }
}
