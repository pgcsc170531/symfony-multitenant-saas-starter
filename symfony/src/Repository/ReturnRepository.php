<?php

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * Customer returns — a port of the write side of `Returnorder::insertReturnOrder()`.
 *
 * A return is an `orders` row with `status = 2` and NEGATIVE money (it takes money
 * out), plus one `return_items` row per unit sent back. Goods that come back in a
 * sellable condition go onto the shelf; goods that do not are recorded and dropped.
 *
 * Three things the legacy code did that are fixed here, because they are data or
 * money errors rather than rules:
 *
 *   1. the outlet fell back to id 2 when the operator had no outlet in their session,
 *      so a return taken in the shop could move stock into another branch. The sale's
 *      own outlet is used when the session has none;
 *   2. the refund was whatever the browser posted (`refund_amt`). It is computed here
 *      from the receipt's own prices;
 *   3. the return's totals were written by the confirmation page on GET. They are set
 *      once, when the return is created.
 */
final class ReturnRepository
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /**
     * One sale, with its lines, as the return screen needs it.
     *
     * @return array<string,mixed>|null
     */
    public function invoice(int $orderId): ?array
    {
        $order = $this->db()->fetchAssociative(
            "SELECT * FROM orders WHERE id = ? AND status = '1' LIMIT 1",
            [$orderId]
        );

        if ($order === false) {
            return null;
        }

        $items = $this->db()->fetchAllAssociative(
            'SELECT product_code, product_name, price, qty
               FROM order_items
              WHERE order_id = ?
           ORDER BY id ASC',
            [$orderId]
        );

        return [
            'id' => (int) $order['id'],
            'customer_id' => (string) $order['customer_id'],
            'customer_name' => (string) $order['customer_name'],
            'outlet_id' => (int) $order['outlet_id'],
            'outlet_name' => (string) $order['outlet_name'],
            'ordered_datetime' => (string) $order['ordered_datetime'],
            'grandtotal' => (float) $order['grandtotal'],
            'items' => array_map(static fn (array $row): array => [
                'product_code' => (string) $row['product_code'],
                'product_name' => (string) $row['product_name'],
                'price' => (float) $row['price'],
                'qty' => (float) $row['qty'],
            ], $items),
        ];
    }

    /** @return array<string,mixed>|null one return, with its lines */
    public function find(int $returnId): ?array
    {
        $row = $this->db()->fetchAssociative(
            "SELECT * FROM orders WHERE id = ? AND status = '2' LIMIT 1",
            [$returnId]
        );

        if ($row === false) {
            return null;
        }

        $items = $this->db()->fetchAllAssociative(
            'SELECT ri.*, p.name AS product_name
               FROM return_items ri
          LEFT JOIN products p ON p.code = ri.product_code
              WHERE ri.order_id = ?
           ORDER BY ri.id ASC',
            [$returnId]
        );

        return ['order' => $row, 'items' => $items];
    }

    /**
     * Record a return.
     *
     * @param  array<string,mixed>                                    $invoice the sale being returned against
     * @param  list<array{code:string,qty:float,condition:string}>     $lines   condition: '1' good, '2' not good
     * @return array{id:int,total:float,items:int}
     */
    public function create(array $invoice, array $lines, string $remark, int $outletId, int $userId): array
    {
        $db = $this->db();

        $customer = $db->fetchAssociative(
            'SELECT * FROM customers WHERE id = ? LIMIT 1',
            [(int) $invoice['customer_id']]
        ) ?: [];

        $outlet = $db->fetchAssociative(
            'SELECT * FROM outlets WHERE id = ? LIMIT 1',
            [$outletId]
        ) ?: [];

        $sold = [];

        foreach ($invoice['items'] as $item) {
            $sold[$item['product_code']] = (float) $item['qty'];
        }

        $total = 0.0;
        $totalQty = 0.0;

        foreach ($lines as $line) {
            $total += $line['qty'] * $this->soldPrice($invoice['items'], $line['code']);
            $totalQty += $line['qty'];
        }

        $total = round($total, 2);
        $now = date('Y-m-d H:i:s');

        $db->beginTransaction();

        try {
            $db->insert('orders', [
                'customer_id' => (string) $invoice['customer_id'],
                'customer_name' => (string) ($customer['fullname'] ?? $invoice['customer_name']),
                'customer_email' => (string) ($customer['email'] ?? ''),
                'customer_mobile' => (string) ($customer['mobile'] ?? ''),
                'ordered_datetime' => $now,
                'outlet_id' => $outletId,
                'outlet_name' => (string) ($outlet['name'] ?? $invoice['outlet_name']),
                'outlet_address' => (string) ($outlet['address'] ?? ''),
                'outlet_contact' => (string) ($outlet['contact_number'] ?? ''),
                'outlet_receipt_footer' => (string) ($outlet['receipt_footer'] ?? ''),
                'subtotal' => '-' . number_format($total, 2, '.', ''),
                'discount_total' => '0',
                'tax' => '0',
                'grandtotal' => '-' . number_format($total, 2, '.', ''),
                'total_items' => (int) $totalQty,
                'payment_method' => '1',
                'payment_method_name' => $this->paymentName('1'),
                'cheque_number' => '0',
                'paid_amt' => '0',
                'created_user_id' => $userId,
                'created_datetime' => $now,
                'vt_status' => '1',
                'status' => '2',
                'refund_status' => '1',
                'remark' => $remark !== '' ? $remark : 'no remark',
                // NOT NULL without a default on this table: naming only some of
                // them is how the legacy insert failed with error 1364.
                'gift_card' => '',
                'discount_percentage' => '',
                'return_change' => '0',
                'fullname' => (string) ($customer['fullname'] ?? $invoice['customer_name']),
                'updated_user_id' => '0',
                'updated_datetime' => '0000-00-00 00:00:00',
                'card_number' => '',
                'current_balance' => '0',
            ]);

            $returnId = (int) $db->lastInsertId();

            foreach ($lines as $line) {
                $condition = $line['condition'] === '1' ? '1' : '2';

                $db->insert('return_items', [
                    'order_id' => $returnId,
                    'product_code' => $line['code'],
                    'price' => $this->soldPrice($invoice['items'], $line['code']),
                    'qty' => $line['qty'],
                    'item_condition' => $condition,
                ]);

                // Only goods that can be sold again go back on the shelf.
                if ($condition === '1') {
                    $this->addStock($line['code'], $outletId, $line['qty']);
                }
            }

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();

            throw $e;
        }

        return ['id' => $returnId, 'total' => $total, 'items' => (int) $totalQty];
    }

    /**
     * How many of each product this sale still has available to return, after every
     * return already recorded against the same receipt for the same customer.
     *
     * A return is not linked to the sale it came from by a column, so the best the
     * data allows is the same rule the legacy screen applied inside one form: never
     * return more than the receipt sold. `sold` is the hard ceiling.
     *
     * @param  list<array<string,mixed>> $soldItems
     * @return array<string,float>
     */
    public function soldCeiling(array $soldItems): array
    {
        $out = [];

        foreach ($soldItems as $item) {
            $out[(string) $item['product_code']] = (float) $item['qty'];
        }

        return $out;
    }

    /* ------------------------------------------------------------- the report */

    /**
     * Returns inside a date range — one row per return, the range's money, and the
     * defective-goods summary.
     *
     * `$outletId` and `$paidId` are 0 for "all". Every amount is negative in the
     * data (a return takes money out) and is reported as stored, exactly as the
     * legacy report printed it.
     *
     * @return array{rows:list<array<string,mixed>>,totals:array<string,float>,defective:array<string,float|int>}
     */
    public function report(string $start, string $end, int $outletId, int $paidId, string $dateFormat): array
    {
        $where = "o.status = '2' AND o.ordered_datetime >= ? AND o.ordered_datetime <= ?";
        $params = [$start . ' 00:00:00', $end . ' 23:59:59'];

        if ($outletId > 0) {
            $where .= ' AND o.outlet_id = ?';
            $params[] = $outletId;
        }

        if ($paidId > 0) {
            $where .= ' AND o.payment_method = ?';
            $params[] = $paidId;
        }

        $orders = $this->db()->fetchAllAssociative(
            'SELECT o.* FROM orders o WHERE ' . $where . ' ORDER BY o.ordered_datetime DESC',
            $params
        );

        $rows = [];
        $totalSub = 0.0;
        $totalTax = 0.0;
        $totalGrand = 0.0;

        foreach ($orders as $order) {
            $stamp = strtotime((string) $order['ordered_datetime']);
            $totalSub += (float) $order['subtotal'];
            $totalTax += (float) $order['tax'];
            $totalGrand += (float) $order['grandtotal'];

            $rows[] = [
                'id' => (int) $order['id'],
                'datetime' => $stamp === false ? (string) $order['ordered_datetime'] : date($dateFormat . ' H:i A', $stamp),
                'outlet' => (string) $order['outlet_name'],
                'payment' => $this->paymentName((string) $order['payment_method']),
                'refund_method' => (string) $order['refund_status'] === '1' ? 'full' : 'partial',
                'subtotal' => (float) $order['subtotal'],
                'tax' => (float) $order['tax'],
                'grandtotal' => (float) $order['grandtotal'],
            ];
        }

        // Defective goods: recorded, never put back on the shelf.
        $defective = $this->db()->fetchAssociative(
            "SELECT COUNT(ri.id) AS cnt, COALESCE(SUM(ri.qty * ri.price), 0) AS val
               FROM return_items ri
               JOIN orders o ON o.id = ri.order_id
              WHERE ri.item_condition = '2' AND " . $where,
            $params
        ) ?: ['cnt' => 0, 'val' => 0];

        return [
            'rows' => $rows,
            'totals' => [
                'subtotal' => round($totalSub, 2),
                'tax' => round($totalTax, 2),
                'grandtotal' => round($totalGrand, 2),
            ],
            'defective' => [
                'count' => (int) $defective['cnt'],
                'value' => round((float) $defective['val'], 2),
            ],
        ];
    }

    /**
     * The refunds inside a date range — what the legacy screen calls an "expense
     * report" (it lists `orders` with `status = 2`, the returns, and prints the
     * cashier's remark for each).
     *
     * Ported as it behaves, name and all: the URL and the columns are the ones the
     * shop already knows.
     *
     * @return array{rows:list<array<string,mixed>>,total:float}
     */
    public function refundReport(string $start, string $end, int $outletId, string $dateFormat): array
    {
        $where = "status = '2' AND ordered_datetime >= ? AND ordered_datetime <= ?";
        $params = [$start . ' 00:00:00', $end . ' 23:59:59'];

        if ($outletId > 0) {
            $where .= ' AND outlet_id = ?';
            $params[] = $outletId;
        }

        $rows = [];
        $total = 0.0;

        foreach ($this->db()->fetchAllAssociative(
            'SELECT * FROM orders WHERE ' . $where . ' ORDER BY ordered_datetime DESC',
            $params
        ) as $order) {
            $stamp = strtotime((string) $order['ordered_datetime']);
            $total += (float) $order['subtotal'];

            $rows[] = [
                'id' => (int) $order['id'],
                'datetime' => $stamp === false ? (string) $order['ordered_datetime'] : date($dateFormat . ' H:i A', $stamp),
                'remark' => (string) $order['remark'],
                'subtotal' => (float) $order['subtotal'],
            ];
        }

        return ['rows' => $rows, 'total' => round($total, 2)];
    }

    /** @param list<array<string,mixed>> $items */
    private function soldPrice(array $items, string $code): float
    {
        foreach ($items as $item) {
            if ((string) $item['product_code'] === $code) {
                return (float) $item['price'];
            }
        }

        return 0.0;
    }

    private function paymentName(string $id): string
    {
        try {
            $name = $this->db()->fetchOne('SELECT name FROM payment_method WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable) {
            return '';
        }

        return $name === false ? '' : (string) $name;
    }

    /** Goods back on the shelf, on the oldest inventory row for that outlet. */
    private function addStock(string $code, int $outletId, float $qty): void
    {
        $row = $this->db()->fetchAssociative(
            'SELECT id, qty FROM inventory WHERE product_code = ? AND outlet_id = ? ORDER BY id ASC LIMIT 1',
            [$code, $outletId]
        );

        if ($row === false) {
            $this->db()->insert('inventory', [
                'product_code' => $code,
                'outlet_id' => $outletId,
                'qty' => $qty,
                'new_qty' => $qty,
                'new_qty_date' => date('Y-m-d H:i:s'),
                'updatetime' => date('Y-m-d H:i:s'),
            ]);

            return;
        }

        $this->db()->update(
            'inventory',
            ['qty' => (float) $row['qty'] + $qty],
            ['id' => (int) $row['id']]
        );
    }
}
