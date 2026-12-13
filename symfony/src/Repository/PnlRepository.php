<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F3.1 — profit and loss.
 *
 * The legacy computed the cost of goods one ORDER at a time (a query for the
 * items of every order in the range, plus another for its payments), which is
 * why a busy month took seconds. The arithmetic is exactly the same here, but
 * the costs and the payment methods come back in two grouped queries per batch
 * of 500 orders.
 *
 * Two rules are preserved verbatim because they change the numbers:
 *
 *   1. **`margin = grandtotal − cost − tax`** — tax collected is not income.
 *   2. **A return is stored negative** (grand, tax and cost all flip sign) so the
 *      same subtraction keeps working and the margin gives back the profit that
 *      was booked on goods the customer brought back. The legacy's returns half
 *      was added later for exactly this reason; without it the report overstated
 *      profit by the margin on returned goods.
 */
final class PnlRepository
{
    private const CHUNK = 500;

    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /**
     * The report screen: every sale in the window (and every return), with the
     * cost of the goods, the tax, and the margin each one produced.
     *
     * @return array{rows:list<array<string,mixed>>,totals:array<string,mixed>}
     */
    public function report(string $from, string $to, int $outletId = 0): array
    {
        $sales = $this->orders('1', $from, $to, $outletId);
        $returns = $this->orders('2', $from, $to, $outletId);

        $saleCosts = $this->costOfSales(array_column($sales, 'id'));
        $returnCosts = $this->costOfReturns(array_column($returns, 'id'));
        $payments = $this->paymentNames(array_column($sales, 'id'));

        $rows = [];
        $grand = 0.0;
        $cost = 0.0;
        $tax = 0.0;
        $margin = 0.0;

        foreach ($sales as $order) {
            $id = (int) $order['id'];
            $eachCost = $saleCosts[$id] ?? 0.0;
            $eachGrand = (float) $order['grandtotal'];
            $eachTax = (float) $order['tax'];
            $eachMargin = $eachGrand - $eachCost - $eachTax;

            $grand += $eachGrand;
            $cost += $eachCost;
            $tax += $eachTax;
            $margin += $eachMargin;

            $rows[] = [
                'id' => $id,
                'type' => 'sale',
                'datetime' => (string) $order['ordered_datetime'],
                'outlet' => (string) ($order['outlet_name'] ?? ''),
                'payment' => $payments[$id] ?? '-',
                'grandtotal' => $eachGrand,
                'cost' => $eachCost,
                'tax' => $eachTax,
                'margin' => $eachMargin,
                'margin_percent' => $eachGrand > 0 ? round($eachMargin / $eachGrand * 100, 1) : 0.0,
            ];
        }

        // Returns are stored as negative figures, so the same rule holds and the
        // margin gives back what the sale had booked.
        foreach ($returns as $order) {
            $id = (int) $order['id'];
            $eachCost = -1 * abs($returnCosts[$id] ?? 0.0);
            $eachGrand = -1 * abs((float) $order['grandtotal']);
            $eachTax = -1 * abs((float) $order['tax']);
            $eachMargin = $eachGrand - $eachCost - $eachTax;

            $grand += $eachGrand;
            $cost += $eachCost;
            $tax += $eachTax;
            $margin += $eachMargin;

            $rows[] = [
                'id' => $id,
                'type' => 'return',
                'datetime' => (string) $order['ordered_datetime'],
                'outlet' => (string) ($order['outlet_name'] ?? ''),
                'payment' => (string) ($order['payment_method_name'] ?? '') !== ''
                    ? (string) $order['payment_method_name']
                    : 'Return',
                'grandtotal' => $eachGrand,
                'cost' => $eachCost,
                'tax' => $eachTax,
                'margin' => $eachMargin,
                'margin_percent' => $eachGrand != 0 ? round($eachMargin / $eachGrand * 100, 1) : 0.0,
            ];
        }

        $expenses = $this->expenses($from, $to, $outletId);

        return [
            'rows' => $rows,
            'totals' => [
                'grand' => round($grand, 2),
                'cost' => round($cost, 2),
                'tax' => round($tax, 2),
                'margin' => round($margin, 2),
                'margin_percent' => $grand > 0 ? round($margin / $grand * 100, 1) : 0.0,
                'expenses' => round($expenses, 2),
                'net' => round($margin - $expenses, 2),
            ],
        ];
    }

    /**
     * The graph screen: net profit and running costs per outlet for the last
     * twelve months, oldest first.
     *
     * @param  list<array{id:int,name:string}> $outlets
     * @return array{labels:list<string>,months:list<string>,series:list<array<string,mixed>>,expense_series:list<array<string,mixed>>,revenue_series:list<array<string,mixed>>,summary:array<string,float|int>}
     */
    public function graph(array $outlets, int $outletId = 0): array
    {
        $months = [];
        $labels = [];

        for ($i = 11; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime(date('Y-m-01') . " -$i months"));
            $months[] = $ym;
            $labels[] = date('M Y', strtotime($ym . '-01'));
        }

        $first = $months[0] . '-01 00:00:00';
        $last = date('Y-m-01 00:00:00', strtotime($months[11] . '-01 +1 month'));

        if ($outletId > 0) {
            $outlets = array_values(array_filter($outlets, static fn (array $o): bool => $o['id'] === $outletId));
        }

        $revenue = $this->revenueByMonth($first, $last, $outletId);
        $costs = $this->itemCostByMonth($first, $last, $outletId);
        $spend = $this->expensesByMonth(substr($first, 0, 10), substr($last, 0, 10), $outletId);

        $series = [];
        $expenseSeries = [];
        $revenueSeries = [];
        $summary = ['revenue' => 0.0, 'expenses' => 0.0, 'net_profit' => 0.0, 'months' => \count($months)];

        foreach ($outlets as $outlet) {
            $net = [];
            $exp = [];
            $turnover = [];

            foreach ($months as $ym) {
                $key = $outlet['id'] . '|' . $ym;
                $monthRevenue = $revenue[$key]['revenue'] ?? 0.0;
                $monthTax = $revenue[$key]['tax'] ?? 0.0;
                $monthCost = $costs[$key] ?? 0.0;
                $monthExpenses = $spend[$key] ?? 0.0;

                $gross = $monthRevenue - ($monthCost + $monthTax);
                $monthNet = $gross - $monthExpenses;

                $net[] = round($monthNet, 2);
                $exp[] = round($monthExpenses, 2);
                $turnover[] = round($monthRevenue, 2);

                $summary['revenue'] += $monthRevenue;
                $summary['expenses'] += $monthExpenses;
                $summary['net_profit'] += $monthNet;
            }

            $series[] = ['name' => $outlet['name'], 'data' => $net];
            $expenseSeries[] = ['name' => $outlet['name'], 'data' => $exp];
            $revenueSeries[] = ['name' => $outlet['name'], 'data' => $turnover];
        }

        $summary['revenue'] = round($summary['revenue'], 2);
        $summary['expenses'] = round($summary['expenses'], 2);
        $summary['net_profit'] = round($summary['net_profit'], 2);

        return [
            'labels' => $labels,
            'months' => $months,
            'series' => $series,
            'expense_series' => $expenseSeries,
            'revenue_series' => $revenueSeries,
            'summary' => $summary,
        ];
    }

    /* ---------------------------------------------------------------- queries */

    /** @return list<array<string,mixed>> */
    private function orders(string $status, string $from, string $to, int $outletId): array
    {
        $sql = 'SELECT id, ordered_datetime, outlet_name, grandtotal, tax, payment_method_name'
            . ' FROM orders WHERE status = ? AND ordered_datetime >= ? AND ordered_datetime <= ?';
        $params = [$status, $from, $to];

        if ($outletId > 0) {
            $sql .= ' AND outlet_id = ?';
            $params[] = $outletId;
        }

        $sql .= ' ORDER BY ordered_datetime DESC, id DESC';

        try {
            return $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Cost of the goods on each sale — one grouped query per batch of ids.
     *
     * @param  list<int|string> $orderIds
     * @return array<int,float>
     */
    private function costOfSales(array $orderIds): array
    {
        $costs = [];

        foreach (array_chunk($orderIds, self::CHUNK) as $chunk) {
            $ids = array_map('intval', $chunk);
            $placeholders = implode(',', array_fill(0, \count($ids), '?'));

            try {
                $rows = $this->db()->fetchAllAssociative(
                    "SELECT order_id, COALESCE(SUM(cost * qty), 0) AS cost FROM order_items"
                    . " WHERE order_id IN ($placeholders) GROUP BY order_id",
                    $ids
                );
            } catch (\Throwable) {
                continue;
            }

            foreach ($rows as $row) {
                $costs[(int) $row['order_id']] = (float) $row['cost'];
            }
        }

        return $costs;
    }

    /**
     * Cost of the goods a customer brought back — `return_items` carries the code
     * only, so the purchase price comes from the product (the legacy rule).
     *
     * @param  list<int|string> $orderIds
     * @return array<int,float>
     */
    private function costOfReturns(array $orderIds): array
    {
        $costs = [];

        foreach (array_chunk($orderIds, self::CHUNK) as $chunk) {
            $ids = array_map('intval', $chunk);
            $placeholders = implode(',', array_fill(0, \count($ids), '?'));

            try {
                $rows = $this->db()->fetchAllAssociative(
                    "SELECT ri.order_id, COALESCE(SUM(ri.qty * COALESCE(p.purchase_price, 0)), 0) AS cost"
                    . " FROM return_items ri LEFT JOIN products p ON p.code = ri.product_code"
                    . " WHERE ri.order_id IN ($placeholders) GROUP BY ri.order_id",
                    $ids
                );
            } catch (\Throwable) {
                continue;
            }

            foreach ($rows as $row) {
                $costs[(int) $row['order_id']] = (float) $row['cost'];
            }
        }

        return $costs;
    }

    /**
     * Every payment method used on each sale, in one column.
     *
     * @param  list<int|string> $orderIds
     * @return array<int,string>
     */
    private function paymentNames(array $orderIds): array
    {
        $names = [];

        foreach (array_chunk($orderIds, self::CHUNK) as $chunk) {
            $ids = array_map('intval', $chunk);
            $placeholders = implode(',', array_fill(0, \count($ids), '?'));

            try {
                $rows = $this->db()->fetchAllAssociative(
                    "SELECT order_id, GROUP_CONCAT(payment_method_name ORDER BY id SEPARATOR ', ') AS methods"
                    . " FROM order_payments WHERE order_id IN ($placeholders) GROUP BY order_id",
                    $ids
                );
            } catch (\Throwable) {
                continue;
            }

            foreach ($rows as $row) {
                $names[(int) $row['order_id']] = trim((string) $row['methods'], ', ');
            }
        }

        return $names;
    }

    private function expenses(string $from, string $to, int $outletId = 0): float
    {
        $sql = "SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE status = '1' AND date >= ? AND date <= ?";
        $params = [substr($from, 0, 10), substr($to, 0, 10)];

        if ($outletId > 0) {
            $sql .= ' AND outlet_id = ?';
            $params[] = $outletId;
        }

        try {
            return (float) $this->db()->fetchOne($sql, $params);
        } catch (\Throwable) {
            return 0.0;
        }
    }

    /**
     * @return array<string,array{revenue:float,tax:float}> keyed `outlet|YYYY-MM`
     */
    private function revenueByMonth(string $from, string $to, int $outletId): array
    {
        $sql = "SELECT outlet_id, DATE_FORMAT(ordered_datetime, '%Y-%m') AS ym,"
            . ' COALESCE(SUM(grandtotal), 0) AS revenue, COALESCE(SUM(tax), 0) AS tax'
            . " FROM orders WHERE status = '1' AND ordered_datetime >= ? AND ordered_datetime < ?";
        $params = [$from, $to];

        if ($outletId > 0) {
            $sql .= ' AND outlet_id = ?';
            $params[] = $outletId;
        }

        $sql .= ' GROUP BY outlet_id, ym';

        $out = [];

        try {
            foreach ($this->db()->fetchAllAssociative($sql, $params) as $row) {
                $out[(int) $row['outlet_id'] . '|' . $row['ym']] = [
                    'revenue' => (float) $row['revenue'],
                    'tax' => (float) $row['tax'],
                ];
            }
        } catch (\Throwable) {
            return [];
        }

        return $out;
    }

    /** @return array<string,float> keyed `outlet|YYYY-MM` */
    private function itemCostByMonth(string $from, string $to, int $outletId): array
    {
        $sql = "SELECT o.outlet_id, DATE_FORMAT(o.ordered_datetime, '%Y-%m') AS ym,"
            . ' COALESCE(SUM(oi.cost * oi.qty), 0) AS cost'
            . ' FROM orders o INNER JOIN order_items oi ON oi.order_id = o.id'
            . " WHERE o.status = '1' AND o.ordered_datetime >= ? AND o.ordered_datetime < ?";
        $params = [$from, $to];

        if ($outletId > 0) {
            $sql .= ' AND o.outlet_id = ?';
            $params[] = $outletId;
        }

        $sql .= ' GROUP BY o.outlet_id, ym';

        $out = [];

        try {
            foreach ($this->db()->fetchAllAssociative($sql, $params) as $row) {
                $out[(int) $row['outlet_id'] . '|' . $row['ym']] = (float) $row['cost'];
            }
        } catch (\Throwable) {
            return [];
        }

        return $out;
    }

    /** @return array<string,float> keyed `outlet|YYYY-MM` */
    private function expensesByMonth(string $from, string $to, int $outletId): array
    {
        $sql = "SELECT outlet_id, DATE_FORMAT(date, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS spend"
            . " FROM expenses WHERE status = '1' AND date >= ? AND date <= ?";
        $params = [$from, $to];

        if ($outletId > 0) {
            $sql .= ' AND outlet_id = ?';
            $params[] = $outletId;
        }

        $sql .= ' GROUP BY outlet_id, ym';

        $out = [];

        try {
            foreach ($this->db()->fetchAllAssociative($sql, $params) as $row) {
                $out[(int) $row['outlet_id'] . '|' . $row['ym']] = (float) $row['spend'];
            }
        } catch (\Throwable) {
            return [];
        }

        return $out;
    }
}
