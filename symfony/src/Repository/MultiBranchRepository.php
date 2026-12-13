<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F3.4 — the multi-branch sales report.
 *
 * Port of `Reports::multi_branch_sales()` / `multi_branch_sales_json()`. The
 * legacy install keeps each branch in its **own database** (config groups
 * `db_kofarguga`, `db_duara`, `db_jibia`, `db_dutsinma`); in the hosted edition
 * those groups resolve to `{tenant_db}_{suffix}`, so this report opens one
 * explicit connection per branch and reads the same tables from each.
 *
 * Rules kept:
 *   • a line counts once its `order_items.status = '1'` — the same marker the
 *     legacy used for a completed sale;
 *   • the sold quantity is grouped per product;
 *   • opening = the evening before the period, closing = the last day, both via
 *     the shop's reverse walk (one definition, in {@see StockWalk});
 *   • grand total = the lines' subtotals, and the subtotals add up per branch.
 *
 * One deliberate correction: the legacy selected an ungrouped `price` next to
 * `SUM(qty)` and multiplied them, so a product sold at two prices in the period
 * was valued at whichever row the server happened to return. Here the money is
 * `SUM(qty × price)` — the actual revenue — and the price column is that amount
 * divided by the quantity (the weighted average). The totals now reconcile with
 * the sales report, and the figure does not depend on sql_mode or row order.
 *
 * What changed in operation: a dead branch no longer takes the report with it. The
 * legacy added a `_connect_branch()` probe for exactly that reason; here every
 * branch is probed and listed as unavailable, and the rest of the report still
 * answers.
 *
 * Access: the legacy screen had no permission check and neither has the port.
 */
final class MultiBranchRepository
{
    /**
     * Suffix => branch name, in the legacy's order. The labels are the client's
     * branch names (data), not UI strings — they are never translated.
     */
    public const BRANCHES = [
        'kofarguga' => 'Head Branch',
        'duara' => 'Goruba Branch',
        'jibia' => 'Malunfashi Branch',
        'dutsinma' => 'Jibia Branch',
    ];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly StockWalk $stockWalk,
    ) {
    }

    /** @return array<string,string> suffix => label, for the branch picker */
    public function branches(): array
    {
        return self::BRANCHES;
    }

    /**
     * @return array{
     *   branches: list<array<string,mixed>>,
     *   rows: list<array<string,mixed>>,
     *   summary: array<string,mixed>,
     *   unavailable: list<string>
     * }
     */
    public function report(string $from, string $to, ?string $branch = null): array
    {
        $selected = ($branch !== null && isset(self::BRANCHES[$branch]))
            ? [$branch => self::BRANCHES[$branch]]
            : self::BRANCHES;

        $branchRows = [];
        $rows = [];
        $unavailable = [];

        $openingAt = date('Y-m-d', strtotime($from . ' -1 day'));

        foreach ($selected as $suffix => $label) {
            $db = $this->connection($suffix);

            if ($db === null) {
                $unavailable[] = $label;
                $branchRows[] = [
                    'key' => $suffix,
                    'name' => $label,
                    'available' => false,
                    'opening_qty' => 0.0,
                    'closing_qty' => 0.0,
                    'qty_sold' => 0.0,
                    'sales' => 0.0,
                    'lines' => 0,
                ];

                continue;
            }

            try {
                $sales = $this->soldLines($db, $from, $to);
                $opening = $this->stockWalk->at($db, $openingAt);
                $closing = $this->stockWalk->at($db, $to);
            } catch (\Throwable) {
                // A branch that answers the probe but refuses the report is as
                // unavailable as one that never connected — say so, keep going.
                $unavailable[] = $label;
                $branchRows[] = [
                    'key' => $suffix,
                    'name' => $label,
                    'available' => false,
                    'opening_qty' => 0.0,
                    'closing_qty' => 0.0,
                    'qty_sold' => 0.0,
                    'sales' => 0.0,
                    'lines' => 0,
                ];

                continue;
            }

            $branchQty = 0.0;
            $branchSales = 0.0;
            $branchLines = 0;

            foreach ($sales as $line) {
                $code = (string) $line['product_code'];
                $qty = (float) $line['qty'];
                $amount = (float) $line['amount'];

                $rows[] = [
                    'branch_key' => $suffix,
                    'branch_name' => $label,
                    'product_code' => $code,
                    'product_name' => (string) $line['product_name'],
                    'opening_qty' => (float) ($opening[$code] ?? 0.0),
                    'closing_qty' => (float) ($closing[$code] ?? 0.0),
                    'qty_sold' => $qty,
                    'price' => $qty > 0 ? $amount / $qty : 0.0,
                    'subtotal' => $amount,
                ];

                $branchQty += $qty;
                $branchSales += $amount;
                $branchLines++;
            }

            // A reachable branch with no sales is a real answer: zero, not absent.
            $branchRows[] = [
                'key' => $suffix,
                'name' => $label,
                'available' => true,
                'opening_qty' => array_sum($opening),
                'closing_qty' => array_sum($closing),
                'qty_sold' => $branchQty,
                'sales' => $branchSales,
                'lines' => $branchLines,
            ];
        }

        $qtySold = 0.0;
        $grandTotal = 0.0;

        foreach ($rows as $row) {
            $qtySold += (float) $row['qty_sold'];
            $grandTotal += (float) $row['subtotal'];
        }

        return [
            'branches' => $branchRows,
            'rows' => $rows,
            'summary' => [
                'qty_sold' => $qtySold,
                'sales' => $grandTotal,
                'lines' => \count($rows),
                'reporting' => \count(array_filter($branchRows, static fn (array $b): bool => $b['available'])),
            ],
            'unavailable' => array_values(array_unique($unavailable)),
        ];
    }

    /**
     * One connection per branch database, memoised by the registry. DBAL connects
     * lazily, so the probe is what proves the branch is reachable.
     */
    private function connection(string $suffix): ?Connection
    {
        try {
            $db = $this->tenant->registry()->connectionFor($this->tenant->dbName() . '_' . $suffix);
            $db->fetchOne('SELECT 1');

            return $db;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Sold lines in the window: one row per product, quantity summed and money
     * summed as `qty × price`.
     *
     * The legacy grouped by `product_code` alone while selecting `product_name`
     * and `price`; with `ONLY_FULL_GROUP_BY` off it got an arbitrary row for each.
     * Summing the amount removes that dependence and makes a mid-period price
     * change count correctly (see the class note).
     *
     * @return list<array<string,mixed>>
     */
    private function soldLines(Connection $db, string $from, string $to): array
    {
        return $db->fetchAllAssociative(
            "SELECT oi.product_code,
                    MAX(oi.product_name) AS product_name,
                    SUM(oi.qty) AS qty,
                    SUM(oi.qty * oi.price) AS amount
               FROM order_items oi
              WHERE oi.created_datetime >= ? AND oi.created_datetime <= ?
                AND oi.status = '1'
           GROUP BY oi.product_code
           ORDER BY product_name ASC",
            [$from . ' 00:00:00', $to . ' 23:59:59']
        );
    }
}
