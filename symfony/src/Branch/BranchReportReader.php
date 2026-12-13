<?php

declare(strict_types=1);

namespace App\Branch;

use App\Repository\StockWalk;
use Doctrine\DBAL\Connection;

/**
 * The branch's own answer to "what sold, and what was on the shelf".
 *
 * One implementation serves both ends of the API:
 *  • the branch-side controller (`GET /api/branch/v1/report`), reading its own
 *    tenant connection;
 *  • `DbBranchSource`, the development fallback that reads a branch database.
 *
 * Moving it here is what keeps the two paths from drifting: the screen and the
 * API cannot disagree about opening/closing stock or about the amount.
 */
final class BranchReportReader
{
    public function __construct(private readonly StockWalk $stockWalk)
    {
    }

    /**
     * @return array{
     *   lines: list<array<string,mixed>>,
     *   totals: array{qty_sold:float,sales:float,opening_qty:float,closing_qty:float}
     * }
     */
    public function report(Connection $db, string $from, string $to): array
    {
        $openingAt = date('Y-m-d', strtotime($from . ' -1 day'));

        $sales = $this->soldLines($db, $from, $to);
        $opening = $this->stockWalk->at($db, $openingAt);
        $closing = $this->stockWalk->at($db, $to);

        $lines = [];
        $qtySold = 0.0;
        $salesAmount = 0.0;

        foreach ($sales as $row) {
            $code = (string) $row['product_code'];
            $qty = (float) $row['qty'];
            $amount = (float) $row['amount'];

            $lines[] = [
                'product_code' => $code,
                'product_name' => (string) $row['product_name'],
                'opening_qty' => (float) ($opening[$code] ?? 0.0),
                'closing_qty' => (float) ($closing[$code] ?? 0.0),
                'qty_sold' => $qty,
                'price' => $qty > 0 ? $amount / $qty : 0.0,
                'amount' => $amount,
            ];

            $qtySold += $qty;
            $salesAmount += $amount;
        }

        return [
            'lines' => $lines,
            'totals' => [
                'qty_sold' => $qtySold,
                'sales' => $salesAmount,
                'opening_qty' => array_sum($opening),
                'closing_qty' => array_sum($closing),
            ],
        ];
    }

    /**
     * The sold lines in the window: one row per product, quantity summed and
     * money summed as `qty × price`.
     *
     * The legacy grouped by `product_code` while selecting `product_name` and
     * `price` ungrouped, so a product sold at two prices was valued at whichever
     * row the server returned. Summing the amount removes that dependence (the
     * deliberate correction recorded in docs/online/BRANCH_NETWORK.md §8).
     *
     * @return list<array<string,mixed>>
     */
    private function soldLines(Connection $db, string $from, string $to): array
    {
        try {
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
        } catch (\Throwable) {
            return [];
        }
    }
}
