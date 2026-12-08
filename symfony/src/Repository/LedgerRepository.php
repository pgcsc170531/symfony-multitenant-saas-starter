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

    public function __construct(private readonly TenantContext $tenant)
    {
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
     * Credit available to spend: a NEGATIVE balance is money the shop is holding.
     * Outstanding balances and carries leave nothing to spend.
     */
    public function availableCredit(int $customerId): float
    {
        return max(0.0, -1 * $this->balance($customerId));
    }
}
