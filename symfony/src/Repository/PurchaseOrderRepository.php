<?php

namespace App\Repository;

use App\Tenancy\TenantContext;

/**
 * Purchase orders — the buy side (P5).
 *
 * Ported from `Purchase_order.php` + `Purchaseorder_model`, with the rules that
 * matter kept exactly:
 *
 *   • a PO starts at status **2** ("checked by audit" — the shop's own flow),
 *     receive takes it to **3**, and every money column is 0.00 until the goods
 *     arrive, because the price is only known at the door;
 *   • receiving SETS each line's received quantity but moves stock by the
 *     DIFFERENCE from what was already received — receiving the same quantity
 *     twice adds nothing;
 *   • receiving writes the prices back onto the product (cost, retail, wholesale
 *     when given, expiry when given). Price capture is a product-master update;
 *   • stock lands in `purchase_order.outlet_id`, the outlet on the order, never a
 *     session value;
 *   • the payable is a `supplier_ledger` **debit** keyed `PO-<id>` for
 *     `grandTotal`, posted once; settling posts the matching **credit**.
 *
 * Three legacy bugs are deliberately NOT reproduced (see docs/STATUS.md):
 *   - `deletePO()` had no guard and would delete a RECEIVED order, orphaning the
 *     payable and leaving its stock in place;
 *   - `updatePO()` took `status` straight from the request, so a client could mark
 *     an order received without any goods arriving;
 *   - the create form's date was discarded (`$po_date = date('Y-m-d')`).
 */
final class PurchaseOrderRepository
{
    /** Status values, unchanged from the legacy app. */
    public const CREATED = 1;
    public const SENT = 2;
    public const RECEIVED = 3;

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly ProductsRepository $products,
    ) {
    }

    private function db(): \Doctrine\DBAL\Connection
    {
        return $this->tenant->db();
    }

    /* -------------------------------------------------------------------- reads */

    /** @return list<array<string,mixed>> */
    public function page(string $search, int $limit, int $offset, ?int $outletId): array
    {
        [$where, $params] = $this->where($search, $outletId);

        return $this->db()->fetchAllAssociative(
            'SELECT po.* FROM purchase_order po ' . $where . '
              ORDER BY po.id DESC
                 LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    public function count(string $search, ?int $outletId): int
    {
        [$where, $params] = $this->where($search, $outletId);

        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM purchase_order po ' . $where, $params);
    }

    /**
     * The value of every order in scope, not just the page on screen.
     *
     * The legacy footer summed only the rows it had rendered, which reads as a
     * grand total and is not one (recorded in STATUS.md).
     */
    public function totalValue(string $search, ?int $outletId): float
    {
        [$where, $params] = $this->where($search, $outletId);

        return (float) $this->db()->fetchOne('SELECT COALESCE(SUM(po.grandTotal), 0) FROM purchase_order po ' . $where, $params);
    }

    /** @return array{0:string,1:list<mixed>} */
    private function where(string $search, ?int $outletId): array
    {
        $clauses = [];
        $params = [];

        if ($outletId !== null && $outletId > 0) {
            $clauses[] = 'po.outlet_id = ?';
            $params[] = $outletId;
        }

        if ($search !== '') {
            $clauses[] = '(po.po_number LIKE ? OR po.supplier_name LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        return [$clauses === [] ? '' : 'WHERE ' . implode(' AND ', $clauses), $params];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM purchase_order WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? null : $row;
    }

    /**
     * Lines of one order, with the product name for display.
     *
     * @return list<array<string,mixed>>
     */
    public function items(int $id): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT poi.*, p.name AS product_name,
                    COALESCE(p.purchase_price, 0) AS product_cost,
                    COALESCE(p.retail_price, 0) AS product_price,
                    COALESCE(p.wholesale_price, 0) AS product_wholesale
               FROM purchase_order_items poi
          LEFT JOIN products p ON p.code = poi.product_code
              WHERE poi.po_id = ?
           ORDER BY poi.id ASC',
            [$id]
        );
    }

    /** Recompute and store the order's sale value (legacy did this on the view). */
    public function refreshSaleValue(int $id): float
    {
        $value = (float) $this->db()->fetchOne(
            'SELECT COALESCE(SUM(received_qty * price), 0) FROM purchase_order_items WHERE po_id = ?',
            [$id]
        );

        $this->db()->update('purchase_order', ['sale_value' => number_format($value, 2, '.', '')], ['id' => $id]);

        return $value;
    }

    /** @return list<array<string,mixed>> */
    public function suppliers(): array
    {
        return $this->db()->fetchAllAssociative(
            "SELECT id, name, email, address, tel, fax, tax FROM suppliers WHERE status = '1' ORDER BY name ASC"
        );
    }

    /** @return list<array<string,mixed>> */
    public function outlets(): array
    {
        // `outlets` calls it `contact_number`; the snapshot column on the order is
        // `outlet_contact`. The mapping happens in the controller.
        return $this->db()->fetchAllAssociative(
            'SELECT id, name, address, contact_number, status FROM outlets ORDER BY name ASC'
        );
    }

    /**
     * Products a line can reference (the picker). Same shape the till uses.
     *
     * @return list<array<string,mixed>>
     */
    public function products(string $term, int $limit = 25): array
    {
        $params = [];
        $where = "WHERE p.status = '1'";

        if ($term !== '') {
            $where .= ' AND (p.code LIKE ? OR p.name LIKE ?)';
            $params = ['%' . $term . '%', '%' . $term . '%'];
        }

        return $this->db()->fetchAllAssociative(
            'SELECT p.code, p.name, p.purchase_price, p.retail_price,
                    COALESCE(p.wholesale_price, 0) AS wholesale_price, p.exp_date
               FROM products p ' . $where . '
           ORDER BY p.name ASC
              LIMIT ' . max(1, $limit),
            $params
        );
    }

    /** @return list<array<string,mixed>> */
    public function paymentMethods(): array
    {
        return $this->db()->fetchAllAssociative(
            "SELECT id, name FROM payment_method WHERE status = '1' ORDER BY name ASC"
        );
    }

    public function poNumberTaken(string $poNumber, int $ignoreId = 0): bool
    {
        return false !== $this->db()->fetchOne(
            'SELECT id FROM purchase_order WHERE po_number = ? AND id <> ? LIMIT 1',
            [$poNumber, $ignoreId]
        );
    }

    /* ------------------------------------------------------------------- writes */

    /**
     * Create an order with its lines, in one transaction.
     *
     * @param  array<string,mixed>      $header
     * @param  array<string,int|float>  $items  product_code => ordered qty
     */
    public function create(array $header, array $items): int
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            $db->insert('purchase_order', $header);
            $id = (int) $db->lastInsertId();

            foreach ($items as $code => $qty) {
                $this->insertLine($id, (string) $code, $qty);
            }

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();

            throw $e;
        }

        return $id;
    }

    /** @param array<string,mixed> $header */
    public function updateHeader(int $id, array $header): void
    {
        $this->db()->update('purchase_order', $header, ['id' => $id]);
    }

    public function updateLineQty(int $lineId, int $qty): void
    {
        $this->db()->update('purchase_order_items', ['ordered_qty' => max(0, $qty)], ['id' => $lineId]);
    }

    public function insertLine(int $poId, string $code, int|float $qty): void
    {
        $this->db()->insert('purchase_order_items', [
            'po_id' => $poId,
            'product_code' => $code,
            'ordered_qty' => (int) $qty,
            'received_qty' => 0,
            'cost' => 0,
            'price' => 0,
        ]);
    }

    public function delete(int $id): void
    {
        $db = $this->db();
        $db->beginTransaction();

        try {
            $db->delete('purchase_order_items', ['po_id' => $id]);
            $db->delete('purchase_order', ['id' => $id]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();

            throw $e;
        }
    }

    public function deleteLine(int $lineId): void
    {
        $this->db()->delete('purchase_order_items', ['id' => $lineId]);
    }

    /* ------------------------------------------------------------------ receive */

    /**
     * What the receive screen needs to render: the order, its lines, and the
     * supplier's tax percentage.
     *
     * @return array{po:array<string,mixed>,items:list<array<string,mixed>>,tax:float}|null
     */
    public function receiveContext(int $id): ?array
    {
        $po = $this->find($id);

        if ($po === null) {
            return null;
        }

        $tax = (float) ($this->db()->fetchOne('SELECT COALESCE(tax, 0) FROM suppliers WHERE id = ?', [(int) $po['supplier_id']]) ?? 0);

        return ['po' => $po, 'items' => $this->items($id), 'tax' => $tax];
    }

    /**
     * Receive goods.
     *
     * @param  list<array{id:int,qty:float,cost:float,price:float,wholesale:?float,exp_date:?string}> $lines
     * @return array{completed:bool,grand_total:float,payable:float,balance:float}
     */
    public function receive(int $id, array $lines, float $discount, float $taxPercent, float $returnChange, int $userId): array
    {
        $po = $this->find($id);

        if ($po === null) {
            throw new \RuntimeException('That purchase order no longer exists.');
        }

        $outletId = (int) $po['outlet_id'];
        $gross = 0.0;

        foreach ($lines as $line) {
            $gross += $line['qty'] * $line['cost'];
        }

        $gross -= $discount;
        $taxAmount = $gross * ($taxPercent / 100);
        $subTotal = $gross - $taxAmount;
        $grandTotal = $gross;

        $db = $this->db();
        $db->beginTransaction();

        try {
            foreach ($lines as $line) {
                $row = $db->fetchAssociative(
                    'SELECT * FROM purchase_order_items WHERE id = ? AND po_id = ? LIMIT 1',
                    [$line['id'], $id]
                );

                if ($row === false) {
                    continue;
                }

                if ($line['qty'] <= 0) {
                    continue;
                }

                $code = (string) $row['product_code'];
                $previous = (float) $row['received_qty'];

                $db->update('purchase_order_items', [
                    'received_qty' => (int) $line['qty'],
                    'cost' => $line['cost'],
                    'price' => $line['price'],
                    'wholesale_price' => $line['wholesale'] ?? 0,
                    'exp_date' => $line['exp_date'] ?? null,
                ], ['id' => (int) $row['id']]);

                // Price capture writes the product master — cost and retail always,
                // wholesale and expiry only when the shop actually supplied them.
                $product = [
                    'purchase_price' => $line['cost'],
                    'retail_price' => $line['price'],
                ];

                if (($line['wholesale'] ?? 0) > 0) {
                    $product['wholesale_price'] = $line['wholesale'];
                }

                if (($line['exp_date'] ?? '') !== '' && $line['exp_date'] !== null) {
                    $product['exp_date'] = $line['exp_date'];
                }

                $db->update('products', $product, ['code' => $code]);

                // Stock moves by the DIFFERENCE, so receiving the same quantity
                // twice adds nothing (the legacy rule, and the only sane one).
                $delta = (float) $line['qty'] - $previous;

                if ($delta !== 0.0 && $outletId > 0) {
                    $this->products->addStock($code, $outletId, $delta);
                }
            }

            $open = (int) $db->fetchOne(
                "SELECT COUNT(*) FROM purchase_order_items WHERE po_id = ? AND received_qty = 0",
                [$id]
            );

            $completed = $open === 0;

            if ($completed) {
                // `sale_value` is what this purchase is worth at the shop's own
                // selling prices. The legacy receive never wrote it (it stayed
                // 0.00 unless a line was later deleted), which made the PO report's
                // "sales value" and gross margin meaningless. It is the intended
                // meaning of the column, so receiving fills it in.
                $saleValue = (float) $db->fetchOne(
                    'SELECT COALESCE(SUM(received_qty * price), 0) FROM purchase_order_items WHERE po_id = ?',
                    [$id]
                );

                $db->update('purchase_order', [
                    'status' => self::RECEIVED,
                    'received_user_id' => $userId,
                    'received_datetime' => date('Y-m-d H:i:s'),
                    'discount_amount' => $discount,
                    'subTotal' => $subTotal,
                    'tax' => $taxAmount,
                    'grandTotal' => $grandTotal,
                    'sale_value' => number_format($saleValue, 2, '.', ''),
                    'return_change' => $returnChange,
                    'supplier_tax' => $taxPercent,
                ], ['id' => $id]);
            }

            $payable = 0.0;
            $balance = $this->supplierBalance((int) $po['supplier_id']);

            if ($completed && (string) $po['status'] !== (string) self::RECEIVED && $this->ledgerReady()) {
                $payable = round($grandTotal, 2);
                $reference = 'PO-' . $id;

                $already = (int) $db->fetchOne(
                    'SELECT COUNT(*) FROM supplier_ledger WHERE reference_id = ?',
                    [$reference]
                );

                if ($payable > 0 && (int) $po['supplier_id'] > 0 && $already === 0) {
                    $balance = round($balance + $payable, 2);

                    $db->insert('supplier_ledger', [
                        'supplier_id' => (int) $po['supplier_id'],
                        'entry_type' => 'debit',
                        'amount' => $payable,
                        'payment_method_id' => null,
                        'payment_method_name' => '',
                        'reference_id' => $reference,
                        'note' => 'Goods received - PO ' . (string) $po['po_number'],
                        'balance_after' => $balance,
                        'created_user_id' => $userId,
                        'created_datetime' => date('Y-m-d H:i:s'),
                    ]);
                } else {
                    $payable = 0.0;
                }
            }

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();

            throw $e;
        }

        return [
            'completed' => $completed,
            'grand_total' => round($grandTotal, 2),
            'payable' => $payable,
            'balance' => round($balance, 2),
        ];
    }

    /* ------------------------------------------------------ return purchase orders */

    /**
     * Purchase orders that can still be returned: something of theirs actually
     * arrived (`received_qty > 0`). A return corrects goods that came in.
     *
     * @return list<array<string,mixed>>
     */
    public function returnableOrders(): array
    {
        return $this->db()->fetchAllAssociative(
            "SELECT po.id, po.po_number, po.supplier_name, po.outlet_name, po.po_date,
                    po.outlet_id, po.supplier_id
               FROM purchase_order po
              WHERE EXISTS (SELECT 1 FROM purchase_order_items i
                             WHERE i.po_id = po.id AND i.received_qty > 0)
           ORDER BY po.id DESC"
        );
    }

    /**
     * One purchase order looked up by its NUMBER — what the return screen asks for
     * when the operator types the slip's number.
     *
     * @return array<string,mixed>|null
     */
    public function findByPoNumber(string $poNumber): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT * FROM purchase_order WHERE po_number = ? LIMIT 1',
            [$poNumber]
        );

        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> one return order's lines */
    public function returnItems(int $returnId): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT rpi.*, p.name AS product_name
               FROM return_purchase_order_items rpi
          LEFT JOIN products p ON p.code = rpi.product_code
              WHERE rpi.po_id = ?
           ORDER BY rpi.id ASC',
            [$returnId]
        );
    }

    /** @return array<string,mixed>|null */
    public function findReturn(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM return_purchases WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> */
    public function returnPage(int $limit, int $offset): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT * FROM return_purchases ORDER BY id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );
    }

    public function returnCount(): int
    {
        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM return_purchases');
    }

    /** The value of every return in scope, for the list footer (not just this page). */
    public function returnTotal(): float
    {
        return round((float) $this->db()->fetchOne('SELECT COALESCE(SUM(grandTotal), 0) FROM return_purchases'), 2);
    }

    /**
     * A return number that cannot collide: `R-<original>`, then `-2`, `-3`, …
     */
    public function nextReturnNumber(string $originalPoNumber): string
    {
        $base = 'R-' . $originalPoNumber;
        $candidate = $base;
        $suffix = 2;

        while (false !== $this->db()->fetchOne(
            'SELECT id FROM return_purchases WHERE po_number = ? LIMIT 1',
            [$candidate]
        )) {
            $candidate = $base . '-' . $suffix;
            ++$suffix;
        }

        return $candidate;
    }

    /**
     * Record a return of goods to the supplier.
     *
     * What the legacy code did, kept exactly:
     *   • the return header is a snapshot of the original order's supplier/outlet;
     *   • each returned line is written with the cost the operator confirmed;
     *   • that same cost is written back onto the ORIGINAL order line and onto the
     *     product's purchase price — a return is how this shop corrects a cost;
     *   • the goods leave stock off the oldest inventory row.
     *
     * What it did NOT do, and is fixed here:
     *   • it never stored the return's value, so every row on the return list read
     *     0.00 although the create screen had shown a total. `grandTotal` is now
     *     Σ(qty × cost), with `subTotal` the same and no tax (a return of goods is
     *     not taxed again).
     *   • it subtracted without a floor, so returning more than the shelf held
     *     pushed stock negative. That is refused instead (409).
     *
     * @param  array<string,mixed>                                   $order    the original order
     * @param  list<array{code:string,qty:float,cost:float}>          $lines
     * @return array{id:int,po_number:string,grand_total:float}
     */
    public function createReturn(array $order, array $lines, string $note, int $userId): array
    {
        $db = $this->db();
        $supplier = $this->supplierRow((int) $order['supplier_id']);
        $outlet = $this->outletRow((int) $order['outlet_id']);
        $poNumber = $this->nextReturnNumber((string) $order['po_number']);

        $total = 0.0;

        foreach ($lines as $line) {
            $total += $line['qty'] * $line['cost'];
        }

        $total = round($total, 2);

        $db->beginTransaction();

        try {
            $db->insert('return_purchases', [
                'po_number' => $poNumber,
                'discount_amount' => 0,
                'discount_percentage' => '',
                'subTotal' => $total,
                'tax' => 0,
                'grandTotal' => $total,
                'supplier_id' => (int) $order['supplier_id'],
                'supplier_tax' => (float) ($supplier['tax'] ?? 0),
                'supplier_name' => (string) ($supplier['name'] ?? $order['supplier_name']),
                'supplier_email' => (string) ($supplier['email'] ?? ''),
                'supplier_address' => (string) ($supplier['address'] ?? ''),
                'supplier_tel' => (string) ($supplier['tel'] ?? ''),
                'supplier_fax' => (string) ($supplier['fax'] ?? ''),
                'outlet_id' => (int) $order['outlet_id'],
                'outlet_name' => (string) ($outlet['name'] ?? $order['outlet_name']),
                'outlet_address' => (string) ($outlet['address'] ?? ''),
                'outlet_contact' => (string) ($outlet['contact_number'] ?? ''),
                'po_date' => date('Y-m-d'),
                'attachment_file' => '',
                'note' => $note,
                'created_user_id' => $userId,
                'created_datetime' => date('Y-m-d H:i:s'),
                'updated_user_id' => 0,
                'updated_datetime' => '0000-00-00 00:00:00',
                'received_user_id' => 0,
                'received_datetime' => '0000-00-00 00:00:00',
                'status' => self::SENT,
                'return_change' => '0.00',
            ]);

            $returnId = (int) $db->lastInsertId();

            foreach ($lines as $line) {
                $db->insert('return_purchase_order_items', [
                    'po_id' => $returnId,
                    'product_code' => $line['code'],
                    'ordered_qty' => (int) $line['qty'],
                    'received_qty' => 0,
                    'cost' => $line['cost'],
                    'price' => 0,
                ]);

                // The legacy rule: a return states what the goods really cost, and
                // that answer is written back to the order line and the product.
                if ($line['cost'] > 0) {
                    if ((int) $order['id'] > 0) {
                        $db->update(
                            'purchase_order_items',
                            ['cost' => $line['cost']],
                            ['po_id' => (int) $order['id'], 'product_code' => $line['code']]
                        );
                    }

                    $db->update('products', ['purchase_price' => $line['cost']], ['code' => $line['code']]);
                }

                $this->reduceStock($db, $line['code'], (int) $order['outlet_id'], (float) $line['qty']);
            }

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();

            throw $e;
        }

        return ['id' => $returnId, 'po_number' => $poNumber, 'grand_total' => $total];
    }

    /**
     * Take goods OFF the shelf, oldest row first, draining each row rather than
     * letting one go negative. The controller has already refused a quantity the
     * outlet does not hold, so this cannot silently lose stock.
     */
    private function reduceStock(\Doctrine\DBAL\Connection $db, string $code, int $outletId, float $qty): void
    {
        $remaining = $qty;

        $rows = $db->fetchAllAssociative(
            'SELECT id, qty FROM inventory WHERE product_code = ? AND outlet_id = ? ORDER BY id ASC',
            [$code, $outletId]
        );

        foreach ($rows as $row) {
            if ($remaining <= 0) {
                break;
            }

            $current = (float) $row['qty'];

            if ($current <= 0) {
                continue;
            }

            $take = min($current, $remaining);

            $db->update('inventory', ['qty' => $current - $take], ['id' => (int) $row['id']]);

            $remaining -= $take;
        }
    }

    /** @return array<string,mixed> */
    private function supplierRow(int $id): array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM suppliers WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? [] : $row;
    }

    /** @return array<string,mixed> */
    private function outletRow(int $id): array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM outlets WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? [] : $row;
    }

    /**
     * How many of a product this outlet actually holds — the ceiling a return may
     * not exceed (a return of goods you do not have would leave stock negative).
     */
    public function availableAt(string $code, int $outletId): float
    {
        return (float) $this->db()->fetchOne(
            'SELECT COALESCE(SUM(qty), 0) FROM inventory WHERE product_code = ? AND outlet_id = ?',
            [$code, $outletId]
        );
    }

    /* ----------------------------------------------------------------- reports */

    /**
     * Purchase orders created inside a date range (the PO report).
     *
     * @return array{rows:list<array<string,mixed>>,po_total:float,po_sale:float,margin:float}
     */
    public function report(string $start, string $end): array
    {
        $rows = $this->db()->fetchAllAssociative(
            'SELECT * FROM purchase_order
              WHERE created_datetime >= ? AND created_datetime <= ?
           ORDER BY created_datetime DESC',
            [$start . ' 00:00:00', $end . ' 23:59:59']
        );

        $poTotal = 0.0;
        $poSale = 0.0;

        foreach ($rows as $row) {
            $poTotal += (float) $row['grandTotal'];
            $poSale += (float) $row['sale_value'];
        }

        return [
            'rows' => $rows,
            'po_total' => round($poTotal, 2),
            'po_sale' => round($poSale, 2),
            'margin' => round($poSale - $poTotal, 2),
        ];
    }

    /**
     * What was actually received inside a date range, per product (the Purchase
     * Product Report). Only lines with `received_qty > 0` count: an order placed and
     * never delivered is not a purchase.
     *
     * @return array{rows:list<array<string,mixed>>,total_qty:float,total_cost:float,total_value:float}
     */
    public function productReport(string $start, string $end, ?int $supplierId, string $search): array
    {
        $where = 'poi.received_qty > 0 AND po.received_datetime >= ? AND po.received_datetime <= ?';
        $params = [$start . ' 00:00:00', $end . ' 23:59:59'];

        if ($supplierId !== null && $supplierId > 0) {
            $where .= ' AND po.supplier_id = ?';
            $params[] = $supplierId;
        }

        if ($search !== '') {
            $where .= ' AND (p.name LIKE ? OR poi.product_code LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        $rows = $this->db()->fetchAllAssociative(
            "SELECT poi.product_code,
                    MAX(COALESCE(p.name, poi.product_code)) AS product_name,
                    SUM(poi.received_qty) AS total_qty,
                    SUM(poi.received_qty * poi.cost) AS total_cost,
                    SUM(poi.received_qty * poi.price) AS total_sales_value,
                    MAX(poi.cost) AS unit_cost,
                    MAX(poi.price) AS unit_price,
                    MAX(po.received_datetime) AS last_received,
                    GROUP_CONCAT(DISTINCT po.supplier_name SEPARATOR ', ') AS suppliers
               FROM purchase_order_items poi
               JOIN purchase_order po ON po.id = poi.po_id
          LEFT JOIN products p ON p.code = poi.product_code
              WHERE " . $where . '
           GROUP BY poi.product_code
           ORDER BY last_received DESC',
            $params
        );

        $qty = 0.0;
        $cost = 0.0;
        $value = 0.0;

        foreach ($rows as $row) {
            $qty += (float) $row['total_qty'];
            $cost += (float) $row['total_cost'];
            $value += (float) $row['total_sales_value'];
        }

        return [
            'rows' => $rows,
            'total_qty' => round($qty, 2),
            'total_cost' => round($cost, 2),
            'total_value' => round($value, 2),
        ];
    }

    /* ------------------------------------------------------------------- ledger */

    public function ledgerReady(): bool
    {
        try {
            $this->db()->fetchOne('SELECT 1 FROM supplier_ledger LIMIT 1');
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    public function supplierBalance(int $supplierId): float
    {
        if ($supplierId <= 0 || !$this->ledgerReady()) {
            return 0.0;
        }

        $row = $this->db()->fetchAssociative(
            "SELECT COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END), 0) AS balance
               FROM supplier_ledger WHERE supplier_id = ?",
            [$supplierId]
        );

        return round((float) ($row['balance'] ?? 0), 2);
    }

    /**
     * The payable for one order: its debit total and how much of it is settled.
     *
     * @return array{amount:float,settled:bool}
     */
    public function payable(int $id): array
    {
        if (!$this->ledgerReady()) {
            return ['amount' => 0.0, 'settled' => false];
        }

        $reference = 'PO-' . $id;
        $debits = (float) $this->db()->fetchOne(
            "SELECT COALESCE(SUM(amount), 0) FROM supplier_ledger WHERE reference_id = ? AND entry_type = 'debit'",
            [$reference]
        );
        $credits = (int) $this->db()->fetchOne(
            "SELECT COUNT(*) FROM supplier_ledger WHERE reference_id = ? AND entry_type = 'credit'",
            [$reference]
        );

        return ['amount' => round($debits, 2), 'settled' => $credits > 0];
    }

    /**
     * Pay a received order in full (the shop's only settlement mode).
     *
     * @return array{id:int,amount:float,balance:float}
     */
    public function settle(int $id, ?int $paymentMethodId, string $note, string $paymentDate, int $userId): array
    {
        $po = $this->find($id);

        if ($po === null) {
            throw new \RuntimeException('That purchase order no longer exists.');
        }

        $payable = $this->payable($id);

        if ($payable['amount'] <= 0) {
            throw new \RuntimeException('No payments received yet.');
        }

        if ($payable['settled']) {
            throw new \RuntimeException('This purchase order is already settled.');
        }

        $methodName = '';

        if ($paymentMethodId !== null && $paymentMethodId > 0) {
            $methodName = (string) ($this->db()->fetchOne(
                'SELECT name FROM payment_method WHERE id = ? LIMIT 1',
                [$paymentMethodId]
            ) ?: '');
        }

        $note = 'Paid on receipt - PO ' . (string) $po['po_number'] . ($note !== '' ? ' - ' . $note : '');
        $balance = round($this->supplierBalance((int) $po['supplier_id']) - $payable['amount'], 2);

        $this->db()->insert('supplier_ledger', [
            'supplier_id' => (int) $po['supplier_id'],
            'entry_type' => 'credit',
            'amount' => $payable['amount'],
            'payment_method_id' => $paymentMethodId !== null && $paymentMethodId > 0 ? $paymentMethodId : null,
            'payment_method_name' => $methodName,
            'reference_id' => 'PO-' . $id,
            'note' => $note,
            'balance_after' => $balance,
            'created_user_id' => $userId,
            'created_datetime' => date('Y-m-d H:i:s'),
            'payment_date' => $paymentDate,
        ]);

        return [
            'id' => (int) $this->db()->lastInsertId(),
            'amount' => $payable['amount'],
            'balance' => $balance,
        ];
    }
}
