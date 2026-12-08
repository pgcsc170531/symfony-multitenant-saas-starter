<?php

namespace App\Repository;

use App\Domain\CustomerBalance;
use App\Tenancy\TenantContext;

/**
 * The daily report — the snapshot the shop files at closing time.
 *
 * This is `Dailyreport_model::compile()` ported query by query. The report is a
 * SNAPSHOT on purpose: the figures are computed once and stored in `daily_reports`,
 * so a late offline sync cannot silently rewrite yesterday's paper. Reprinting a
 * day therefore prints what was compiled, not what the tables say today — same as
 * the legacy behaviour.
 *
 * Every rule is copied, not re-derived:
 *   • sales   = SUM(orders.grandtotal) where status = 1 (returns are status = 2)
 *   • returns are stored NEGATIVE (`-1 * grandtotal`) so they subtract on the sheet
 *   • the payment split is by `payment_method_id` (1 cash, 8 transfer, 10 POS,
 *     everything else "other")
 *   • outstanding is the ONE balance rule (carry + orders due + debits − credits)
 *     summed over every customer, never a second formula
 *
 * Additive columns (`pos_total`) are written only when the install has them, the
 * same way the legacy model guards with `field_exists()`.
 */
final class DailyReportRepository
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly CustomerRepository $customers,
    ) {
    }

    private function db(): \Doctrine\DBAL\Connection
    {
        return $this->tenant->db();
    }

    /** The stored snapshot for a date + outlet, or null when it was never compiled. */
    public function report(string $date, int $outletId = 0): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                'SELECT * FROM daily_reports WHERE report_date = ? AND outlet_id = ? LIMIT 1',
                [$date, $outletId]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $this->decode($row);
    }

    /**
     * The snapshot, compiling it first if this date has never been compiled —
     * exactly what `Dailyreport::sales_slip()` does before it prints.
     */
    public function ensure(string $date, int $outletId = 0): ?array
    {
        $report = $this->report($date, $outletId);

        if ($report !== null) {
            return $report;
        }

        $this->compile($date, $outletId);

        return $this->report($date, $outletId);
    }

    /** Compute and store (insert or update) the day, returning its row id. */
    public function compile(string $date, int $outletId = 0): int
    {
        $start = $date . ' 00:00:00';
        $end = $date . ' 23:59:59';

        $outletWhere = $outletId > 0 ? ' AND o.outlet_id = ?' : '';
        $outletBind = $outletId > 0 ? [$outletId] : [];
        $expenseWhere = $outletId > 0 ? ' AND outlet_id = ?' : '';
        $poWhere = $outletId > 0 ? ' AND po.outlet_id = ?' : '';

        $db = $this->db();
        $window = [$start, $end];

        $one = function (string $sql, array $bind) use ($db): float {
            try {
                return (float) ($db->fetchOne($sql, $bind) ?: 0);
            } catch (\Throwable) {
                return 0.0;
            }
        };

        $all = function (string $sql, array $bind) use ($db): array {
            try {
                return $db->fetchAllAssociative($sql, $bind);
            } catch (\Throwable) {
                return [];
            }
        };

        // 1) Total sales.
        $sales = $one(
            'SELECT COALESCE(SUM(grandtotal), 0) FROM orders o
              WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 1' . $outletWhere,
            [...$window, ...$outletBind]
        );

        // 2) Stock-in value: purchase-order lines actually received today.
        $stockIn = $one(
            'SELECT COALESCE(SUM(poi.received_qty * poi.cost), 0)
               FROM purchase_order_items poi
               JOIN purchase_order po ON po.id = poi.po_id
              WHERE po.received_datetime >= ? AND po.received_datetime <= ?' . $poWhere,
            [...$window, ...$outletBind]
        );

        // 3) Expenses.
        $expenses = $one(
            'SELECT COALESCE(SUM(amount), 0) FROM expenses
              WHERE created_datetime >= ? AND created_datetime <= ? AND status = 1' . $expenseWhere,
            [...$window, ...$outletBind]
        );

        // 4) Cash / transfer / other / POS split.
        $tender = function (string $methodSql) use ($one, $window): float {
            return $one(
                'SELECT COALESCE(SUM(payment_amount), 0) FROM order_payments
                  WHERE created_datetime >= ? AND created_datetime <= ? AND status = 1 AND ' . $methodSql,
                $window
            );
        };

        $cash = $tender('payment_method_id = 1');
        $transfer = $tender('payment_method_id = 8');
        $other = $tender('payment_method_id NOT IN (1, 8)');
        $pos = $tender('payment_method_id = 10');

        // 5) Cashier accountability.
        $cashiers = $all(
            'SELECT o.created_user_id, COALESCE(u.fullname, \'Unknown\') AS name,
                    COUNT(o.id) AS orders, COALESCE(SUM(o.grandtotal), 0) AS sales
               FROM orders o
               LEFT JOIN users u ON u.id = o.created_user_id
              WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 1' . $outletWhere . '
              GROUP BY o.created_user_id, u.fullname
              ORDER BY sales DESC',
            [...$window, ...$outletBind]
        );

        // 6) Repayments received today (ledger credits).
        $repayments = $one(
            'SELECT COALESCE(SUM(amount), 0) FROM customer_ledger
              WHERE entry_type = \'credit\' AND deleted_at IS NULL
                AND created_datetime >= ? AND created_datetime <= ?',
            $window
        );

        // 7) New credit handed out today.
        $debits = $one(
            'SELECT COALESCE(SUM(grandtotal - paid_amt), 0) FROM orders o
              WHERE o.vt_status = 0 AND o.status = 1
                AND o.ordered_datetime >= ? AND o.ordered_datetime <= ?' . $outletWhere,
            [...$window, ...$outletBind]
        );

        // 8) Total outstanding — the same one rule the dashboard uses.
        $outstanding = 0.0;
        foreach ($this->customers->totals() as $parts) {
            $outstanding += CustomerBalance::balance($parts);
        }

        // 9) Items sold, by product.
        $salesItems = $all(
            'SELECT COALESCE(oi.product_name, \'\') AS name, SUM(oi.qty) AS qty, SUM(oi.qty * oi.price) AS amount
               FROM order_items oi
               JOIN orders o ON o.id = oi.order_id
              WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 1' . $outletWhere . '
              GROUP BY oi.product_code, oi.product_name
              ORDER BY qty DESC',
            [...$window, ...$outletBind]
        );

        // 10) Stock received, by product.
        $stockItems = $all(
            'SELECT COALESCE(p.name, \'\') AS name, SUM(poi.received_qty) AS qty,
                    poi.cost AS cost, SUM(poi.received_qty * poi.cost) AS total
               FROM purchase_order_items poi
               JOIN purchase_order po ON po.id = poi.po_id
               LEFT JOIN products p ON p.code = poi.product_code
              WHERE po.received_datetime >= ? AND po.received_datetime <= ? AND poi.received_qty > 0' . $poWhere . '
              GROUP BY p.name, poi.cost
              ORDER BY qty DESC',
            [...$window, ...$outletBind]
        );

        // 11) Expense detail.
        $expenseItems = $all(
            'SELECT COALESCE(ec.name, \'\') AS category, e.amount AS amount, e.reason AS reason
               FROM expenses e
               LEFT JOIN expense_categories ec ON ec.id = e.expense_category
              WHERE e.created_datetime >= ? AND e.created_datetime <= ? AND e.status = 1' . $expenseWhere . '
              ORDER BY e.id ASC',
            [...$window, ...$outletBind]
        );

        // 12) Repayment detail.
        $repaymentItems = $all(
            'SELECT COALESCE(c.fullname, \'\') AS customer, cl.amount AS amount,
                    COALESCE(cl.payment_method_name, \'\') AS method, cl.note AS note
               FROM customer_ledger cl
               LEFT JOIN customers c ON c.id = cl.customer_id
              WHERE cl.entry_type = \'credit\' AND cl.deleted_at IS NULL
                AND cl.created_datetime >= ? AND cl.created_datetime <= ?
              ORDER BY cl.id ASC',
            $window
        );

        // 13) Returns (orders.status = 2), stored negative.
        $returns = $one(
            'SELECT COALESCE(SUM(-1 * grandtotal), 0) FROM orders o
              WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 2' . $outletWhere,
            [...$window, ...$outletBind]
        );

        // 14) Tax.
        $tax = $one(
            'SELECT COALESCE(SUM(tax), 0) FROM orders o
              WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 1' . $outletWhere,
            [...$window, ...$outletBind]
        );

        // 15) Payment methods, full breakdown.
        $paymentMethods = $all(
            'SELECT COALESCE(payment_method_name, \'\') AS method, SUM(payment_amount) AS amount
               FROM order_payments
              WHERE created_datetime >= ? AND created_datetime <= ? AND status = 1
              GROUP BY payment_method_name
              ORDER BY amount DESC',
            $window
        );

        // 16) Returned items.
        $returnItems = $all(
            'SELECT COALESCE(p.name, \'\') AS name, SUM(ri.qty) AS qty, SUM(ri.qty * ri.price) AS amount
               FROM return_items ri
               JOIN orders o ON o.id = ri.order_id
               LEFT JOIN products p ON p.code = ri.product_code
              WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 2
              GROUP BY p.name
              ORDER BY qty DESC',
            $window
        );

        // 17) Purchase orders raised today.
        $poCreated = $all(
            'SELECT po_number AS number, supplier_name AS supplier, grandTotal AS total, status AS status
               FROM purchase_order
              WHERE created_datetime >= ? AND created_datetime <= ?' . ($outletId > 0 ? ' AND outlet_id = ?' : '') . '
              ORDER BY id ASC',
            [...$window, ...$outletBind]
        );

        // 18) Top customers.
        $topCustomers = $all(
            'SELECT COALESCE(customer_name, \'\') AS name, SUM(grandtotal) AS total
               FROM orders o
              WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 1' . $outletWhere . '
              GROUP BY customer_name
              ORDER BY total DESC
              LIMIT 5',
            [...$window, ...$outletBind]
        );

        $data = [
            'report_date' => $date,
            'outlet_id' => $outletId,
            'total_sales' => $sales,
            'total_stock_in' => $stockIn,
            'total_expenses' => $expenses,
            'cash_total' => $cash,
            'transfer_total' => $transfer,
            'other_payment_total' => $other,
            'total_repayments' => $repayments,
            'total_debits' => $debits,
            'outstanding_balance' => $outstanding,
            'total_returns' => $returns,
            'total_tax' => $tax,
            'sales_items' => json_encode($salesItems, JSON_UNESCAPED_UNICODE),
            'stock_in_items' => json_encode($stockItems, JSON_UNESCAPED_UNICODE),
            'expense_items' => json_encode($expenseItems, JSON_UNESCAPED_UNICODE),
            'repayment_items' => json_encode($repaymentItems, JSON_UNESCAPED_UNICODE),
            'payment_methods' => json_encode($paymentMethods, JSON_UNESCAPED_UNICODE),
            'return_items' => json_encode($returnItems, JSON_UNESCAPED_UNICODE),
            'po_created_items' => json_encode($poCreated, JSON_UNESCAPED_UNICODE),
            'top_customers' => json_encode($topCustomers, JSON_UNESCAPED_UNICODE),
            'cashier_data' => json_encode($cashiers, JSON_UNESCAPED_UNICODE),
            'created_datetime' => date('Y-m-d H:i:s'),
        ];

        // Additive columns: write only what this install actually has.
        if ($this->hasColumn('daily_reports', 'pos_total')) {
            $data['pos_total'] = $pos;
        }

        $existing = $this->db()->fetchAssociative(
            'SELECT id FROM daily_reports WHERE report_date = ? AND outlet_id = ? LIMIT 1',
            [$date, $outletId]
        );

        if (is_array($existing)) {
            $this->db()->update('daily_reports', $data, ['id' => (int) $existing['id']]);

            return (int) $existing['id'];
        }

        $this->db()->insert('daily_reports', $data);

        return (int) $this->db()->lastInsertId();
    }

    /** Decode the JSON columns so a view never has to. */
    private function decode(array $row): array
    {
        foreach ([
            'sales_items', 'stock_in_items', 'expense_items', 'repayment_items',
            'payment_methods', 'return_items', 'po_created_items', 'top_customers',
            'cashier_data', 'item_ledger',
        ] as $key) {
            if (!\array_key_exists($key, $row)) {
                continue;
            }

            $decoded = json_decode((string) $row[$key], true);
            $row[$key] = \is_array($decoded) ? $decoded : [];
        }

        return $row;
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
