<?php

namespace App\Repository;

use App\Domain\CustomerBalance;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * The customer ledger, and the one funnel every money movement goes through.
 *
 * Port of `Constant_model::post_ledger_entry()` / `capture_customer_carry()` /
 * `customer_balance()`. Two things must not be "improved" here:
 *
 * 1. **The carry is captured BEFORE the first ledger row lands.** It freezes what the
 *    previous software said the customer owed, and only orders after `order_id_mark`
 *    count afterwards. Skip that and every historical debt is counted twice.
 * 2. **The row stores the balance it produced** (`balance_after`), so a reprinted
 *    receipt shows that day's balance and never today's.
 */
final class LedgerRepository
{
    private ?array $carries = null;

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SettingRepository $setting,
    ) {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /** @return array<int,object> customer_id => carry row */
    public function carries(): array
    {
        if ($this->carries !== null) {
            return $this->carries;
        }

        $this->carries = [];

        try {
            foreach ($this->db()->fetchAllAssociative(
                'SELECT * FROM customer_balance_carry WHERE deleted_at IS NULL'
            ) as $row) {
                $this->carries[(int) $row['customer_id']] = (object) $row;
            }
        } catch (\Throwable) {
            // No carry table (pre-db_upgrade_004 install): the legacy vt_status rule applies.
        }

        return $this->carries;
    }

    public function carry(int $customerId): ?object
    {
        return $this->carries()[$customerId] ?? null;
    }

    /**
     * Freeze this customer's legacy balance — once, ever.
     *
     * `INSERT IGNORE` on purpose: two tills taking the customer's first deposit at the
     * same moment must not produce an error page, and the unique key means exactly one
     * carry is ever recorded.
     */
    public function captureCarry(int $customerId, ?int $triggerLedgerId, ?int $userId): ?float
    {
        if ($customerId <= 0 || $this->carry($customerId) !== null) {
            return null;
        }

        try {
            $due = (float) $this->db()->fetchOne(
                "SELECT COALESCE(SUM(grandtotal - COALESCE(paid_amt, 0)), 0) FROM orders"
                . " WHERE customer_id = ? AND status = '1' AND vt_status = '0'",
                [$customerId]
            );

            // The boundary is the customer's LAST order of any kind: everything that
            // exists now is covered by the carry, and any new sale gets a higher id.
            $mark = (int) $this->db()->fetchOne(
                'SELECT COALESCE(MAX(id), 0) FROM orders WHERE customer_id = ?',
                [$customerId]
            );

            $now = date('Y-m-d H:i:s');

            $this->db()->executeStatement(
                'INSERT IGNORE INTO customer_balance_carry'
                . ' (customer_id, carry_amount, order_id_mark, carried_datetime,'
                . '  ledger_entry_id, note, created_user_id, created_datetime)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $customerId,
                    $due,
                    $mark,
                    $now,
                    $triggerLedgerId,
                    'Balance brought over from the previous software (recorded on first deposit)',
                    $userId,
                    $now,
                ]
            );
        } catch (\Throwable) {
            return null;   // an install without the carry table keeps working
        }

        $this->carries = null;

        return $due;
    }

    /**
     * Write one ledger row, capturing the carry first and the resulting balance after.
     *
     * @param array<string,mixed> $entry customer_id, entry_type, amount, payment_method_id,
     *                                   payment_method_name, reference_id, note, created_user_id,
     *                                   created_datetime
     */
    public function post(array $entry): int
    {
        $customerId = (int) ($entry['customer_id'] ?? 0);

        $entry['created_datetime'] ??= date('Y-m-d H:i:s');

        $this->captureCarry($customerId, null, isset($entry['created_user_id']) ? (int) $entry['created_user_id'] : null);

        $this->db()->insert('customer_ledger', $entry);

        $id = (int) $this->db()->lastInsertId();

        try {
            $this->db()->update('customer_ledger', ['balance_after' => $this->balance($customerId)], ['id' => $id]);
        } catch (\Throwable) {
            // The column arrived in a later migration; the row is still correct without it.
        }

        return $id;
    }

    /**
     * One customer's position — the SAME arithmetic as `Constant_model::customer_balance()`.
     *
     * balance = carry + unpaid orders + ledger debits − ledger credits
     */
    public function balance(int $customerId): float
    {
        // THE WALK-IN ACCOUNT CARRIES NO BALANCE (see SettingRepository::isWalkIn).
        // Nothing may be booked to it any more, but rows recorded before that rule
        // existed may still be on disk — a stray deposit, an old part-paid sale.
        // Its position is zero, so no screen and no report can show the shop
        // "owing" or being owed by a counter name with nobody to call.
        if ($this->setting->isWalkIn($customerId)) {
            return 0.0;
        }

        $carry = $this->carry($customerId);
        $carryAmount = $carry ? (float) $carry->carry_amount : 0.0;

        $orderWhere = $carry
            ? "customer_id = ? AND status = '1' AND id > " . (int) $carry->order_id_mark
            : "customer_id = ? AND status = '1' AND vt_status = '0'";

        try {
            $due = (float) $this->db()->fetchOne(
                'SELECT COALESCE(SUM(' . str_replace('o.', '', CustomerBalance::ORDER_DUE_AMOUNT) . '), 0)'
                . ' FROM orders WHERE ' . $orderWhere,
                [$customerId]
            );
        } catch (\Throwable) {
            $due = 0.0;
        }

        $debits = 0.0;
        $credits = 0.0;

        try {
            $row = $this->db()->fetchAssociative(
                'SELECT COALESCE(SUM(CASE WHEN entry_type = \'debit\'  THEN amount ELSE 0 END), 0) AS debits,'
                . ' COALESCE(SUM(CASE WHEN entry_type = \'credit\' THEN amount ELSE 0 END), 0) AS credits'
                . ' FROM customer_ledger WHERE customer_id = ? AND deleted_at IS NULL',
                [$customerId]
            );

            if (\is_array($row)) {
                $debits = (float) $row['debits'];
                $credits = (float) $row['credits'];
            }
        } catch (\Throwable) {
            // ignore: a ledger-less install has no debits or credits
        }

        return CustomerBalance::balance([
            'carry' => $carryAmount,
            'orders_due' => $due,
            'ledger_debits' => $debits,
            'ledger_credits' => $credits,
        ]);
    }

    /**
     * The balance as it stood at a moment in time — the receipt fallback for a sale
     * that predates the frozen `orders.current_balance` figure. Same rule as
     * `Constant_model::customer_balance_parts($id, $asOf)`.
     */
    public function balanceAsOf(int $customerId, string $asOf): float
    {
        if ($this->setting->isWalkIn($customerId)) {
            return 0.0;
        }

        if ($customerId <= 0 || $asOf === '') {
            return $this->balance($customerId);
        }

        $carry = $this->carry($customerId);

        if ($carry !== null && !empty($carry->carried_datetime) && (string) $carry->carried_datetime > $asOf) {
            $carry = null;
        }

        $carryAmount = $carry ? (float) $carry->carry_amount : 0.0;
        $orderWhere = $carry
            ? "customer_id = ? AND status = '1' AND id > " . (int) $carry->order_id_mark
            : "customer_id = ? AND status = '1' AND vt_status = '0'";

        try {
            $due = (float) $this->db()->fetchOne(
                'SELECT COALESCE(SUM(' . str_replace('o.', '', CustomerBalance::ORDER_DUE_AMOUNT) . '), 0)'
                . ' FROM orders WHERE ' . $orderWhere . ' AND ordered_datetime <= ?',
                [$customerId, $asOf]
            );
        } catch (\Throwable) {
            $due = 0.0;
        }

        $debits = 0.0;
        $credits = 0.0;

        try {
            $row = $this->db()->fetchAssociative(
                'SELECT COALESCE(SUM(CASE WHEN entry_type = \'debit\' THEN amount ELSE 0 END), 0) AS debits,'
                . ' COALESCE(SUM(CASE WHEN entry_type = \'credit\' THEN amount ELSE 0 END), 0) AS credits'
                . ' FROM customer_ledger WHERE customer_id = ? AND deleted_at IS NULL AND created_datetime <= ?',
                [$customerId, $asOf]
            );

            if (\is_array($row)) {
                $debits = (float) $row['debits'];
                $credits = (float) $row['credits'];
            }
        } catch (\Throwable) {
            // No ledger table: only the order side contributes.
        }

        return CustomerBalance::balance([
            'carry' => $carryAmount,
            'orders_due' => $due,
            'ledger_debits' => $debits,
            'ledger_credits' => $credits,
        ]);
    }

    /**
     * Credit available to spend: a NEGATIVE balance is money the shop is holding.
     * Outstanding balances and carries leave nothing to spend.
     */
    public function availableCredit(int $customerId): float
    {
        return max(0.0, -1 * $this->balance($customerId));
    }

    /* ------------------------------------------------- screens and receipts (F2.1) */

    private const CREDIT_SELECT = 'SELECT l.id, l.customer_id, l.amount, l.payment_method_id,
                                          l.payment_method_name, l.reference_id, l.note,
                                          l.created_user_id, l.created_datetime,
                                          l.updated_datetime, l.deleted_at,
                                          c.fullname AS customer_name,
                                          u.fullname AS received_by
                                     FROM customer_ledger l
                                LEFT JOIN customers c ON c.id = l.customer_id
                                LEFT JOIN users u ON u.id = l.created_user_id';

    /**
     * One ledger entry, whatever its type — the receipt and the edit screen both
     * need it exactly as stored.
     *
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT l.*, c.fullname AS customer_name, u.fullname AS received_by
               FROM customer_ledger l
          LEFT JOIN customers c ON c.id = l.customer_id
          LEFT JOIN users u ON u.id = l.created_user_id
              WHERE l.id = ?',
            [$id]
        );

        return $row === false ? null : $row;
    }

    /**
     * Today's deposits — what the shop has taken in on account, newest first.
     * Soft-deleted rows are left out: a reversed receipt is not money.
     *
     * @return array<int,array<string,mixed>>
     */
    public function creditsOn(string $date, int $limit, int $offset): array
    {
        return $this->db()->fetchAllAssociative(
            self::CREDIT_SELECT
            . " WHERE l.entry_type = 'credit' AND l.deleted_at IS NULL"
            . ' AND DATE(l.created_datetime) = ?'
            . ' ORDER BY l.id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            [$date]
        );
    }

    public function creditsOnCount(string $date): int
    {
        return (int) $this->db()->fetchOne(
            "SELECT COUNT(*) FROM customer_ledger
              WHERE entry_type = 'credit' AND deleted_at IS NULL AND DATE(created_datetime) = ?",
            [$date]
        );
    }

    /** Money taken on account today, for the summary line above the list. */
    public function creditsOnTotal(string $date): float
    {
        return (float) $this->db()->fetchOne(
            "SELECT COALESCE(SUM(amount), 0) FROM customer_ledger
              WHERE entry_type = 'credit' AND deleted_at IS NULL AND DATE(created_datetime) = ?",
            [$date]
        );
    }

    /* ------------------------------------------- the legacy unpaid-sales list */

    /**
     * Every sale that still carries a balance — CI3 `Debit_model::record_debit_count()`
     * / `fetch_debit_data()` (screen: `/debit/view`, "Unpaid Sales (legacy list)").
     *
     * `o.status = 1` is a sale (2 is a return), and `CustomerBalance::ORDERS_DUE`
     * is the one carry rule: a customer with three unpaid sales appears three
     * times. Paying is still done against the CUSTOMER (Receive Payment), never
     * per invoice (AGENTS.md §7.1).
     */
    public function unpaidOrdersCount(): int
    {
        try {
            return (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM orders o ' . CustomerBalance::CARRY_JOIN
                . " WHERE o.status = '1' AND (" . CustomerBalance::ORDERS_DUE . ')'
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function unpaidOrdersPage(int $limit, int $offset): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT o.id, o.customer_id, o.customer_name, o.ordered_datetime, o.outlet_name,'
                . ' o.grandtotal, o.paid_amt, ' . CustomerBalance::ORDER_DUE_AMOUNT . ' AS unpaid'
                . ' FROM orders o ' . CustomerBalance::CARRY_JOIN
                . " WHERE o.status = '1' AND (" . CustomerBalance::ORDERS_DUE . ')'
                . ' ORDER BY o.id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset)
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * The searchable deposit list: customer name (or receipt reference), and an
     * optional date range. Both filters are optional and additive — an empty
     * search is the whole history.
     *
     * @return array<int,array<string,mixed>>
     */
    public function creditsPage(?string $term, ?string $from, ?string $to, int $limit, int $offset): array
    {
        [$where, $params] = $this->creditsFilter($term, $from, $to);

        return $this->db()->fetchAllAssociative(
            self::CREDIT_SELECT . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY l.id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function creditsCount(?string $term, ?string $from, ?string $to): int
    {
        [$where, $params] = $this->creditsFilter($term, $from, $to);

        return (int) $this->db()->fetchOne(
            'SELECT COUNT(*) FROM customer_ledger l LEFT JOIN customers c ON c.id = l.customer_id'
            . ' WHERE ' . implode(' AND ', $where),
            $params
        );
    }

    public function creditsSum(?string $term, ?string $from, ?string $to): float
    {
        [$where, $params] = $this->creditsFilter($term, $from, $to);

        return (float) $this->db()->fetchOne(
            'SELECT COALESCE(SUM(l.amount), 0) FROM customer_ledger l'
            . ' LEFT JOIN customers c ON c.id = l.customer_id'
            . ' WHERE ' . implode(' AND ', $where),
            $params
        );
    }

    /**
     * @return array{0:array<int,string>,1:array<int,mixed>}
     */
    private function creditsFilter(?string $term, ?string $from, ?string $to): array
    {
        $where = ["l.entry_type = 'credit'", 'l.deleted_at IS NULL'];
        $params = [];

        if ($term !== null && trim($term) !== '') {
            $where[] = '(c.fullname LIKE ? OR l.reference_id LIKE ?)';
            $like = '%' . trim($term) . '%';
            $params[] = $like;
            $params[] = $like;
        }

        if ($from !== null && $from !== '') {
            $where[] = 'DATE(l.created_datetime) >= ?';
            $params[] = $from;
        }

        if ($to !== null && $to !== '') {
            $where[] = 'DATE(l.created_datetime) <= ?';
            $params[] = $to;
        }

        return [$where, $params];
    }

    /**
     * Edit amount / method / note of a receipt. The balance the receipt printed is
     * NOT rewritten: it is the figure the customer was handed at the time.
     *
     * @param array<string,mixed> $data
     */
    public function updatePayment(int $id, array $data): void
    {
        $this->db()->update('customer_ledger', $data, ['id' => $id]);
    }

    /** Reverse a receipt without destroying it: the row keeps who reversed it and when. */
    public function softDelete(int $id, int $userId): void
    {
        $this->db()->update('customer_ledger', [
            'deleted_at' => date('Y-m-d H:i:s'),
            'updated_user_id' => $userId,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $id]);
    }

    /**
     * Put a reversed receipt back. Additive to the legacy (which could only delete):
     * the audit columns keep BOTH the reversal and the restoration.
     */
    public function restore(int $id, int $userId, string $note): void
    {
        $this->db()->update('customer_ledger', [
            'deleted_at' => null,
            'updated_user_id' => $userId,
            'updated_datetime' => date('Y-m-d H:i:s'),
            'note' => $note,
        ], ['id' => $id]);
    }

    /**
     * Customers for the picker: name, phone, and what they owe, so the cashier
     * never takes an amount blind.
     *
     * @return array<int,array<string,mixed>>
     */
    public function searchCustomers(string $term, int $limit = 20): array
    {
        $sql = 'SELECT id, fullname, mobile FROM customers';
        $params = [];

        if (trim($term) !== '') {
            $sql .= ' WHERE fullname LIKE ? OR mobile LIKE ?';
            $like = '%' . trim($term) . '%';
            $params[] = $like;
            $params[] = $like;
        }

        // The walk-in account comes first, as it does in the customer list:
        // alphabetical order alone dropped it off the end of the picker once
        // the shop had more than a page of customers.
        $walkIn = $this->setting->defaultCustomerId();
        $first = $walkIn > 0 ? 'CASE WHEN id = ' . $walkIn . ' THEN 0 ELSE 1 END, ' : '';

        $sql .= ' ORDER BY ' . $first . 'fullname ASC LIMIT ' . max(1, $limit);

        $rows = $this->db()->fetchAllAssociative($sql, $params);

        foreach ($rows as $index => $row) {
            $rows[$index]['balance'] = $this->balance((int) $row['id']);
            // The walk-in account has nothing to receive: the picker hides it
            // and the endpoint refuses it, so say which one it is.
            $rows[$index]['is_walk_in'] = $this->setting->isWalkIn((int) $row['id']);
        }

        return $rows;
    }
}
