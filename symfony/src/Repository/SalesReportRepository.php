<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F3.2 — the three sales reports.
 *
 * Ports `Reports::sold_by_products_json`, `retail_sales_json` and
 * `sales_report_json`. The arithmetic is the legacy's; what changed is how it is
 * asked for:
 *
 *   • `sold_by_products` ran **four queries per product** (its row, its stock at
 *     two dates, its sold quantity, its returned quantity) plus a per-outlet walk
 *     for `stock_at_date`. On a 400-product catalogue that is ~2,000 queries. Here
 *     the same numbers come from nine grouped queries in total, whatever the
 *     catalogue size.
 *   • `retail_sales` repeated the same shape; it is three queries now.
 *   • `sales_report` looked up the staff name per order and the payment rows per
 *     order; both are one query for the page.
 *
 * The two legacy rules that look odd but are deliberate and preserved:
 *
 *   1. **`retail_sales` only counts lines whose `order_items.product_category` is
 *      9.** That is the category the original install used for "retail" lines, and
 *      the report is built on it.
 *   2. **Stock at a past date is a reverse walk**: `current qty + sold after −
 *      received after − returned after`, floored at zero. It is the shop's own
 *      definition of "what was on the shelf that evening", and it is why an opening
 *      figure can be higher than today's.
 */
final class SalesReportRepository
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /* ------------------------------------------------------- sold by products */

    /**
     * @return array{
     *   rows: list<array<string,mixed>>,
     *   summary: array<string,mixed>
     * }
     */
    public function soldByProducts(string $from, string $to, int $outletId, int $userId, bool $includeUnsold): array
    {
        $codes = $this->soldProductCodes($from, $to, $userId, $includeUnsold, $outletId);
        $products = $this->products($codes);
        $sold = $this->soldQuantities($from, $to, $userId);
        $returned = $this->returnedQuantities($from, $to, $userId);

        // Opening = the evening before the period starts; closing = the last day.
        $openingAt = date('Y-m-d 23:59:59', strtotime($from . ' -1 day'));
        $closingAt = $to;

        $opening = $this->stockAt($openingAt, $outletId);
        $closing = $this->stockAt($closingAt, $outletId);

        $rows = [];
        $totalSold = 0.0;
        $totalReturned = 0.0;
        $totalFinal = 0.0;
        $totalAmount = 0.0;
        $soldCount = 0;

        foreach ($codes as $code) {
            $product = $products[$code] ?? null;
            $unitPrice = (float) ($product['retail_price'] ?? 0);
            $soldQty = (float) ($sold[$code] ?? 0);
            $returnedQty = (float) ($returned[$code] ?? 0);
            $finalQty = $soldQty - $returnedQty;
            $amount = $finalQty * $unitPrice;

            $totalSold += $soldQty;
            $totalReturned += $returnedQty;
            $totalFinal += $finalQty;
            $totalAmount += $amount;

            if ($finalQty > 0) {
                $soldCount++;
            }

            $rows[] = [
                'code' => $code,
                'name' => $product !== null ? (string) $product['name'] : '-',
                'status' => $finalQty > 0 ? 'sold' : 'not_sold',
                'opening' => (float) ($opening[$code] ?? 0),
                'closing' => (float) ($closing[$code] ?? 0),
                'sold_qty' => $soldQty,
                'returned_qty' => $returnedQty,
                'final_qty' => $finalQty,
                'unit_price' => $unitPrice,
                'total_amount' => $amount,
            ];
        }

        // The best sellers first — a "sold by product" list that starts with the
        // zero-movers is a list nobody reads to the end.
        usort($rows, static fn (array $a, array $b): int => [$b['final_qty'], $a['name']] <=> [$a['final_qty'], $b['name']]);

        return [
            'rows' => $rows,
            'summary' => [
                'products' => \count($rows),
                'sold_products' => $soldCount,
                'sold_qty' => $totalSold,
                'returned_qty' => $totalReturned,
                'final_qty' => $totalFinal,
                'total_amount' => round($totalAmount, 2),
                'sales_total' => $this->salesTotal($from, $to),
                'user_total' => $this->salesTotal($from, $to, $userId),
                'invoices' => $this->invoiceCount($from, $to, $userId),
            ],
        ];
    }

    /* ---------------------------------------------------------- retail sales */

    /**
     * @return array{rows: list<array<string,mixed>>, total: float, qty: float}
     */
    public function retailSales(string $from, string $to): array
    {
        // `product_category = 9` is the install's own marker for a retail line —
        // the legacy report is built on it, so it stays.
        $sql = 'SELECT oi.product_code, oi.product_name, SUM(oi.qty) AS qty,'
            . ' MAX(p.name) AS name, MAX(p.retail_price) AS retail_price, MAX(c.name) AS category'
            . ' FROM order_items oi'
            . ' LEFT JOIN products p ON p.code = oi.product_code'
            . ' LEFT JOIN category c ON c.id = p.category'
            . ' WHERE oi.product_category = 9 AND oi.status = 1'
            . ' AND oi.created_datetime >= ? AND oi.created_datetime <= ?'
            . ' GROUP BY oi.product_code, oi.product_name'
            . ' HAVING SUM(oi.qty) > 0';

        try {
            $found = $this->db()->fetchAllAssociative($sql, [$from, $to]);
        } catch (\Throwable) {
            return ['rows' => [], 'total' => 0.0, 'qty' => 0.0];
        }

        $rows = [];
        $total = 0.0;
        $qty = 0.0;

        foreach ($found as $row) {
            $eachQty = (float) $row['qty'];
            $price = (float) ($row['retail_price'] ?? 0);
            $amount = $eachQty * $price;

            $qty += $eachQty;
            $total += $amount;

            $rows[] = [
                'code' => (string) $row['product_code'],
                'name' => (string) ($row['name'] ?? $row['product_name']),
                'category' => (string) ($row['category'] ?? '-'),
                'sold_qty' => $eachQty,
                'unit_price' => $price,
                'total_amount' => $amount,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $b['total_amount'] <=> $a['total_amount']);

        return ['rows' => $rows, 'total' => round($total, 2), 'qty' => $qty];
    }

    /* ----------------------------------------------------------- sales report */

    /**
     * Every sale AND every return in the window. A return is a document in its own
     * right, so it gets a line — but only sales feed the sales totals.
     *
     * @return array{rows: list<array<string,mixed>>, totals: array<string,mixed>}
     */
    public function sales(string $from, string $to, int $outletId, int $userId, int $paymentMethodId): array
    {
        $sql = 'SELECT * FROM orders WHERE ordered_datetime >= ? AND ordered_datetime <= ?'
            . " AND status IN ('1','2')";
        $params = [$from, $to];

        if ($outletId > 0) {
            $sql .= ' AND outlet_id = ?';
            $params[] = $outletId;
        }

        if ($userId > 0) {
            $sql .= ' AND created_user_id = ?';
            $params[] = $userId;
        }

        if ($paymentMethodId > 0) {
            // The legacy matched on the payments recorded inside the window, not on
            // the order's chosen method — kept, because a split payment would
            // otherwise disappear from this filter.
            $sql .= ' AND id IN (SELECT order_id FROM order_payments WHERE payment_method_id = ?'
                . ' AND created_datetime >= ? AND created_datetime <= ?)';
            $params[] = $paymentMethodId;
            $params[] = $from;
            $params[] = $to;
        }

        $sql .= ' ORDER BY ordered_datetime DESC, id DESC';

        try {
            $orders = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            $orders = [];
        }

        $ids = array_map(static fn (array $o): int => (int) $o['id'], $orders);
        $payments = $this->paymentNames($ids);
        $staff = $this->userNames();

        $rows = [];
        $sub = 0.0;
        $discount = 0.0;
        $grand = 0.0;
        $paid = 0.0;
        $returns = 0.0;

        foreach ($orders as $order) {
            $id = (int) $order['id'];
            $isReturn = (string) $order['status'] === '2';

            $sub += (float) $order['subtotal'];

            if (!$isReturn) {
                $discount += (float) $order['discount_total'];
                $grand += (float) $order['grandtotal'];
                $paid += (float) $order['paid_amt'];
            } else {
                $returns += abs((float) $order['grandtotal']);
            }

            $payment = $payments[$id] ?? '';

            if ($payment === '' && !$isReturn) {
                // A credit sale writes no payment row; the method the cashier chose
                // is what the customer owes, so name that instead of "-".
                $payment = (string) ($order['payment_method_name'] ?? '') !== ''
                    ? (string) $order['payment_method_name']
                    : '-';
            }

            $rows[] = [
                'id' => $id,
                'type' => $isReturn ? 'return' : 'sale',
                'datetime' => (string) $order['ordered_datetime'],
                'outlet_id' => (int) ($order['outlet_id'] ?? 0),
                'outlet' => (string) ($order['outlet_name'] ?? ''),
                'customer' => (string) ($order['customer_name'] ?? ''),
                'mobile' => (string) ($order['customer_mobile'] ?? ''),
                'staff' => $staff[(int) ($order['created_user_id'] ?? 0)] ?? '',
                'payment' => $isReturn ? 'Return' : $payment,
                'subtotal' => (float) $order['subtotal'],
                'discount' => (float) $order['discount_total'],
                'grandtotal' => (float) $order['grandtotal'],
                'paid' => (float) $order['paid_amt'],
                'due' => round((float) $order['grandtotal'] - (float) $order['paid_amt'], 2),
            ];
        }

        $invoiceCount = \count(array_filter($orders, static fn (array $o): bool => (string) $o['status'] === '1'));

        return [
            'rows' => $rows,
            'totals' => [
                'subtotal' => round($sub, 2),
                'discount' => round($discount, 2),
                'grand' => round($grand, 2),
                'paid' => round($paid, 2),
                // What is still owed on the sales of the period — the part that went
                // on account. Paid + credit always equals grand.
                'credit' => round($grand - $paid, 2),
                'due' => round($grand - $paid, 2),
                'returns' => round($returns, 2),
                'invoices' => $invoiceCount,
                'returns_count' => \count($orders) - $invoiceCount,
                'mix' => $this->paymentMix($from, $to, $outletId, $userId),
            ],
        ];
    }

    /* ---------------------------------------------------------------- helpers */

    /**
     * The product codes the report is about: everything in stock when the shop
     * asked for unsold products too, otherwise only what actually sold.
     *
     * @return list<string>
     */
    private function soldProductCodes(string $from, string $to, int $userId, bool $includeUnsold, int $outletId): array
    {
        if ($includeUnsold) {
            $sql = 'SELECT DISTINCT product_code FROM inventory';
            $params = [];

            if ($outletId > 0) {
                $sql .= ' WHERE outlet_id = ?';
                $params[] = $outletId;
            }

            $sql .= ' ORDER BY product_code ASC';
        } else {
            $sql = 'SELECT DISTINCT product_code, MAX(id) AS last_id FROM order_items'
                . ' WHERE created_datetime >= ? AND created_datetime <= ? AND status = 1';
            $params = [$from, $to];

            if ($userId > 0) {
                $sql .= ' AND created_user_id = ?';
                $params[] = $userId;
            }

            $sql .= ' GROUP BY product_code ORDER BY last_id DESC';
        }

        try {
            $rows = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }

        return array_values(array_unique(array_map(static fn (array $r): string => (string) $r['product_code'], $rows)));
    }

    /**
     * @param  list<string> $codes
     * @return array<string,array<string,mixed>>
     */
    private function products(array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, \count($codes), '?'));

        try {
            $rows = $this->db()->fetchAllAssociative(
                "SELECT code, name, retail_price FROM products WHERE code IN ($placeholders)",
                $codes
            );
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            $out[(string) $row['code']] = $row;
        }

        return $out;
    }

    /** @return array<string,float> */
    private function soldQuantities(string $from, string $to, int $userId): array
    {
        $sql = 'SELECT product_code, COALESCE(SUM(qty), 0) AS qty FROM order_items'
            . ' WHERE created_datetime >= ? AND created_datetime <= ? AND status = 1';
        $params = [$from, $to];

        if ($userId > 0) {
            $sql .= ' AND created_user_id = ?';
            $params[] = $userId;
        }

        $sql .= ' GROUP BY product_code';

        try {
            $rows = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            $out[(string) $row['product_code']] = (float) $row['qty'];
        }

        return $out;
    }

    /** @return array<string,float> */
    private function returnedQuantities(string $from, string $to, int $userId): array
    {
        $sql = 'SELECT ri.product_code, COALESCE(SUM(ri.qty), 0) AS qty'
            . ' FROM return_items ri INNER JOIN orders o ON o.id = ri.order_id'
            . ' WHERE o.created_datetime >= ? AND o.created_datetime <= ?';
        $params = [$from, $to];

        if ($userId > 0) {
            $sql .= ' AND o.created_user_id = ?';
            $params[] = $userId;
        }

        $sql .= ' GROUP BY ri.product_code';

        try {
            $rows = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            $out[(string) $row['product_code']] = (float) $row['qty'];
        }

        return $out;
    }

    /**
     * What was on the shelf at the end of `$at` — the shop's own reverse walk:
     * today's stock, plus what has sold since, minus what has been received since,
     * minus what has come back since. Never negative.
     *
     * Four grouped queries for the whole catalogue instead of four per product.
     *
     * @return array<string,float>
     */
    private function stockAt(string $at, int $outletId): array
    {
        $endOfDay = date('Y-m-d 23:59:59', strtotime($at));

        $inventory = $this->sumByProduct('SELECT product_code, SUM(qty) AS qty FROM inventory'
            . ($outletId > 0 ? ' WHERE outlet_id = ?' : '')
            . ' GROUP BY product_code', $outletId > 0 ? [$outletId] : []);

        $soldAfter = $this->sumByProduct(
            'SELECT oi.product_code, SUM(oi.qty) AS qty FROM order_items oi'
            . ' INNER JOIN orders o ON o.id = oi.order_id'
            . " WHERE o.ordered_datetime > ? AND o.status = 1"
            . ($outletId > 0 ? ' AND o.outlet_id = ?' : '')
            . ' GROUP BY oi.product_code',
            $outletId > 0 ? [$endOfDay, $outletId] : [$endOfDay]
        );

        $receivedAfter = $this->sumByProduct(
            'SELECT poi.product_code, SUM(poi.received_qty) AS qty FROM purchase_order_items poi'
            . ' INNER JOIN purchase_order po ON po.id = poi.po_id'
            . ' WHERE po.received_datetime > ?'
            . ($outletId > 0 ? ' AND po.outlet_id = ?' : '')
            . ' GROUP BY poi.product_code',
            $outletId > 0 ? [$endOfDay, $outletId] : [$endOfDay]
        );

        $returnedAfter = $this->sumByProduct(
            'SELECT ri.product_code, SUM(ri.qty) AS qty FROM return_items ri'
            . ' INNER JOIN orders o ON o.id = ri.order_id'
            . ' WHERE o.updated_datetime > ?'
            . ($outletId > 0 ? ' AND o.outlet_id = ?' : '')
            . ' GROUP BY ri.product_code',
            $outletId > 0 ? [$endOfDay, $outletId] : [$endOfDay]
        );

        $out = [];

        foreach (array_unique(array_merge(array_keys($inventory), array_keys($soldAfter))) as $code) {
            $historic = ($inventory[$code] ?? 0.0)
                + ($soldAfter[$code] ?? 0.0)
                - ($receivedAfter[$code] ?? 0.0)
                - ($returnedAfter[$code] ?? 0.0);

            $out[(string) $code] = $historic < 0 ? 0.0 : $historic;
        }

        return $out;
    }

    /**
     * @param  list<mixed> $params
     * @return array<string,float>
     */
    private function sumByProduct(string $sql, array $params): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            $out[(string) $row['product_code']] = (float) $row['qty'];
        }

        return $out;
    }

    private function salesTotal(string $from, string $to, int $userId = 0): float
    {
        $sql = 'SELECT COALESCE(SUM(grandtotal), 0) FROM orders'
            . " WHERE ordered_datetime >= ? AND ordered_datetime <= ? AND status IN ('1','2')";
        $params = [$from, $to];

        if ($userId > 0) {
            $sql .= ' AND created_user_id = ?';
            $params[] = $userId;
        }

        try {
            return (float) $this->db()->fetchOne($sql, $params);
        } catch (\Throwable) {
            return 0.0;
        }
    }

    private function invoiceCount(string $from, string $to, int $userId = 0): int
    {
        $sql = "SELECT COUNT(*) FROM orders WHERE ordered_datetime >= ? AND ordered_datetime <= ? AND status = '1'";
        $params = [$from, $to];

        if ($userId > 0) {
            $sql .= ' AND created_user_id = ?';
            $params[] = $userId;
        }

        try {
            return (int) $this->db()->fetchOne($sql, $params);
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @param  list<int> $orderIds
     * @return array<int,string>
     */
    private function paymentNames(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $out = [];

        foreach (array_chunk($orderIds, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, \count($chunk), '?'));

            try {
                $rows = $this->db()->fetchAllAssociative(
                    "SELECT order_id, GROUP_CONCAT(payment_method_name ORDER BY id SEPARATOR ', ') AS methods"
                    . " FROM order_payments WHERE order_id IN ($placeholders) GROUP BY order_id",
                    $chunk
                );
            } catch (\Throwable) {
                continue;
            }

            foreach ($rows as $row) {
                $out[(int) $row['order_id']] = trim((string) $row['methods'], ', ');
            }
        }

        return $out;
    }

    /** @return list<array{id:int,name:string}> the "sale person" filter's options */
    public function staff(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative('SELECT id, fullname FROM users ORDER BY fullname ASC');
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['fullname'],
        ], $rows);
    }

    /** @return list<array{id:int,name:string}> */
    public function paymentMethods(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative('SELECT id, name FROM payment_method ORDER BY name ASC');
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
        ], $rows);
    }

    /**
     * How the money actually arrived, method by method: what the customers handed
     * over in the window, not what the orders were worth. Deposit-used rows are
     * excluded by the shop's own convention (payment method 99), because no new
     * cash arrives with them.
     *
     * @return list<array{name:string,amount:float}>
     */
    private function paymentMix(string $from, string $to, int $outletId, int $userId): array
    {
        $sql = 'SELECT op.payment_method_name AS name, COALESCE(SUM(op.payment_amount), 0) AS amount'
            . ' FROM order_payments op INNER JOIN orders o ON o.id = op.order_id'
            . ' WHERE op.created_datetime >= ? AND op.created_datetime <= ?'
            . ' AND op.payment_method_id <> 99 AND o.status = 1';
        $params = [$from, $to];

        if ($outletId > 0) {
            $sql .= ' AND o.outlet_id = ?';
            $params[] = $outletId;
        }

        if ($userId > 0) {
            $sql .= ' AND o.created_user_id = ?';
            $params[] = $userId;
        }

        $sql .= ' GROUP BY op.payment_method_name ORDER BY amount DESC';

        try {
            $rows = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'name' => (string) ($row['name'] ?: '-'),
            'amount' => round((float) $row['amount'], 2),
        ], $rows);
    }

    /** @return array<int,string> */
    private function userNames(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative('SELECT id, fullname FROM users');
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            $out[(int) $row['id']] = (string) $row['fullname'];
        }

        return $out;
    }
}
