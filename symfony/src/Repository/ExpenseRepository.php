<?php

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * Expenses — a port of the read and write side of `Expenses.php`.
 *
 * An expense is money the shop spent: a number, a category, the outlet it belongs
 * to, a date, an amount and a reason. `status = 1` means live; deleting sets the row
 * aside rather than erasing it, which keeps the audit trail the dashboard's expense
 * card is built from.
 *
 * The filters are written ONCE, as a list of conditions, and rendered against either
 * `expenses` or a joined `expenses e`. The rows, the three summary figures and the
 * category cards therefore cannot disagree — the legacy screen repeated every filter
 * by hand for each of them.
 */
final class ExpenseRepository
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /* -------------------------------------------------------------------- reads */

    /**
     * The filters the screen posts, already qualified for one table alias, so the
     * same scope can be used against `expenses` and against a joined `expenses e`
     * without being written twice (or rewritten by a regex — which is how one alias
     * silently went missing).
     *
     * A cashier (role > 1) is pinned to their own outlet, the legacy rule.
     *
     * @return array{0:string,1:list<mixed>} the WHERE fragment and its parameters
     */
    private function scope(int $role, int $userOutlet, string $number, string $category, string $outlet, string $start, string $end, string $alias = ''): array
    {
        $a = $alias === '' ? '' : $alias . '.';
        $parts = [$a . 'status = 1'];
        $params = [];

        if ($role > 1) {
            $parts[] = $a . 'outlet_id = ?';
            $params[] = $userOutlet;
        }

        if ($number !== '') {
            $parts[] = $a . 'expenses_number LIKE ?';
            $params[] = $number . '%';
        }

        if ($outlet !== '' && $outlet !== '-') {
            $parts[] = $a . 'outlet_id = ?';
            $params[] = (int) $outlet;
        }

        if ($category !== '' && $category !== '-') {
            $parts[] = $a . 'expense_category = ?';
            $params[] = (int) $category;
        }

        if ($start !== '' && $end !== '') {
            $parts[] = '(' . $a . 'date >= ? AND ' . $a . 'date <= ?)';
            $params[] = $start;
            $params[] = $end;
        }

        return [implode(' AND ', $parts), $params];
    }

    /**
     * The screen: three summary figures, the category cards and the rows.
     *
     * @return array{summary:array<string,float>,categories:list<array<string,mixed>>,rows:list<array<string,mixed>>}
     */
    public function screen(int $role, int $userOutlet, string $number, string $category, string $outlet, string $start, string $end, string $dateFormat): array
    {
        [$where, $params] = $this->scope($role, $userOutlet, $number, $category, $outlet, $start, $end);

        $today = date('Y-m-d');
        $monthStart = date('Y-m-01');
        $monthEnd = date('Y-m-t');

        $summary = [
            'today' => $this->sum('SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE ' . $where . ' AND date = ?', [...$params, $today]),
            'month' => $this->sum('SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE ' . $where . ' AND date >= ? AND date <= ?', [...$params, $monthStart, $monthEnd]),
            'total' => $this->sum('SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE ' . $where, $params),
        ];

        [$joinedWhere, $joinedParams] = $this->scope($role, $userOutlet, $number, $category, $outlet, $start, $end, 'e');

        $categories = [];

        foreach ($this->db()->fetchAllAssociative(
            'SELECT ec.id, ec.name, COALESCE(SUM(e.amount), 0) AS total
               FROM expense_categories ec
               JOIN expenses e ON e.expense_category = ec.id AND ' . $joinedWhere . '
           GROUP BY ec.id, ec.name
           ORDER BY total DESC',
            $joinedParams
        ) as $row) {
            if ((float) $row['total'] <= 0) {
                continue;
            }

            $categories[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'total' => (float) $row['total'],
            ];
        }

        $rows = [];

        foreach ($this->db()->fetchAllAssociative(
            'SELECT * FROM expenses WHERE ' . $where . ' ORDER BY date DESC, id DESC',
            $params
        ) as $row) {
            $stamp = strtotime((string) $row['date']);

            $rows[] = [
                'id' => (int) $row['id'],
                'number' => (string) $row['expenses_number'],
                'category' => $this->categoryName((int) $row['expense_category']),
                'category_id' => (int) $row['expense_category'],
                'outlet' => (string) $row['outlet_name'],
                'date' => $stamp === false ? (string) $row['date'] : date($dateFormat, $stamp),
                'amount' => (float) $row['amount'],
                'reason' => (string) $row['reason'],
            ];
        }

        return ['summary' => $summary, 'categories' => $categories, 'rows' => $rows];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM expenses WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> live categories, with their kind */
    public function categories(): array
    {
        return $this->db()->fetchAllAssociative(
            "SELECT id, name, kind FROM expense_categories WHERE status = '1' ORDER BY name ASC"
        );
    }

    /** @return list<array<string,mixed>> every category, live or not (the admin list) */
    public function allCategories(): array
    {
        return $this->db()->fetchAllAssociative('SELECT * FROM expense_categories ORDER BY name ASC');
    }

    /** @return array<string,mixed>|null */
    public function findCategory(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM expense_categories WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? null : $row;
    }

    public function categoryName(int $id): string
    {
        $name = $this->db()->fetchOne('SELECT name FROM expense_categories WHERE id = ? LIMIT 1', [$id]);

        return $name === false || $name === null ? '' : (string) $name;
    }

    public function categoryNameTaken(string $name, int $ignoreId = 0): bool
    {
        return false !== $this->db()->fetchOne(
            'SELECT id FROM expense_categories WHERE name = ? AND id <> ? LIMIT 1',
            [$name, $ignoreId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function outlets(): array
    {
        return $this->db()->fetchAllAssociative('SELECT id, name FROM outlets ORDER BY name ASC');
    }

    /**
     * How many expenses a category carries — asked before disabling it, because an
     * expense pointing at a missing category shows a blank row forever.
     */
    public function categoryUsage(int $categoryId): int
    {
        return (int) $this->db()->fetchOne(
            'SELECT COUNT(*) FROM expenses WHERE expense_category = ?',
            [$categoryId]
        );
    }

    /* ------------------------------------------------------------------- writes */

    /** The next expense number, in the legacy format `EXP-0001`. */
    public function nextNumber(): string
    {
        $max = (int) $this->db()->fetchOne('SELECT COALESCE(MAX(id), 0) FROM expenses');

        return 'EXP-' . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /** @param array<string,mixed> $data */
    public function insert(array $data): int
    {
        $this->db()->insert('expenses', $data);

        return (int) $this->db()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        $this->db()->update('expenses', $data, ['id' => $id]);
    }

    /** Set an expense aside rather than erasing it. */
    public function delete(int $id, int $userId): void
    {
        $this->db()->update('expenses', [
            'status' => '0',
            'updated_user_id' => $userId,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $id]);
    }

    /** @param array<string,mixed> $data */
    public function insertCategory(array $data): int
    {
        $this->db()->insert('expense_categories', $data);

        return (int) $this->db()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function updateCategory(int $id, array $data): void
    {
        $this->db()->update('expense_categories', $data, ['id' => $id]);
    }

    private function sum(string $sql, array $params): float
    {
        try {
            return round((float) $this->db()->fetchOne($sql, $params), 2);
        } catch (\Throwable) {
            return 0.0;
        }
    }
}
