<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F3.3 — what moved: out through the till, in through a purchase, and what is
 * left on the shelf.
 *
 * Port of `Reports::product_movement_json()` with three deliberate corrections
 * (all of them bugs the legacy report could not survive):
 *
 *   1. **`product_code > 0` is gone.** `product_code` is a VARCHAR, so
 *      `'DEMO001' > 0` is false in MySQL and the whole report came back empty for
 *      every shop whose codes are not plain numbers. A code filter compares the
 *      code to the value the operator picked, nothing else.
 *   2. **Walk-in sales are included.** The legacy added `AND o.customer_id > 0`
 *      whenever no customer was chosen, so counter sales — the majority — never
 *      appeared in a movement report.
 *   3. **Nothing is concatenated into SQL.** The legacy pasted the raw query
 *      string, the product code and the customer id straight into the statement.
 *
 * Totals are computed here, from the same row arrays the tables show, so a card
 * can never disagree with the list under it.
 */
final class ProductMovementRepository
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /**
     * @return array{
     *   sale: list<array<string,mixed>>,
     *   stock: list<array<string,mixed>>,
     *   by_product: list<array<string,mixed>>,
     *   summary: array<string,mixed>
     * }
     */
    public function report(string $from, string $to, ?string $code = null, int $customerId = 0): array
    {
        $sale = $this->saleLines($from, $to, $code, $customerId);
        $stock = $this->stockLines($from, $to, $code);

        return [
            'sale' => $sale,
            'stock' => $stock,
            'by_product' => $this->byProduct($sale, $stock),
            'summary' => $this->summary($sale, $stock, $code),
        ];
    }

    /**
     * Every sold line in the window: date, who bought it, what it was, and both
     * ends of the price (that is what makes a margin possible at all).
     *
     * @return list<array<string,mixed>>
     */
    public function saleLines(string $from, string $to, ?string $code = null, int $customerId = 0): array
    {
        $sql = 'SELECT oi.id, oi.order_id, oi.created_datetime, oi.product_code, oi.product_name,'
            . ' oi.qty, oi.cost, oi.price, o.customer_name, o.customer_mobile'
            . ' FROM order_items oi'
            . ' LEFT JOIN orders o ON o.id = oi.order_id'
            . ' WHERE oi.created_datetime >= ? AND oi.created_datetime <= ?';
        $params = [$from, $to];

        if ($code !== null && $code !== '') {
            $sql .= ' AND oi.product_code = ?';
            $params[] = $code;
        }

        if ($customerId > 0) {
            $sql .= ' AND o.customer_id = ?';
            $params[] = $customerId;
        }

        $sql .= ' ORDER BY oi.created_datetime ASC, oi.id ASC';

        try {
            $rows = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }

        return array_map(static function (array $row): array {
            $qty = (float) $row['qty'];
            $cost = (float) $row['cost'];
            $price = (float) $row['price'];

            return [
                'id' => (int) $row['id'],
                'order_id' => (int) $row['order_id'],
                'datetime' => (string) $row['created_datetime'],
                'customer' => (string) ($row['customer_name'] ?? ''),
                'mobile' => (string) ($row['customer_mobile'] ?? ''),
                'product' => (string) $row['product_name'],
                'code' => (string) $row['product_code'],
                'qty' => $qty,
                'cost_price' => $cost,
                'sale_price' => $price,
                'cost_amount' => $qty * $cost,
                'sale_amount' => $qty * $price,
                'margin' => $qty * ($price - $cost),
            ];
        }, $rows);
    }

    /**
     * Stock received in the window (`purchase_items_report` — the table the
     * purchase-order receiver writes, which is what the legacy read).
     *
     * That table is a KEYLESS log — six columns, no primary key — so the rows are
     * ordered by timestamp only and carry a synthetic `id` for the table's keys.
     * Selecting `id` there is an SQL error, which is why the first cut of this
     * report silently showed "stock in: 0".
     *
     * @return list<array<string,mixed>>
     */
    public function stockLines(string $from, string $to, ?string $code = null): array
    {
        $sql = 'SELECT created_datetime, product_code, name, received_qty, cost, price'
            . ' FROM purchase_items_report'
            . ' WHERE created_datetime >= ? AND created_datetime <= ?';
        $params = [$from, $to];

        if ($code !== null && $code !== '') {
            $sql .= ' AND product_code = ?';
            $params[] = $code;
        }

        $sql .= ' ORDER BY created_datetime ASC';

        try {
            $rows = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];   // an install without the purchase ledger keeps the sales side
        }

        $lines = [];

        foreach ($rows as $index => $row) {
            $qty = (float) $row['received_qty'];
            $cost = (float) $row['cost'];

            $lines[] = [
                'id' => $index + 1,
                'datetime' => (string) $row['created_datetime'],
                'product' => (string) $row['name'],
                'code' => (string) $row['product_code'],
                'qty' => $qty,
                'cost_price' => $cost,
                'sale_price' => (float) $row['price'],
                'cost_amount' => $qty * $cost,
            ];
        }

        return $lines;
    }

    /**
     * One row per product — the answer to "what moved", as opposed to "what was
     * sold at 13:37". Built from the very arrays the two tables render, so the
     * three views cannot drift.
     *
     * @param  list<array<string,mixed>> $sale
     * @param  list<array<string,mixed>> $stock
     * @return list<array<string,mixed>>
     */
    private function byProduct(array $sale, array $stock): array
    {
        $products = [];

        $touch = static function (string $code, string $name) use (&$products): void {
            $key = $code;

            if (!isset($products[$key])) {
                $products[$key] = [
                    'code' => $code,
                    'product' => $name,
                    'in_qty' => 0.0,
                    'out_qty' => 0.0,
                    'cost_amount' => 0.0,
                    'sale_amount' => 0.0,
                    'margin' => 0.0,
                ];
            }

            if ($products[$key]['product'] === '' && $name !== '') {
                $products[$key]['product'] = $name;
            }
        };

        foreach ($stock as $row) {
            $touch((string) $row['code'], (string) $row['product']);
            $products[(string) $row['code']]['in_qty'] += (float) $row['qty'];
        }

        foreach ($sale as $row) {
            $touch((string) $row['code'], (string) $row['product']);
            $products[(string) $row['code']]['out_qty'] += (float) $row['qty'];
            $products[(string) $row['code']]['cost_amount'] += (float) $row['cost_amount'];
            $products[(string) $row['code']]['sale_amount'] += (float) $row['sale_amount'];
            $products[(string) $row['code']]['margin'] += (float) $row['margin'];
        }

        foreach ($products as $index => $row) {
            $products[$index]['net_qty'] = $row['in_qty'] - $row['out_qty'];
            $products[$index]['margin_percent'] = $row['sale_amount'] > 0
                ? round($row['margin'] / $row['sale_amount'] * 100, 1)
                : 0.0;
        }

        $rows = array_values($products);

        // Biggest movers first: the report exists to show what matters.
        usort($rows, static fn (array $a, array $b): int => [$b['sale_amount'], $b['product']] <=> [$a['sale_amount'], $a['product']]);

        return $rows;
    }

    /**
     * @param  list<array<string,mixed>> $sale
     * @param  list<array<string,mixed>> $stock
     * @return array<string,mixed>
     */
    private function summary(array $sale, array $stock, ?string $code): array
    {
        $saleOut = 0.0;
        $saleAmount = 0.0;
        $costAmount = 0.0;

        foreach ($sale as $row) {
            $saleOut += (float) $row['qty'];
            $saleAmount += (float) $row['sale_amount'];
            $costAmount += (float) $row['cost_amount'];
        }

        $stockIn = 0.0;

        foreach ($stock as $row) {
            $stockIn += (float) $row['qty'];
        }

        return [
            'sale_out' => $saleOut,
            'stock_in' => $stockIn,
            'sale_amount' => $saleAmount,
            'cost_amount' => $costAmount,
            'margin' => $saleAmount - $costAmount,
            'margin_percent' => $saleAmount > 0 ? round(($saleAmount - $costAmount) / $saleAmount * 100, 1) : 0.0,
            'current_qty' => $this->stockOnHand($code),
            'sale_lines' => \count($sale),
            'stock_lines' => \count($stock),
        ];
    }

    /**
     * What is on the shelf now — the legacy summed `inventory.qty > 0`, which is
     * the stock the till can actually sell. Same rule, one product at a time.
     */
    public function stockOnHand(?string $code = null): float
    {
        $sql = 'SELECT COALESCE(SUM(qty), 0) FROM inventory WHERE qty > 0';
        $params = [];

        if ($code !== null && $code !== '') {
            $sql .= ' AND product_code = ?';
            $params[] = $code;
        }

        try {
            return (float) $this->db()->fetchOne($sql, $params);
        } catch (\Throwable) {
            return 0.0;
        }
    }

    /**
     * The product filter's options: code + name, ordered the way the shop reads
     * them. The legacy passed the entire product list to the view on every load;
     * this only carries what the picker needs.
     *
     * @return list<array{code:string,name:string}>
     */
    public function products(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative('SELECT code, name FROM products ORDER BY name ASC');
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'code' => (string) $row['code'],
            'name' => (string) $row['name'],
        ], $rows);
    }

    /** @return list<array{id:int,name:string,mobile:string}> */
    public function customers(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative('SELECT id, fullname, mobile FROM customers ORDER BY fullname ASC');
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['fullname'],
            'mobile' => (string) ($row['mobile'] ?? ''),
        ], $rows);
    }
}
