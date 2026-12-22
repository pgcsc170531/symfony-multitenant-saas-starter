<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\CustomerBalance;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F2.2 — one customer's statement: sales, the ledger journal, and the payments.
 *
 * Port of `Customers::history_sales_ajax()`, `history_ledger_ajax()` and
 * `history_payments_ajax()` — the three tabs of `customer_statement.php`.
 *
 * Three rules are carried over exactly, because each one is a bug in disguise if
 * "simplified":
 *
 * 1. **The ledger journal's last running balance equals the balance above it.**
 *    The journal is built as the union of what is due on orders, the ledger's
 *    credits, the ledger's debit adjustments and — for a customer brought over
 *    from the old software — the frozen carry row. It is sorted by date, the
 *    running total is computed over ALL rows, and only then is the page sliced.
 *    Slicing first would reset the running balance on every page.
 * 2. **The carry decides which orders are debts.** `CustomerBalance::ORDERS_DUE`
 *    is the one rule; using `vt_status` for a carried customer would count their
 *    whole history twice.
 * 3. **The payments total is money the customer PAID.** A ledger debit (a deposit
 *    spent on a sale) appears on that tab because it explains the balance, but
 *    adding it to the total made the figure wrong.
 */
final class CustomerStatementRepository
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly LedgerRepository $ledger,
        private readonly CustomerRepository $customers,
    ) {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /* ------------------------------------------------------------------ sales */

    public function salesCount(int $customerId): int
    {
        return (int) $this->db()->fetchOne(
            'SELECT COUNT(*) FROM orders WHERE customer_id = ?',
            [$customerId]
        );
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function sales(int $customerId, int $limit, int $offset): array
    {
        $orders = $this->db()->fetchAllAssociative(
            'SELECT id, status, subtotal, grandtotal, paid_amt, total_items, ordered_datetime'
            . ' FROM orders WHERE customer_id = ? ORDER BY id DESC'
            . ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            [$customerId]
        );

        foreach ($orders as $index => $order) {
            $orders[$index]['items'] = $this->items((int) $order['id'], (string) $order['status']);
        }

        return $orders;
    }

    /**
     * The items of one order — the sale's own lines, or the returned ones.
     *
     * @return array<int,array{code:string,name:string,qty:float}>
     */
    private function items(int $orderId, string $status): array
    {
        if ($status === '1') {
            try {
                $rows = $this->db()->fetchAllAssociative(
                    'SELECT product_code, product_name, qty FROM order_items WHERE order_id = ? ORDER BY id',
                    [$orderId]
                );
            } catch (\Throwable) {
                return [];
            }

            return array_map(static fn (array $row): array => [
                'code' => (string) $row['product_code'],
                'name' => (string) $row['product_name'],
                'qty' => (float) $row['qty'],
            ], $rows);
        }

        if ($status === '2') {
            try {
                // A return stores the code only; the name has to be looked up.
                $rows = $this->db()->fetchAllAssociative(
                    'SELECT ri.product_code, ri.qty, p.name AS product_name'
                    . ' FROM return_items ri LEFT JOIN products p ON p.code = ri.product_code'
                    . ' WHERE ri.order_id = ? ORDER BY ri.id',
                    [$orderId]
                );
            } catch (\Throwable) {
                return [];
            }

            return array_map(static fn (array $row): array => [
                'code' => (string) $row['product_code'],
                'name' => (string) ($row['product_name'] ?? ''),
                'qty' => (float) $row['qty'],
            ], $rows);
        }

        return [];
    }

    /**
     * The three figures under the sales tab — summed over EVERY order, not the page.
     *
     * @return array{subtotal:float,grandtotal:float,paid:float}
     */
    public function salesTotals(int $customerId): array
    {
        try {
            $row = $this->db()->fetchAssociative(
                'SELECT COALESCE(SUM(subtotal), 0) AS subtotal,'
                . ' COALESCE(SUM(grandtotal), 0) AS grandtotal,'
                . ' COALESCE(SUM(paid_amt), 0) AS paid'
                . ' FROM orders WHERE customer_id = ?',
                [$customerId]
            );
        } catch (\Throwable) {
            $row = null;
        }

        return [
            'subtotal' => (float) ($row['subtotal'] ?? 0),
            'grandtotal' => (float) ($row['grandtotal'] ?? 0),
            'paid' => (float) ($row['paid'] ?? 0),
        ];
    }

    /* ----------------------------------------------------------------- ledger */

    /**
     * The bank-style journal, oldest first, with the running balance on every row.
     *
     * @return array{rows:array<int,array<string,mixed>>,total:int,balance:float}
     */
    public function ledger(int $customerId, int $limit, int $offset): array
    {
        $all = $this->journal($customerId);
        $rows = \array_slice($all, max(0, $offset), max(1, $limit));

        return [
            'rows' => $rows,
            'total' => \count($all),
            'balance' => $this->ledger->balance($customerId),
        ];
    }

    /**
     * The statement for a period — the same journal cut to `$from`..`$to`
     * (inclusive, `Y-m-d`), plus what the account opened and closed at and the
     * two totals.
     *
     * The running balance is the account's own, never re-started at the period:
     * a movement before `$from` moves the opening figure, and a movement after
     * `$to` is simply not listed. That is what lets a customer see how each
     * payment was taken off what they owed.
     *
     * Pass `$describe` when the caller needs the movement worded in another
     * language (the storefront does): it receives the row — `kind`, `ref`,
     * `method` — and returns the line to print. The arithmetic is unaffected.
     *
     * @param (callable(array<string,mixed>):string)|null $describe
     *
     * @return array{rows:array<int,array<string,mixed>>,opening:float,closing:float,debit:float,credit:float,count:int,balance:float}
     */
    public function statementRange(int $customerId, ?string $from, ?string $to, ?callable $describe = null): array
    {
        $opening = 0.0;
        $closing = 0.0;
        $debit = 0.0;
        $credit = 0.0;
        $rows = [];

        foreach ($this->journal($customerId) as $row) {
            $day = substr((string) $row['datetime'], 0, 10);

            if ($from !== null && $day < $from) {
                $opening = (float) $row['balance'];

                continue;
            }

            if ($to !== null && $day > $to) {
                break;
            }

            if ($describe !== null) {
                $row['desc'] = $describe($row);
            }

            $rows[] = $row;

            if ((string) $row['type'] === 'debit') {
                $debit += (float) $row['amount'];
            } else {
                $credit += (float) $row['amount'];
            }

            $closing = (float) $row['balance'];
        }

        if ($rows === []) {
            $closing = $opening;
        }

        return [
            'rows' => $rows,
            'opening' => $opening,
            'closing' => $closing,
            'debit' => $debit,
            'credit' => $credit,
            'count' => \count($rows),
            'balance' => $this->ledger->balance($customerId),
        ];
    }

    /**
     * The whole account as a bank journal, oldest first, every row carrying the
     * balance the account stood at after it. One rule feeds the back-office
     * ledger tab, the printed statement and the storefront's own statement, so
     * two screens can never show different running totals.
     *
     * @return array<int,array<string,mixed>>
     */
    private function journal(int $customerId): array
    {
        $entries = [];

        // 1. What is still owed on orders — the carry rule decides which ones.
        $carry = $this->customers->carry($customerId);
        $where = $carry
            ? "customer_id = ? AND status = '1' AND id > " . (int) $carry->order_id_mark
            : "customer_id = ? AND status = '1' AND vt_status = '0'";

        try {
            $orders = $this->db()->fetchAllAssociative(
                'SELECT id, ordered_datetime, grandtotal, paid_amt FROM orders WHERE ' . $where
                . ' ORDER BY ordered_datetime ASC, id ASC',
                [$customerId]
            );
        } catch (\Throwable) {
            $orders = [];
        }

        foreach ($orders as $order) {
            $debt = max(0.0, (float) $order['grandtotal'] - (float) $order['paid_amt']);

            if ($debt <= 0) {
                continue;
            }

            $entries[] = [
                'dt' => (string) $order['ordered_datetime'],
                'seq' => (int) $order['id'],
                'type' => 'debit',
                'kind' => 'sale',
                'ref' => (string) $order['id'],
                'method' => '',
                'desc' => 'Sale #' . $order['id'],
                'amount' => $debt,
                'link' => '/pos/view_invoice?id=' . $order['id'],
            ];
        }

        // 2/3. The ledger's own rows: credits are payments, debits are deposits spent.
        foreach ($this->liveLedgerRows($customerId) as $row) {
            $isCredit = (string) $row['entry_type'] === 'credit';
            $method = (string) ($row['payment_method_name'] ?? '');
            $reference = (string) ($row['reference_id'] ?? '');

            $entries[] = [
                'dt' => (string) $row['created_datetime'],
                'seq' => (int) $row['id'],
                'type' => $isCredit ? 'credit' : 'debit',
                'kind' => $isCredit ? 'payment' : 'deposit_used',
                'ref' => $reference,
                'method' => $method,
                'desc' => $isCredit
                    ? trim('Payment' . ($method !== '' ? ' (' . $method . ')' : '') . ' ' . $reference)
                    : trim('Deposit used' . ($reference !== '' ? ' (' . $reference . ')' : '')),
                'amount' => (float) $row['amount'],
                'link' => $isCredit ? '/debit/print_receipt?id=' . $row['id'] : null,
            ];
        }

        // 4. Where the old software stopped: the frozen carry opens the journal.
        if ($carry !== null && abs((float) $carry->carry_amount) >= 0.01) {
            $entries[] = [
                'dt' => (string) $carry->carried_datetime,
                'seq' => 0,
                'type' => 'debit',
                'kind' => 'carry',
                'ref' => '',
                'method' => '',
                'desc' => 'Balance brought forward (previous software)',
                'amount' => (float) $carry->carry_amount,
                'link' => null,
            ];
        }

        usort($entries, static function (array $a, array $b): int {
            $byDate = strcmp($a['dt'], $b['dt']);

            return $byDate !== 0 ? $byDate : ($a['seq'] <=> $b['seq']);
        });

        // The running balance is computed over EVERY row; the page is cut after.
        $rows = [];
        $running = 0.0;

        foreach ($entries as $entry) {
            $running += $entry['type'] === 'debit' ? $entry['amount'] : -$entry['amount'];

            $rows[] = [
                'datetime' => $entry['dt'],
                'type' => $entry['type'],
                'kind' => (string) ($entry['kind'] ?? ''),
                'ref' => (string) ($entry['ref'] ?? ''),
                'method' => (string) ($entry['method'] ?? ''),
                'desc' => $entry['desc'],
                'link' => $entry['link'],
                'amount' => $entry['amount'],
                'balance' => $running,
            ];
        }

        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    private function liveLedgerRows(int $customerId): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT id, entry_type, amount, payment_method_name, reference_id, created_datetime'
                . ' FROM customer_ledger WHERE customer_id = ? AND deleted_at IS NULL'
                . ' ORDER BY created_datetime ASC, id ASC',
                [$customerId]
            );
        } catch (\Throwable) {
            return [];   // an install without the ledger keeps the order history
        }
    }

    /* --------------------------------------------------------------- payments */

    /**
     * Money in, newest first. Ledger credits, deposit deductions (negative, for
     * context) and the invoice payments the old till wrote.
     *
     * @return array{rows:array<int,array<string,mixed>>,total:int,paid:float}
     */
    public function payments(int $customerId, int $limit, int $offset): array
    {
        $collected = [];

        foreach ($this->liveLedgerRows($customerId) as $row) {
            $isCredit = (string) $row['entry_type'] === 'credit';
            $method = (string) ($row['payment_method_name'] ?? '');

            $collected[] = [
                'dt' => (string) $row['created_datetime'],
                'user_id' => $row['created_user_id'] ?? null,
                'method' => !$isCredit && $method === '' ? 'DEPOSIT' : $method,
                'amount' => $isCredit ? (float) $row['amount'] : -1 * (float) $row['amount'],
                'type' => $isCredit ? 'ledger' : 'ledger_deduction',
                'id' => (int) $row['id'],
                'ref' => $row['reference_id'] ?? null,
                'note' => $row['note'] ?? null,
            ];
        }

        try {
            $invoice = $this->db()->fetchAllAssociative(
                'SELECT op.payment_amount, op.created_datetime, op.created_user_id, op.payment_method_name'
                . ' FROM orders o INNER JOIN order_payments op ON op.order_id = o.id'
                . ' WHERE o.customer_id = ? AND op.payment_method_id <> ?',
                [$customerId, 99]
            );
        } catch (\Throwable) {
            $invoice = [];
        }

        foreach ($invoice as $row) {
            $collected[] = [
                'dt' => (string) $row['created_datetime'],
                'user_id' => $row['created_user_id'] ?? null,
                'method' => (string) ($row['payment_method_name'] ?? ''),
                'amount' => (float) $row['payment_amount'],
                'type' => 'invoice',
                'id' => null,
                'ref' => null,
                'note' => null,
            ];
        }

        usort($collected, static fn (array $a, array $b): int => strcmp($b['dt'], $a['dt']));

        // Only money actually handed over counts; a deposit spent is a movement,
        // not a payment.
        $paid = 0.0;

        foreach ($collected as $row) {
            if ($row['type'] !== 'ledger_deduction') {
                $paid += $row['amount'];
            }
        }

        $names = $this->userNames();
        $page = $this->formatPayments(\array_slice($collected, max(0, $offset), max(1, $limit)), $names);

        return [
            'rows' => $page,
            'total' => \count($collected),
            'paid' => $paid,
        ];
    }

    /**
     * @param  array<int,array<string,mixed>> $rows
     * @param  array<int,string>              $names
     * @return array<int,array<string,mixed>>
     */
    private function formatPayments(array $rows, array $names): array
    {
        foreach ($rows as $index => $row) {
            $userId = (int) ($row['user_id'] ?? 0);
            $rows[$index]['received_by'] = $userId > 0 ? ($names[$userId] ?? '') : '';
            unset($rows[$index]['user_id']);
        }

        return $rows;
    }

    /** @return array<int,string> user id => full name, for the "received by" column */
    private function userNames(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative('SELECT id, fullname FROM users');
        } catch (\Throwable) {
            return [];
        }

        $names = [];

        foreach ($rows as $row) {
            $names[(int) $row['id']] = (string) $row['fullname'];
        }

        return $names;
    }

    /* -------------------------------------------------------------- statement */

    /**
     * The figures above the tabs: what the account stands at and the two running
     * totals. `balance` comes from the one ledger rule.
     *
     * @return array<string,mixed>
     */
    public function statement(int $customerId): array
    {
        $parts = $this->customers->totalsOne($customerId);
        $sales = $this->salesTotals($customerId);
        $balance = $this->ledger->balance($customerId);

        return [
            'balance' => $balance,
            'state' => $balance > 0 ? 'owes' : ($balance < 0 ? 'credit' : 'settled'),
            'carry' => (float) ($parts['carry'] ?? 0),
            'orders_due' => (float) ($parts['orders_due'] ?? 0),
            'ledger_debits' => (float) ($parts['ledger_debits'] ?? 0),
            'ledger_credits' => (float) ($parts['ledger_credits'] ?? 0),
            'sales' => $sales,
            'outstanding_on_sales' => round($sales['grandtotal'] - $sales['paid'], 2),
            // The formula, so the screen can show HOW the balance was reached.
            'formula' => [
                'carry' => (float) ($parts['carry'] ?? 0),
                'orders' => (float) ($parts['orders_due'] ?? 0),
                'debits' => (float) ($parts['ledger_debits'] ?? 0),
                'credits' => (float) ($parts['ledger_credits'] ?? 0),
            ],
        ];
    }
}
