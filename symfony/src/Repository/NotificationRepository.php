<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F5.3 — Notifications: data access.
 *
 * Port of `application/models/Notification_model.php`. The legacy model stores
 * both broadcasts (`user_id IS NULL`) and per-operator rows in the same table;
 * every read and write keeps that visibility rule. Tenancy comes from
 * App\Tenancy\TenantContext only; never name a database.
 */
final class NotificationRepository
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /** @param int|null $userId null = broadcast to every operator */
    public function add(
        ?int $userId,
        string $type,
        string $title,
        string $message = '',
        ?string $link = null
    ): int {
        $this->db()->insert('notifications', [
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'is_read' => 0,
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db()->lastInsertId();
    }

    public function unreadCount(int $userId): int
    {
        try {
            return (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM notifications'
                . ' WHERE is_read = 0 AND (user_id = ? OR user_id IS NULL)',
                [$userId]
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function feed(int $userId, int $limit = 30): array
    {
        $limit = max(1, min(500, $limit));

        try {
            return $this->db()->fetchAllAssociative(
                'SELECT id, user_id, type, title, message, link, is_read, created_datetime'
                . ' FROM notifications'
                . ' WHERE (user_id = ? OR user_id IS NULL)'
                . ' ORDER BY id DESC LIMIT ' . $limit,
                [$userId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    public function markRead(int $id, int $userId): int
    {
        try {
            return (int) $this->db()->executeStatement(
                'UPDATE notifications SET is_read = 1'
                . ' WHERE id = ? AND (user_id = ? OR user_id IS NULL)',
                [$id, $userId]
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    public function markAllRead(int $userId): int
    {
        try {
            return (int) $this->db()->executeStatement(
                'UPDATE notifications SET is_read = 1'
                . ' WHERE is_read = 0 AND (user_id = ? OR user_id IS NULL)',
                [$userId]
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    /** The end-of-day wrap-up has already been queued for this date? */
    public function eodExistsFor(string $date): bool
    {
        try {
            return $this->db()->fetchOne(
                "SELECT id FROM notifications WHERE type = 'eod' AND title = ? LIMIT 1",
                ['End of day: ' . $date]
            ) !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    public function eodExistsToday(): bool
    {
        try {
            return $this->db()->fetchOne(
                "SELECT id FROM notifications WHERE type = 'eod'"
                . ' AND DATE(created_datetime) = CURDATE() LIMIT 1'
            ) !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Threshold alert: low stock (summed inventory qty between 1 and 5). */
    public function generateLowStockAlerts(): int
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT p.code, p.name, COALESCE(SUM(i.qty), 0) AS qty'
                . ' FROM products p'
                . ' LEFT JOIN inventory i ON i.product_code = p.code'
                . ' GROUP BY p.code, p.name'
                . ' HAVING qty > 0 AND qty <= 5'
                . ' ORDER BY qty ASC'
                . ' LIMIT 15'
            );
        } catch (\Throwable) {
            return 0;
        }

        $added = 0;

        foreach ($rows as $r) {
            $title = 'Low stock: ' . (string) $r['name'];
            $exists = $this->db()->fetchOne(
                "SELECT id FROM notifications WHERE type = 'low_stock'"
                . ' AND title = ? AND DATE(created_datetime) = CURDATE() LIMIT 1',
                [$title]
            );

            if ($exists !== false) {
                continue;
            }

            $qty = $r['qty'];
            if (is_numeric($qty) && (float) $qty === (float) (int) $qty) {
                $qty = (string) (int) $qty;
            }

            $this->add(
                null,
                'low_stock',
                $title,
                'Only ' . $qty . ' left in stock (' . (string) $r['code'] . ').',
                '/dashboard/low_stock'
            );
            $added++;
        }

        return $added;
    }

    /** Admin alert: high-value expenses for today (>= threshold). */
    public function generateHighExpenseAlerts(float $threshold = 10000): int
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT id, expenses_number, amount, reason'
                . ' FROM expenses'
                . ' WHERE status = 1 AND amount >= ' . $threshold
                . ' AND DATE(created_datetime) = CURDATE()'
                . ' ORDER BY amount DESC'
                . ' LIMIT 10'
            );
        } catch (\Throwable) {
            return 0;
        }

        $added = 0;

        foreach ($rows as $r) {
            $number = (string) $r['expenses_number'];
            $title = 'High expense: ' . $number;
            $exists = $this->db()->fetchOne(
                "SELECT id FROM notifications WHERE type = 'high_expense'"
                . ' AND title = ? AND DATE(created_datetime) = CURDATE() LIMIT 1',
                [$title]
            );

            if ($exists !== false) {
                continue;
            }

            $this->add(
                null,
                'high_expense',
                $title,
                'An expense of ' . number_format((float) $r['amount'], 2) . ' was recorded.',
                '/expenses/view'
            );
            $added++;
        }

        return $added;
    }
}