<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F5.4 — Expense orders: data access.
 *
 * Legacy `Expenseorder::insertReturnOrder()` stores an expense order as an
 * `orders` row with `status = 2` and negative money, exactly like a refund,
 * because the confirmation and voucher screens are shared. This repository
 * keeps that shape and fills every NOT NULL column the legacy insert omitted.
 */
final class ExpenseOrderRepository
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /** @return array<int,array<string,mixed>> */
    public function recent(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));

        try {
            return $this->db()->fetchAllAssociative(
                "SELECT id, ordered_datetime, outlet_name, remark, subtotal, paid_amt, created_user_id"
                . " FROM orders WHERE status = '2'"
                . ' ORDER BY id DESC LIMIT ' . $limit
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                "SELECT o.*, u.fullname AS staff_name
                   FROM orders o
              LEFT JOIN users u ON u.id = o.created_user_id
                  WHERE o.id = ? AND o.status = '2' LIMIT 1",
                [$id]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /**
     * Record one expense order.
     *
     * @return array{id:int,total:float}
     */
    public function create(int $outletId, float $amount, string $remark, int $userId): array
    {
        $outlet = $this->db()->fetchAssociative(
            'SELECT * FROM outlets WHERE id = ? LIMIT 1',
            [$outletId]
        ) ?: [];

        $money = '-' . number_format($amount, 2, '.', '');
        $now = date('Y-m-d H:i:s');

        $this->db()->insert('orders', [
            'ordered_datetime' => $now,
            'outlet_id' => $outletId,
            'outlet_name' => (string) ($outlet['name'] ?? ''),
            'outlet_address' => (string) ($outlet['address'] ?? ''),
            'outlet_contact' => (string) ($outlet['contact_number'] ?? ''),
            'outlet_receipt_footer' => (string) ($outlet['receipt_footer'] ?? ''),
            'gift_card' => '',
            'subtotal' => $money,
            'discount_total' => '0',
            'discount_percentage' => '',
            'tax' => '0',
            'grandtotal' => $money,
            'total_items' => '0',
            'payment_method' => 1,
            'payment_method_name' => '',
            'cheque_number' => '',
            'paid_amt' => $money,
            'return_change' => '0',
            'created_user_id' => $userId,
            'fullname' => '',
            'created_datetime' => $now,
            'updated_user_id' => 0,
            'updated_datetime' => '0000-00-00 00:00:00',
            'vt_status' => 1,
            'status' => 2,
            'refund_status' => 1,
            'remark' => $remark,
            'card_number' => '',
            'current_balance' => '0',
            'offline_credit' => 0,
        ]);

        return ['id' => (int) $this->db()->lastInsertId(), 'total' => round($amount, 2)];
    }
}