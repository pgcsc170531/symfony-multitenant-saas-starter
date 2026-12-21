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
        private readonly RestaurantRepository $restaurant,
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

    /**
     * The last N compiled days, newest first — what the report screen lists.
     *
     * @return array<int,array<string,mixed>>
     */
    public function recent(int $limit = 30): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT id, report_date, outlet_id, total_sales, total_stock_in,
                        total_expenses, total_returns, created_datetime
                   FROM daily_reports
                  ORDER BY report_date DESC, outlet_id ASC
                  LIMIT ' . max(1, $limit)
            );
        } catch (\Throwable) {
            return [];
        }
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

        // 8) Total outstanding — the same one rule the dashboard uses. It is the
        // NET of every customer's balance, and it also splits in two: what
        // customers owe the shop (debtors) and what the shop holds for them
        // (deposits). A balance sheet never nets one customer's deposit against
        // another customer's debt, so each side is snapshotted on its own.
        $outstanding = 0.0;
        $owedByCustomers = 0.0;
        $customerDeposits = 0.0;

        foreach ($this->customers->totals() as $parts) {
            $balance = CustomerBalance::balance($parts);

            $outstanding += $balance;

            if ($balance > 0) {
                $owedByCustomers += $balance;
            } else {
                $customerDeposits += abs($balance);
            }
        }

        // Who makes up those two figures, biggest first — the paper names them.
        $outstandingItems = [];
        $depositItems = [];

        foreach ($this->customers->balances() as $row) {
            $entry = [
                'id' => $row['id'],
                'name' => $row['fullname'],
                'mobile' => $row['mobile'],
                'balance' => round(abs((float) $row['balance']), 2),
            ];

            if ((float) $row['balance'] > 0) {
                $outstandingItems[] = $entry;
            } else {
                $depositItems[] = $entry;
            }
        }

        usort($outstandingItems, static fn (array $a, array $b): int => $b['balance'] <=> $a['balance']);
        usort($depositItems, static fn (array $a, array $b): int => $b['balance'] <=> $a['balance']);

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

        // 12) Repayment detail. The receipt reference and the time are carried
        // so the paper can be audited back to the ledger row that made it.
        $repaymentItems = $all(
            'SELECT COALESCE(c.fullname, \'\') AS customer, cl.amount AS amount,
                    COALESCE(cl.payment_method_name, \'\') AS method, cl.note AS note,
                    cl.reference_id AS reference, cl.created_datetime AS at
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

        // The receivables / customer-deposit split (db_upgrade_051).
        if ($this->hasColumn('daily_reports', 'owed_by_customers')) {
            $data['owed_by_customers'] = round($owedByCustomers, 2);
            $data['customer_deposits'] = round($customerDeposits, 2);
        }

        // The customer lists behind those two figures (db_upgrade_052).
        if ($this->hasColumn('daily_reports', 'outstanding_items')) {
            $data['outstanding_items'] = json_encode($outstandingItems, JSON_UNESCAPED_UNICODE);
            $data['deposit_items'] = json_encode($depositItems, JSON_UNESCAPED_UNICODE);
        }

        // 18b) The per-product ledger the slip's opening/sold/closing block prints.
        // Snapshotted like everything else, so the paper never changes under the
        // owner's hand. Skipped entirely on installs without the column.
        if ($this->hasColumn('daily_reports', 'item_ledger')) {
            $data['item_ledger'] = json_encode(
                $this->itemLedger($date, $outletId),
                JSON_UNESCAPED_UNICODE
            );
        }

        // 19) Running cost + margin — restaurant mode only (legacy
        // Dailyreport_model::compile step 19). The kitchen's running cost is a
        // separate book from expenses, so the day's margin is net sales minus
        // the day's running-cost sheet.
        if ($this->hasColumn('daily_reports', 'running_cost') && $this->restaurant->isRestaurantMode()) {
            $sheet = $this->restaurant->sheet($outletId, $date);
            $runningCost = $sheet !== null ? (float) $sheet['total'] : 0.0;
            $netSales = $sales - $returns;
            $margin = round($netSales - $runningCost, 2);

            $data['running_cost'] = $runningCost;
            $data['gross_margin'] = $margin;
            $data['margin_pct'] = $netSales > 0 ? round(($margin / $netSales) * 100, 2) : 0.0;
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

    /**
     * Stock at the END of a day for one product — `_stock_at_date_sum()`.
     *
     * `inventory` may legally hold several rows per (product_code, outlet), so the
     * true stock is the SUM and never the first row. The day's figure is walked
     * BACKWARDS from today's stock: add back what was sold after that day, take off
     * what was received after it, and take off what was returned after it.
     *
     * Negative results clamp to 0, exactly as the legacy helper does.
     */
    public function stockAtDate(string $productCode, int $outletId, string $date): float
    {
        $targetEnd = $date . ' 23:59:59';
        $outletSql = $outletId > 0 ? ' AND outlet_id = ?' : '';

        try {
            $current = (float) ($this->db()->fetchOne(
                'SELECT COALESCE(SUM(qty), 0) FROM inventory WHERE product_code = ?' . $outletSql,
                $outletId > 0 ? [$productCode, $outletId] : [$productCode]
            ) ?: 0);

            $salesAfter = (float) ($this->db()->fetchOne(
                'SELECT COALESCE(SUM(oi.qty), 0)
                   FROM order_items oi JOIN orders o ON o.id = oi.order_id
                  WHERE oi.product_code = ? AND o.status = 1 AND o.ordered_datetime > ?'
                    . ($outletId > 0 ? ' AND o.outlet_id = ?' : ''),
                $outletId > 0 ? [$productCode, $targetEnd, $outletId] : [$productCode, $targetEnd]
            ) ?: 0);

            $purchasesAfter = (float) ($this->db()->fetchOne(
                'SELECT COALESCE(SUM(poi.received_qty), 0)
                   FROM purchase_order_items poi JOIN purchase_order po ON po.id = poi.po_id
                  WHERE poi.product_code = ? AND po.received_datetime > ?'
                    . ($outletId > 0 ? ' AND po.outlet_id = ?' : ''),
                $outletId > 0 ? [$productCode, $targetEnd, $outletId] : [$productCode, $targetEnd]
            ) ?: 0);

            $returnsAfter = (float) ($this->db()->fetchOne(
                'SELECT COALESCE(SUM(ri.qty), 0)
                   FROM return_items ri JOIN orders o ON o.id = ri.order_id
                  WHERE ri.product_code = ? AND o.status = 2 AND o.updated_datetime > ?'
                    . ($outletId > 0 ? ' AND o.outlet_id = ?' : ''),
                $outletId > 0 ? [$productCode, $targetEnd, $outletId] : [$productCode, $targetEnd]
            ) ?: 0);
        } catch (\Throwable) {
            return 0.0;
        }

        $historic = $current + $salesAfter - $purchasesAfter - $returnsAfter;

        return $historic < 0 ? 0.0 : $historic;
    }

    /**
     * The day's per-product ledger: opening, add (received + returned), sold,
     * closing, days-left (closing ÷ 7-day average), retail values and a variance
     * when opening + add − sold does not match the reverse-computed closing stock.
     *
     * Only products that MOVED today are listed (sold, received or returned), which
     * is what keeps the sheet short. Straight port of `_item_ledger()`.
     *
     * @return array<int,array<string,mixed>>
     */
    public function itemLedger(string $date, int $outletId = 0): array
    {
        $start = $date . ' 00:00:00';
        $end = $date . ' 23:59:59';
        $prevDate = date('Y-m-d', strtotime($date . ' -1 day'));
        $sevenStart = date('Y-m-d', strtotime($date . ' -6 day')) . ' 00:00:00';

        try {
            $sold = $this->db()->fetchAllAssociative(
                'SELECT oi.product_code, COALESCE(oi.product_name, \'\') AS name, SUM(oi.qty) AS qty
                   FROM order_items oi JOIN orders o ON o.id = oi.order_id
                  WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 1'
                    . ($outletId > 0 ? ' AND o.outlet_id = ?' : '')
                    . ' GROUP BY oi.product_code, oi.product_name',
                $outletId > 0 ? [$start, $end, $outletId] : [$start, $end]
            );

            $received = $this->db()->fetchAllAssociative(
                'SELECT poi.product_code, COALESCE(p.name, poi.product_code) AS name, SUM(poi.received_qty) AS qty
                   FROM purchase_order_items poi
                   JOIN purchase_order po ON po.id = poi.po_id
                   LEFT JOIN products p ON p.code = poi.product_code
                  WHERE po.received_datetime >= ? AND po.received_datetime <= ? AND poi.received_qty > 0'
                    . ($outletId > 0 ? ' AND po.outlet_id = ?' : '')
                    . ' GROUP BY poi.product_code, p.name',
                $outletId > 0 ? [$start, $end, $outletId] : [$start, $end]
            );

            $returns = $this->db()->fetchAllAssociative(
                'SELECT ri.product_code, COALESCE(p.name, ri.product_code) AS name, SUM(ri.qty) AS qty
                   FROM return_items ri
                   JOIN orders o ON o.id = ri.order_id
                   LEFT JOIN products p ON p.code = ri.product_code
                  WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 2'
                    . ($outletId > 0 ? ' AND o.outlet_id = ?' : '')
                    . ' GROUP BY ri.product_code, p.name',
                $outletId > 0 ? [$start, $end, $outletId] : [$start, $end]
            );

            $seven = $this->db()->fetchAllAssociative(
                'SELECT oi.product_code, SUM(oi.qty) AS qty
                   FROM order_items oi JOIN orders o ON o.id = oi.order_id
                  WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 1'
                    . ($outletId > 0 ? ' AND o.outlet_id = ?' : '')
                    . ' GROUP BY oi.product_code',
                $outletId > 0 ? [$sevenStart, $end, $outletId] : [$sevenStart, $end]
            );
        } catch (\Throwable) {
            return [];
        }

        $move = [];

        foreach ([['rows' => $sold, 'key' => 'sold'], ['rows' => $received, 'key' => 'add'], ['rows' => $returns, 'key' => 'add']] as $group) {
            foreach ($group['rows'] as $row) {
                $code = (string) $row['product_code'];

                if (!isset($move[$code])) {
                    $move[$code] = ['name' => (string) $row['name'], 'sold' => 0.0, 'add' => 0.0];
                }

                $move[$code][$group['key']] += (float) $row['qty'];
            }
        }

        if ($move === []) {
            return [];
        }

        // Canonical names + retail prices for the moved products.
        $codes = array_keys($move);
        $nameMap = [];
        $priceMap = [];

        try {
            $placeholders = implode(',', array_fill(0, \count($codes), '?'));
            foreach ($this->db()->fetchAllAssociative(
                'SELECT code, name, retail_price FROM products WHERE code IN (' . $placeholders . ')',
                $codes
            ) as $row) {
                $nameMap[(string) $row['code']] = (string) $row['name'];
                $priceMap[(string) $row['code']] = (float) $row['retail_price'];
            }
        } catch (\Throwable) {
            // names/prices fall back to what the line carried
        }

        $sevenMap = [];
        foreach ($seven as $row) {
            $sevenMap[(string) $row['product_code']] = (float) $row['qty'];
        }

        $ledger = [];

        foreach ($move as $code => $m) {
            $name = ($nameMap[$code] ?? '') !== '' ? $nameMap[$code] : $m['name'];

            $opening = $this->stockAtDate($code, $outletId, $prevDate);
            $closingCross = $this->stockAtDate($code, $outletId, $date);

            $soldQty = $m['sold'];
            $addQty = $m['add'];
            $closing = $opening + $addQty - $soldQty;

            $variance = $closingCross - $closing;
            if (abs($variance) < 0.001) {
                $variance = null;
            }

            $avg = isset($sevenMap[$code]) ? ($sevenMap[$code] / 7.0) : 0.0;
            $daysLeft = null;
            if ($avg > 0) {
                $daysLeft = ($closing > 0) ? round($closing / $avg) : 0;
            }

            $price = $priceMap[$code] ?? 0.0;

            $ledger[] = [
                'code' => $code,
                'name' => $name,
                'opening' => $opening,
                'add' => $addQty,
                'sold' => $soldQty,
                'closing' => $closing,
                'days_left' => $daysLeft,
                'price' => $price,
                'opening_value' => $opening * $price,
                'sold_value' => $soldQty * $price,
                'closing_value' => $closing * $price,
                'value' => $closing * $price,
                'variance' => $variance,
            ];
        }

        usort($ledger, static fn (array $a, array $b): int => strcmp((string) $a['name'], (string) $b['name']));

        return $ledger;
    }

    /**
     * The Daily Stock report: every product in stock, with the quantity it had on a
     * given day and what that was worth at retail.
     *
     * `$outletId === 0` means ALL outlets, and then the day's figure is the sum of
     * each outlet's own walk — never a single call with outlet 0, because the
     * reverse walk must respect the same scope as the current stock it starts from.
     *
     * @return array{rows: array<int,array<string,mixed>>, total_value: float, current_total: float}
     */
    public function stockOnDate(string $date, int $outletId = 0): array
    {
        try {
            $invSql = 'SELECT product_code, SUM(qty) AS total_qty FROM inventory';
            $invBind = [];

            if ($outletId > 0) {
                $invSql .= ' WHERE outlet_id = ?';
                $invBind[] = $outletId;
            }

            $invSql .= ' GROUP BY product_code';

            $current = [];
            foreach ($this->db()->fetchAllAssociative($invSql, $invBind) as $row) {
                $current[(string) $row['product_code']] = (float) $row['total_qty'];
            }

            if ($current === []) {
                return ['rows' => [], 'total_value' => 0.0, 'current_total' => 0.0];
            }

            $outletIds = [$outletId];

            if ($outletId === 0) {
                $outletIds = array_map(
                    static fn (array $o): int => (int) $o['id'],
                    $this->db()->fetchAllAssociative('SELECT id FROM outlets ORDER BY id ASC')
                );
            }

            $codes = array_keys($current);
            $placeholders = implode(',', array_fill(0, \count($codes), '?'));

            $products = $this->db()->fetchAllAssociative(
                'SELECT code, name, retail_price FROM products WHERE code IN (' . $placeholders . ') ORDER BY name ASC',
                $codes
            );
        } catch (\Throwable) {
            return ['rows' => [], 'total_value' => 0.0, 'current_total' => 0.0];
        }

        $rows = [];
        $totalValue = 0.0;
        $currentTotal = 0.0;

        foreach ($products as $product) {
            $code = (string) $product['code'];
            $price = (float) $product['retail_price'];
            $currentQty = $current[$code] ?? 0.0;

            $historyQty = 0.0;
            foreach ($outletIds as $id) {
                $historyQty += $this->stockAtDate($code, (int) $id, $date);
            }

            $value = $historyQty * $price;
            $totalValue += $value;
            $currentTotal += $currentQty * $price;

            $rows[] = [
                'code' => $code,
                'name' => (string) $product['name'],
                'price' => $price,
                'current_qty' => $currentQty,
                'history_qty' => $historyQty,
                'value' => $value,
            ];
        }

        return ['rows' => $rows, 'total_value' => $totalValue, 'current_total' => $currentTotal];
    }

    /** Decode the JSON columns so a view never has to. */
    private function decode(array $row): array
    {
        foreach ([
            'sales_items', 'stock_in_items', 'expense_items', 'repayment_items',
            'payment_methods', 'return_items', 'po_created_items', 'top_customers',
            'cashier_data', 'item_ledger', 'outstanding_items', 'deposit_items',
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
