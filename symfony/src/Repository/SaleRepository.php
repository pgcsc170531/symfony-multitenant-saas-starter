<?php

namespace App\Repository;

use App\Domain\Sale;
use App\Domain\SaleRefused;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * Writes a sale — port of the sale branch of `Pos::insertSale()`.
 *
 * Everything the till takes is one transaction here, which the legacy code was not:
 * it wrote `orders`, then every item, then the stock, and a failure half-way left an
 * order with no items behind (its own comments admit as much). Wrapping it is a
 * stricter guarantee, not a different rule — the rows, their order and their values
 * are the same.
 *
 * Columns that are NOT NULL without a default are stated explicitly. That is how the
 * legacy code failed when a client omitted them (error 1364), and it is why every
 * insert below names the whole row.
 */
final class SaleRepository
{
    /** @var array<string,bool> column checks, answered once per request */
    private static array $columnCache = [];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly LedgerRepository $ledger,
        private readonly SettingRepository $setting,
    ) {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /* -------------------------------------------------------------------- reads */

    /** @return array{name:string,cost:float,category:string}|null */
    public function product(string $code): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                'SELECT code, name, category, purchase_price FROM products WHERE code = ? LIMIT 1',
                [$code]
            );
        } catch (\Throwable) {
            return null;
        }

        if ($row === false) {
            return null;
        }

        return [
            'name' => (string) $row['name'],
            'cost' => (float) $row['purchase_price'],
            'category' => (string) ($row['category'] ?? '0'),
        ];
    }

    /** @return array<string,array{name:string,cost:float}> the cost sheet for a basket */
    public function costsFor(Sale $sale): array
    {
        $out = [];

        foreach ($sale->lines as $line) {
            $product = $this->product($line['code']);

            if ($product !== null) {
                $out[$line['code']] = $product;
            }
        }

        return $out;
    }

    /** @return array<string,mixed>|null */
    public function customer(string $id): ?array
    {
        try {
            $row = $this->db()->fetchAssociative('SELECT * FROM customers WHERE id = ? LIMIT 1', [(int) $id]);
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /** @return array<string,mixed> */
    public function outlet(int $id): array
    {
        try {
            $row = $this->db()->fetchAssociative('SELECT * FROM outlets WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable) {
            return [];
        }

        return $row === false ? [] : $row;
    }

    public function paymentMethodName(string $id): string
    {
        try {
            $name = $this->db()->fetchOne('SELECT name FROM payment_method WHERE id = ? LIMIT 1', [(int) $id]);
        } catch (\Throwable) {
            return '';
        }

        return \is_string($name) ? $name : '';
    }

    /** @return array<string,mixed>|null one order, for the receipt */
    public function order(int $id): ?array
    {
        try {
            $row = $this->db()->fetchAssociative('SELECT * FROM orders WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> */
    public function orderItems(int $id): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT product_code, product_name, price, qty, cost FROM order_items WHERE order_id = ? ORDER BY id ASC',
                [$id]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function orderPayments(int $id): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT id, payment_method_id, payment_method_name, payment_amount, number, created_datetime'
                . ' FROM order_payments WHERE order_id = ? ORDER BY id ASC',
                [$id]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /* ------------------------------------------------------------ edit sale (F4.2) */

    /** Sale lines as the edit screen shows them (`status = '1'`, port of `Pos::edit_sale`). */
    public function editItems(int $orderId): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                "SELECT product_code, product_name, product_category, cost, price, qty"
                . " FROM order_items WHERE order_id = ? AND status = '1' ORDER BY id ASC",
                [$orderId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> every active product, for the edit screen's add-product box */
    public function productsForEdit(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                "SELECT p.code, p.name, COALESCE(pc.category_name, '') AS category,\n                        p.retail_price, COALESCE(p.wholesale_price, 0) AS wholesale_price\n                   FROM products p\n                   LEFT JOIN product_cat pc ON pc.code = p.code\n                  WHERE p.status = '1'\n                  ORDER BY p.name ASC"
            );
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $r): array => [
            'code' => (string) $r['code'],
            'name' => (string) $r['name'],
            'category' => (string) ($r['category'] ?? ''),
            'price' => (float) $r['retail_price'],
            'wholesale' => (float) $r['wholesale_price'],
        ], $rows);
    }

    /** @return array<int,array<string,mixed>> the audit list, newest first */
    public function saleEdits(int $limit = 300): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT se.*, o.customer_name, o.outlet_name, u.fullname AS edited_by'
                . ' FROM sale_edits se'
                . ' LEFT JOIN orders o ON o.id = se.order_id'
                . ' LEFT JOIN users u ON u.id = se.edited_user_id'
                . ' ORDER BY se.id DESC LIMIT ' . max(1, $limit)
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> edits recorded for one order */
    public function orderEdits(int $orderId): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT se.*, u.fullname AS edited_by'
                . ' FROM sale_edits se'
                . ' LEFT JOIN users u ON u.id = se.edited_user_id'
                . ' WHERE se.order_id = ? ORDER BY se.id DESC',
                [$orderId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** The staff name printed on the receipt (`orders.created_user_id`). */
    public function userName(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }

        try {
            $name = $this->db()->fetchOne('SELECT fullname FROM users WHERE id = ? LIMIT 1', [$userId]);
        } catch (\Throwable) {
            return '';
        }

        return \is_string($name) ? $name : '';
    }

    /**
     * The latest sale edit, when the table exists. The receipt uses it to explain
     * how an edit changed the money (collected, credited, refunded or moved to the account).
     *
     * @return array<string,mixed>|null
     */
    public function latestEdit(int $orderId): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                'SELECT * FROM sale_edits WHERE order_id = ? ORDER BY id DESC LIMIT 1',
                [$orderId]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /* ------------------------------------------------- today's sales (Sales screen) */

    /**
     * Today's orders, newest first — the rows of the Sales screen.
     *
     * A cashier (role >= 3) only ever sees what they rang up themselves; every
     * other role sees the whole shop, and can narrow it to one outlet.
     *
     * The margin is the Profit & Loss definition — `grandtotal - tax - cost`, and
     * `item_cost` is only ever summed for orders that are sales. A return order has
     * no `order_items`, so it carries no margin. Roles without `sales.gross_margin`
     * never receive the figure at all.
     *
     * @return list<array<string,mixed>>
     */
    public function todayRows(string $start, string $end, int $outletId, string $search, int $userId, bool $ownOnly, bool $marginVisible, string $dateFormat): array
    {
        $where = 'o.ordered_datetime >= ? AND o.ordered_datetime <= ?';
        $params = [$start, $end];

        if ($ownOnly) {
            $where .= ' AND o.created_user_id = ?';
            $params[] = $userId;
        }

        if ($outletId > 0) {
            $where .= ' AND o.outlet_id = ?';
            $params[] = $outletId;
        }

        if ($search !== '') {
            $where .= ' AND (o.id LIKE ? OR o.customer_name LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        $cost = $marginVisible
            ? "COALESCE((SELECT SUM(oi.cost * oi.qty) FROM order_items oi
                          WHERE oi.order_id = o.id AND oi.status = '1'), 0)"
            : '0';

        $rows = $this->db()->fetchAllAssociative(
            'SELECT o.*, ' . $cost . ' AS item_cost
               FROM orders o
              WHERE ' . $where . '
           ORDER BY o.id DESC',
            $params
        );

        $out = [];

        foreach ($rows as $row) {
            $type = (string) $row['status'];
            $stamp = strtotime((string) $row['ordered_datetime']);
            $margin = null;
            $marginPercent = null;

            if ($marginVisible && $type === '1') {
                $margin = round((float) $row['grandtotal'] - (float) $row['tax'] - (float) $row['item_cost'], 2);
                $marginPercent = (float) $row['grandtotal'] > 0
                    ? round(($margin / (float) $row['grandtotal']) * 100, 1)
                    : 0;
            }

            $out[] = [
                'id' => (int) $row['id'],
                'datetime' => $stamp === false ? (string) $row['ordered_datetime'] : date($dateFormat . ' H:i A', $stamp),
                'type_code' => $type,
                'outlet_name' => (string) $row['outlet_name'],
                'customer_name' => (string) $row['customer_name'],
                'total_items' => (int) $row['total_items'],
                'subtotal' => (float) $row['subtotal'],
                'tax' => (float) $row['tax'],
                'grandtotal' => (float) $row['grandtotal'],
                'margin' => $margin,
                'margin_percent' => $marginPercent,
                'vt_status' => (string) ($row['vt_status'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * One card per outlet that took money today, with its count, its total and —
     * for roles allowed it — the margin under that total.
     *
     * @return list<array<string,mixed>>
     */
    public function outletCards(string $start, string $end, int $userId, bool $ownOnly, bool $marginVisible): array
    {
        $where = 'o.ordered_datetime >= ? AND o.ordered_datetime <= ?';
        $params = [$start, $end];

        if ($ownOnly) {
            $where .= ' AND o.created_user_id = ?';
            $params[] = $userId;
        }

        $cards = $this->db()->fetchAllAssociative(
            'SELECT o.outlet_id, o.outlet_name, COUNT(*) AS cnt, SUM(o.grandtotal) AS total
               FROM orders o
              WHERE ' . $where . '
           GROUP BY o.outlet_id
           ORDER BY total DESC',
            $params
        );

        $sales = [];
        $costs = [];

        if ($marginVisible) {
            foreach ($this->db()->fetchAllAssociative(
                "SELECT o.outlet_id, COALESCE(SUM(o.grandtotal), 0) AS sales, COALESCE(SUM(o.tax), 0) AS tax
                   FROM orders o
                  WHERE o.status = '1' AND " . $where . '
               GROUP BY o.outlet_id',
                $params
            ) as $row) {
                $sales[(int) $row['outlet_id']] = ['sales' => (float) $row['sales'], 'tax' => (float) $row['tax']];
            }

            foreach ($this->db()->fetchAllAssociative(
                "SELECT o.outlet_id, COALESCE(SUM(oi.cost * oi.qty), 0) AS cost
                   FROM orders o
                   JOIN order_items oi ON oi.order_id = o.id AND oi.status = '1'
                  WHERE o.status = '1' AND " . $where . '
               GROUP BY o.outlet_id',
                $params
            ) as $row) {
                $costs[(int) $row['outlet_id']] = (float) $row['cost'];
            }
        }

        $out = [];

        foreach ($cards as $card) {
            $total = (float) $card['total'];

            if ($total <= 0) {
                continue;
            }

            $id = (int) $card['outlet_id'];
            $outletSales = $sales[$id]['sales'] ?? 0.0;
            $outletTax = $sales[$id]['tax'] ?? 0.0;
            $outletCost = $costs[$id] ?? 0.0;
            $margin = round($outletSales - $outletTax - $outletCost, 2);

            $out[] = [
                'id' => $id,
                'name' => (string) $card['outlet_name'],
                'count' => (int) $card['cnt'],
                'total' => $total,
                'tax' => $outletTax,
                'sales' => $outletSales,
                'margin' => $margin,
                'margin_percent' => $outletSales > 0 ? round(($margin / $outletSales) * 100, 1) : 0,
            ];
        }

        return $out;
    }

    /**
     * The day's figures — a port of `Sales::_list_sales_totals()`.
     *
     * TWO DIFFERENT QUESTIONS, TWO DIFFERENT SETS OF FIGURES:
     *
     *   "Sales of today"        -> total, discount, debit, returns, margin
     *                              (rows of `orders` dated today)
     *   "Money received today"  -> cash, transfer, pos, collected
     *                              (rows of `order_payments` RECORDED today)
     *
     * They are not supposed to be equal. A 2,600 balance settled today on an
     * invoice from last month is money in today and no sale today. Mixing the two
     * is what made the legacy screen look wrong.
     *
     * Debit is the residual of TODAY's sales: total − what was paid against those
     * same sales. Method 6 rows are credit, never money received; deposit used (99)
     * is a balance being consumed, also not new money.
     *
     * @return array<string,float|int>
     */
    public function dayTotals(string $start, string $end, int $outletId, int $userId, bool $ownOnly, bool $marginVisible): array
    {
        $t = [];
        $ownOrders = $ownOnly ? ' AND created_user_id = ?' : '';
        $ownJoined = $ownOnly ? ' AND o.created_user_id = ?' : '';
        $outletOrders = $outletId > 0 ? ' AND outlet_id = ?' : '';
        $outletJoined = $outletId > 0 ? ' AND o.outlet_id = ?' : '';

        $ordersWhere = 'ordered_datetime >= ? AND ordered_datetime <= ?';
        $ordersParams = [$start, $end];

        if ($ownOnly) {
            $ordersParams[] = $userId;
        }

        if ($outletId > 0) {
            $ordersParams[] = $outletId;
        }

        $scope = $ordersWhere . $ownOrders . $outletOrders;

        $t['discount'] = $this->sum(
            "SELECT SUM(discount_total) FROM orders WHERE status = '1' AND " . $scope,
            $ordersParams
        );
        $t['total_amount'] = $this->sum(
            "SELECT SUM(grandtotal) FROM orders WHERE status = '1' AND " . $scope,
            $ordersParams
        );
        // Positive value, exactly as the Sales Report shows it.
        $t['returns'] = abs($this->sum(
            "SELECT SUM(grandtotal) FROM orders WHERE status = '2' AND " . $scope,
            $ordersParams
        ));

        $t['margin'] = 0.0;
        $t['margin_percent'] = 0.0;

        if ($marginVisible) {
            $mSales = $this->sum(
                "SELECT SUM(grandtotal) FROM orders WHERE status = '1' AND " . $scope,
                $ordersParams
            );
            $mTax = $this->sum(
                "SELECT SUM(tax) FROM orders WHERE status = '1' AND " . $scope,
                $ordersParams
            );
            // The join clauses append outlet first, then the cashier, so its own
            // parameter list is built in that order rather than reused.
            $mCostParams = [$start, $end];

            if ($outletId > 0) {
                $mCostParams[] = $outletId;
            }

            if ($ownOnly) {
                $mCostParams[] = $userId;
            }

            $mCost = $this->sum(
                "SELECT SUM(oi.cost * oi.qty)
                   FROM order_items oi
                   JOIN orders o ON o.id = oi.order_id
                  WHERE o.status = '1' AND oi.status = '1'
                    AND o.ordered_datetime >= ? AND o.ordered_datetime <= ?"
                    . $outletJoined . $ownJoined,
                $mCostParams
            );

            $t['margin'] = round($mSales - $mTax - $mCost, 2);
            $t['margin_percent'] = $mSales > 0 ? round(($t['margin'] / $mSales) * 100, 1) : 0;
        }

        // What was paid against TODAY'S sales — the other half of the debit figure.
        $paidParams = [$start, $end];

        if ($outletId > 0) {
            $paidParams[] = $outletId;
        }

        if ($ownOnly) {
            $paidParams[] = $userId;
        }

        $paidToday = $this->sum(
            "SELECT SUM(op.payment_amount)
               FROM order_payments op
               JOIN orders o ON o.id = op.order_id
              WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ?
                AND o.status = '1'
                AND op.payment_method_id <> '6'" . $outletJoined . $ownJoined,
            $paidParams
        );

        $t['paid_on_todays_sales'] = $paidToday;
        $t['debit'] = max(0, round($t['total_amount'] - $paidToday, 2));

        // Money received today, by method — any sale, including old balances.
        $payWhere = 'op.created_datetime >= ? AND op.created_datetime <= ? AND op.status = ?';
        $payParams = [$start, $end, '1'];

        if ($ownOnly) {
            $payParams[] = $userId;
        }

        if ($outletId > 0) {
            $payParams[] = $outletId;
        }

        $payFrom = $outletId > 0
            ? 'order_payments op JOIN orders o ON o.id = op.order_id'
            : 'order_payments op';
        $payScope = $payWhere . ($ownOnly ? ' AND op.created_user_id = ?' : '')
            . ($outletId > 0 ? ' AND o.outlet_id = ?' : '');

        $byMethod = function (string $method) use ($payFrom, $payScope, $payParams): float {
            return $this->sum(
                'SELECT SUM(op.payment_amount) FROM ' . $payFrom
                    . ' WHERE op.payment_method_id = ? AND ' . $payScope,
                array_merge([$method], $payParams)
            );
        };

        $t['cash'] = $byMethod('1');
        $t['transfer'] = $byMethod('8');
        $t['pos_amount'] = $byMethod('10');
        $t['pos'] = $byMethod('11');
        $t['deposit'] = $byMethod('99');

        // Repayments taken through Receive Payment live in customer_ledger, NOT in
        // order_payments. That money is in the drawer exactly like a sale payment,
        // so without it the till looks short by what the customer just handed over.
        $ledgerWhere = "entry_type = 'credit' AND created_datetime >= ? AND created_datetime <= ?";
        $ledgerParams = [$start, $end];

        if ($this->hasColumn('customer_ledger', 'deleted_at')) {
            $ledgerWhere .= ' AND deleted_at IS NULL';
        }

        if ($ownOnly) {
            $ledgerWhere .= ' AND created_user_id = ?';
            $ledgerParams[] = $userId;
        }

        $ledgerOther = 0.0;

        try {
            $ledgerRows = $this->db()->fetchAllAssociative(
                'SELECT payment_method_id, COALESCE(SUM(amount), 0) AS total
                   FROM customer_ledger
                  WHERE ' . $ledgerWhere . '
               GROUP BY payment_method_id',
                $ledgerParams
            );
        } catch (\Throwable) {
            $ledgerRows = [];
        }

        foreach ($ledgerRows as $row) {
            $method = (string) $row['payment_method_id'];
            $amount = (float) $row['total'];

            if ($method === '1') {
                $t['cash'] += $amount;
            } elseif ($method === '8') {
                $t['transfer'] += $amount;
            } elseif ($method === '10' || $method === '11') {
                $t['pos_amount'] += $amount;
            } else {
                // A method we do not bucket by name is still money received today,
                // so it must reach "collected" — never silently vanish from the till.
                $ledgerOther += $amount;
            }
        }

        // Repayments received today: money paid against a balance NOT created today.
        // Two sources, because both exist in the data — customer_ledger credits (the
        // supported path) and order_payments recorded today against an OLDER sale
        // (the legacy per-invoice path). Already inside cash/transfer above; this is
        // shown to answer "how much of today's money was old debt?".
        $legacyParams = [$start, $end];

        if ($ownOnly) {
            $legacyParams[] = $userId;
        }

        if ($outletId > 0) {
            $legacyParams[] = $outletId;
        }

        $legacyRepayment = $this->sum(
            "SELECT SUM(op.payment_amount)
               FROM order_payments op
               JOIN orders o ON o.id = op.order_id
              WHERE op.created_datetime >= ? AND op.created_datetime <= ? AND op.status = '1'
                AND op.payment_method_id <> '6'
                AND (o.ordered_datetime < ? OR o.ordered_datetime > ?)"
                . ($ownOnly ? ' AND op.created_user_id = ?' : '')
                . ($outletId > 0 ? ' AND o.outlet_id = ?' : ''),
            array_merge([$start, $end, $start, $end], \array_slice($legacyParams, 2))
        );

        $t['repayment'] = round($this->ledgerRepayments($start, $end, $ownOnly ? $userId : null) + $legacyRepayment, 2);

        // Money in, minus money paid back out. The return screen has no refund-method
        // picker: a return is refunded across the counter, so it leaves the drawer.
        $t['collected'] = round(
            $t['cash'] + $t['transfer'] + $t['pos_amount'] + $t['pos'] + $ledgerOther - $t['returns'],
            2
        );

        return $t;
    }

    /** Repayments received in a window — `Constant_model::repayments_received()`. */
    public function ledgerRepayments(string $start, string $end, ?int $userId): float
    {
        $sql = "SELECT COALESCE(SUM(amount), 0) FROM customer_ledger
                 WHERE entry_type = 'credit' AND created_datetime >= ? AND created_datetime <= ?";
        $params = [$start, $end];

        if ($this->hasColumn('customer_ledger', 'deleted_at')) {
            $sql .= ' AND deleted_at IS NULL';
        }

        if ($userId !== null && $userId > 0) {
            $sql .= ' AND created_user_id = ?';
            $params[] = $userId;
        }

        try {
            return round((float) $this->db()->fetchOne($sql, $params), 2);
        } catch (\Throwable) {
            return 0.0;
        }
    }

    /** One scalar sum, 0 when the query returns nothing. */
    private function sum(string $sql, array $params): float
    {
        try {
            $value = $this->db()->fetchOne($sql, $params);
        } catch (\Throwable) {
            return 0.0;
        }

        return $value === null || $value === false ? 0.0 : (float) $value;
    }

    private function hasColumn(string $table, string $column): bool
    {
        $key = $table . '.' . $column;

        if (!isset(self::$columnCache[$key])) {
            try {
                $this->db()->fetchOne('SELECT ' . $column . ' FROM ' . $table . ' LIMIT 1');
                self::$columnCache[$key] = true;
            } catch (\Throwable) {
                self::$columnCache[$key] = false;
            }
        }

        return self::$columnCache[$key];
    }

    public function inventoryTotal(string $code, int $outletId): float
    {
        try {
            return (float) $this->db()->fetchOne(
                'SELECT COALESCE(SUM(qty), 0) FROM inventory WHERE product_code = ? AND outlet_id = ?',
                [$code, $outletId]
            );
        } catch (\Throwable) {
            return 0.0;
        }
    }

    /* ------------------------------------------------------------------- writes */

    /**
     * Store a sale and return the new order id.
     *
     * @param array<string,mixed> $ctx customer_id, paid_by, outlet, suspend_id, card_number,
     *                                 cheque, addi_card_number, walk_in_name, user_id, datetime
     *
     * @throws SaleRefused when a business rule refuses the sale
     */
    /**
     * Delete a sale (or a return) whole — a port of `Sales::deleteSale()`.
     *
     * The legacy code deleted the order FIRST and then walked its items; a failure
     * halfway left a deleted sale with its stock still deducted. This does the same
     * work in one transaction, so either the sale and its stock both go, or nothing
     * does.
     *
     * A sale gives its quantities back to the shelf (oldest row first); a return
     * takes back only what it had put back (`item_condition = 1`), the same rule the
     * legacy loop used.
     *
     * @return array{type:string,items:int}|null null when the order does not exist
     */
    public function deleteSale(int $orderId): ?array
    {
        $order = $this->order($orderId);

        if ($order === null) {
            return null;
        }

        $type = (string) $order['status'];
        $outletId = (int) $order['outlet_id'];
        $db = $this->db();
        $count = 0;

        $db->beginTransaction();

        try {
            if ($type === '1') {
                $items = $db->fetchAllAssociative(
                    'SELECT product_code, qty FROM order_items WHERE order_id = ?',
                    [$orderId]
                );

                foreach ($items as $item) {
                    $this->addBack((string) $item['product_code'], $outletId, (float) $item['qty']);
                }

                $count = \count($items);

                $db->delete('order_items', ['order_id' => $orderId]);
                $db->delete('order_payments', ['order_id' => $orderId]);
            } elseif ($type === '2') {
                $items = $db->fetchAllAssociative(
                    'SELECT product_code, qty, item_condition FROM return_items WHERE order_id = ?',
                    [$orderId]
                );

                foreach ($items as $item) {
                    if ((string) $item['item_condition'] === '1') {
                        $this->takeBack((string) $item['product_code'], $outletId, (float) $item['qty']);
                    }
                }

                $count = \count($items);

                $db->delete('return_items', ['order_id' => $orderId]);
            }

            $db->delete('orders', ['id' => $orderId]);

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();

            throw $e;
        }

        return ['type' => $type, 'items' => $count];
    }

    /**
     * Save an edited sale — port of `Pos::updateSale()`.
     *
     * Same order of work as the legacy: give the old lines' stock back, replace
     * the item rows, recompute the totals (keeping the original discount), settle
     * the difference on a paid sale, then write one `sale_edits` audit row.
     *
     * @param array<int,array{code?:string,price?:float|int|string,qty?:float|int|string}> $items
     * @return array{order_id:int,grand_total:float,paid_amt:float,difference:float,settle_mode:string}
     */
    public function updateSale(int $orderId, array $items, string $settleMode, int $settleMethodId, int $userId): array
    {
        $order = $this->order($orderId);

        if ($order === null) {
            throw new SaleRefused('That sale no longer exists.', 'order', 404);
        }

        $clean = [];
        foreach ($items as $line) {
            $code = trim((string) ($line['code'] ?? ''));
            $price = (float) ($line['price'] ?? 0);
            $qty = (float) ($line['qty'] ?? 0);

            if ($code === '' || $qty <= 0) {
                continue;
            }

            $clean[] = ['code' => $code, 'price' => max(0.0, $price), 'qty' => $qty];
        }

        if ($clean === []) {
            throw new SaleRefused('A sale must keep at least one item.', 'items', 422);
        }

        $db = $this->db();
        $outletId = (int) $order['outlet_id'];
        $now = date('Y-m-d H:i:s');
        $wasPaid = (string) ($order['vt_status'] ?? '') === '1';
        $oldPaid = (float) ($order['paid_amt'] ?? 0);
        $oldGrand = (float) ($order['grandtotal'] ?? 0);

        $before = [];
        foreach ($this->editItems($orderId) as $it) {
            $before[] = [
                'product_code' => (string) $it['product_code'],
                'product_name' => (string) $it['product_name'],
                'price' => (float) $it['price'],
                'qty' => (float) $it['qty'],
            ];
        }

        $db->beginTransaction();

        try {
            // 1) Reverse the stock of the existing items.
            foreach ($before as $it) {
                if ($it['qty'] <= 0) {
                    continue;
                }

                $this->addBack($it['product_code'], $outletId, $it['qty']);
                $this->updateDailyCount(
                    $it['product_code'],
                    $now,
                    $this->inventoryTotal($it['product_code'], $outletId)
                );
            }

            // 2) Replace the item rows and deduct the edited stock.
            $db->delete('order_items', ['order_id' => $orderId]);

            $gross = 0.0;
            $totalQty = 0.0;
            $after = [];

            foreach ($clean as $line) {
                $product = $this->product($line['code']);
                $name = (string) ($product['name'] ?? '');
                $category = (string) ($product['category'] ?? '0');
                $cost = (float) ($product['cost'] ?? 0);

                $db->insert('order_items', [
                    'order_id' => $orderId,
                    'product_code' => $line['code'],
                    'product_name' => $name,
                    'product_category' => $category,
                    'cost' => $cost,
                    'price' => $line['price'],
                    'qty' => $line['qty'],
                    'created_user_id' => $userId,
                    'created_datetime' => $now,
                    'updated_user_id' => '0',
                    'updated_datetime' => '0000-00-00 00:00:00',
                    'status' => '1',
                ]);

                $after[] = [
                    'product_code' => $line['code'],
                    'product_name' => $name,
                    'price' => $line['price'],
                    'qty' => $line['qty'],
                ];

                $gross += $line['price'] * $line['qty'];
                $totalQty += $line['qty'];

                $this->takeBack($line['code'], $outletId, $line['qty']);
                $this->updateDailyCount(
                    $line['code'],
                    $now,
                    $this->inventoryTotal($line['code'], $outletId)
                );
            }

            // 3) Recompute totals; keep the discount the sale already carried.
            $pct = trim((string) ($order['discount_percentage'] ?? ''));
            $discount = 0.0;

            if ($pct !== '' && $pct !== '0' && (float) $pct > 0) {
                $discount = $gross * ((float) $pct / 100);
            } elseif ((float) ($order['discount_total'] ?? 0) > 0) {
                $discount = min((float) $order['discount_total'], $gross);
            }

            $taxPercent = (float) $this->setting->get('tax', 0);
            $taxable = round($gross - $discount, 2);
            $discount = round($discount, 2);
            $taxTotal = round($taxable * ($taxPercent / 100), 2);
            $grandTotal = round($taxable + $taxTotal, 2);

            // 4) Settle the difference on a paid sale (same table as Pos::updateSale).
            $difference = round($grandTotal - $oldGrand, 2);
            $paidAmt = $oldPaid;
            $settleNote = '';
            $settleSaved = '';

            if ($wasPaid && $difference > 0) {
                if ($settleMode === 'collect') {
                    $methodName = $this->paymentMethodName((string) $settleMethodId);
                    $paidAmt = round($oldPaid + $difference, 2);
                    $db->insert('order_payments', [
                        'order_id' => $orderId,
                        'payment_method_id' => $settleMethodId,
                        'payment_method_name' => $methodName,
                        'payment_amount' => $difference,
                        'number' => '',
                        'created_user_id' => $userId,
                        'created_datetime' => $now,
                        'updated_user_id' => '0',
                        'updated_datetime' => '0000-00-00 00:00:00',
                        'status' => '1',
                    ]);
                    $settleNote = 'Diff collected (' . $methodName . ')';
                    $settleSaved = 'collect';
                } else {
                    $settleNote = 'Diff added to customer balance';
                    $settleSaved = 'account';
                }
            } elseif ($wasPaid && $difference < 0) {
                if ($settleMode === 'refund') {
                    // The refund cannot return more than was actually paid.
                    $paidAmt = max(0.0, round($oldPaid + $difference, 2));
                    $settleNote = 'Diff refunded to customer';
                    $settleSaved = 'refund';
                } else {
                    $settleNote = 'Diff kept as customer credit';
                    $settleSaved = 'credit';
                }
            } elseif (!$wasPaid && $difference != 0.0) {
                $settleNote = 'Unpaid sale; balance adjusted by edit';
                $settleSaved = 'account';
            }

            $vtStatus = $paidAmt >= round($grandTotal, 2) ? '1' : '0';

            // The walk-in account may never carry a balance, so an edit that
            // would leave one is refused — the refusal rolls the stock back.
            if ($vtStatus === '0' && $this->setting->isWalkIn((int) $order['customer_id'])) {
                throw new SaleRefused(
                    'The walk-in account cannot carry a balance. Collect the difference, or choose the customer.',
                    'settle'
                );
            }


            // 5) Write the edited order.
            $db->update('orders', [
                'subtotal' => $taxable,
                'discount_total' => $discount,
                'tax' => $taxTotal,
                'grandtotal' => $grandTotal,
                'total_items' => $totalQty,
                'paid_amt' => $paidAmt,
                'vt_status' => $vtStatus,
                'updated_user_id' => $userId,
                'updated_datetime' => $now,
            ], ['id' => $orderId]);

            // 6) Audit log.
            if ($this->columnExists('sale_edits', 'id')) {
                $note = 'Sale edited from POS';

                if ($difference != 0.0) {
                    $note .= ' | Diff: ' . number_format($difference, 2, '.', '');
                }

                if ($settleNote !== '') {
                    $note .= ' | ' . $settleNote;
                }

                $row = [
                    'order_id' => $orderId,
                    'edited_user_id' => $userId,
                    'edited_datetime' => $now,
                    'old_grandtotal' => $oldGrand,
                    'new_grandtotal' => $grandTotal,
                    'before_json' => json_encode($before),
                    'after_json' => json_encode($after),
                    'note' => substr($note, 0, 255),
                ];

                if ($this->columnExists('sale_edits', 'settle_mode')) {
                    $row['settle_mode'] = $settleSaved !== '' ? $settleSaved : null;
                }

                $db->insert('sale_edits', $row);
            }

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }

            throw $e;
        }

        return [
            'order_id' => $orderId,
            'grand_total' => $grandTotal,
            'paid_amt' => $paidAmt,
            'difference' => $difference,
            'settle_mode' => $settleSaved,
        ];
    }

    /** Put quantities back on the shelf, oldest inventory row first. */
    private function addBack(string $code, int $outletId, float $qty): void
    {
        $row = $this->db()->fetchAssociative(
            'SELECT id, qty FROM inventory WHERE product_code = ? AND outlet_id = ? ORDER BY id ASC LIMIT 1',
            [$code, $outletId]
        );

        if ($row === false) {
            // No row at all: create one that is NOT NULL-complete (the legacy insert
            // named only three columns here and failed with error 1364).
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

    /** Take quantities back off the shelf, draining the oldest rows first. */
    private function takeBack(string $code, int $outletId, float $qty): void
    {
        $remaining = $qty;

        $rows = $this->db()->fetchAllAssociative(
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

            $this->db()->update('inventory', ['qty' => $current - $take], ['id' => (int) $row['id']]);

            $remaining -= $take;
        }
    }

    public function store(Sale $sale, array $ctx): int
    {
        $customerId = (string) $ctx['customer_id'];
        $customer = $this->customer($customerId);

        if ($customer === null) {
            throw new SaleRefused('Choose a customer before taking payment.', 'customer');
        }

        $outletId = (int) $ctx['outlet'];
        $outlet = $this->outlet($outletId);
        $userId = (int) $ctx['user_id'];
        $now = (string) $ctx['datetime'];

        // ── The two floors and the credit rule, checked BEFORE anything is written ──
        $costs = $this->costsFor($sale);

        $belowCost = $sale->firstLineBelowCost($costs);
        if ($belowCost !== null) {
            throw new SaleRefused(sprintf(
                'This price is below the purchase price: %s (cost %s).',
                $belowCost['name'],
                number_format($belowCost['cost'], 2)
            ), 'price');
        }

        $discountFloor = $sale->discountBelowCost($costs);
        if ($discountFloor !== null) {
            throw new SaleRefused(sprintf(
                'That discount would sell below cost. The most this basket can take off is %s.',
                number_format($discountFloor['max'], 2)
            ), 'discount');
        }

        $sale->assertInternallyConsistent();

        $walkInId = $this->setting->defaultCustomerId();

        // Credit needs an account the shop can chase: the walk-in account has no file
        // and nobody to call, so a balance parked on it could never be tracked.
        if ($sale->isDebit() && ($customerId === (string) $walkInId || (int) $customerId === 0)) {
            throw new SaleRefused(
                'A credit sale needs a customer account. Pick the customer, or take payment now.',
                'paid_by'
            );
        }

        // Credit may only pay for what this sale is worth; the rest stays on the account.
        $availableCredit = $this->ledger->availableCredit((int) $customerId);
        $depositUsed = $sale->cappedDeposit($availableCredit);

        // Debit (method 6) is credit, not money: an amount typed against it is not a
        // tender and must never shrink the customer's debt. Only real tenders —
        // POS, bank transfer, the deposit and cash on any other method — count.
        $tendered = $sale->isDebit() ? 0.0 : $sale->paidCash;

        $allPaid = round($tendered + $sale->paidPos + $sale->paidBank + $depositUsed, 2);
        $vtStatus = $allPaid >= $sale->payable() ? '1' : '0';
        $unpaidAfter = max(0.0, round($sale->payable() - $allPaid, 2));

        // THE WALK-IN ACCOUNT CARRIES NO BALANCE. It is a counter name, not a
        // person: a debt parked on it can never be chased, and a deposit against
        // it is money nobody owes. So a walk-in sale is paid in full at the
        // counter — short of the total is refused here, not carried.
        if ($walkInId > 0 && (int) $customerId === $walkInId && $unpaidAfter > 0.0) {
            throw new SaleRefused(
                'The walk-in account cannot carry a balance. Take the full payment, or choose the customer.',
                'paid'
            );
        }
        $payName = $this->paymentMethodName($sale->paidBy);

        // The name printed on the receipt: what the cashier typed, else the customer's
        // own name (so an anonymous sale is never filed blank).
        $receiptName = $sale->walkInName !== '' ? $sale->walkInName : (string) $customer['fullname'];

        $this->db()->beginTransaction();

        try {
            $this->db()->insert('orders', [
                'customer_id' => $customerId,
                'fullname' => mb_substr($receiptName, 0, 100),
                'current_balance' => '',
                'customer_name' => $receiptName,
                'customer_email' => (string) ($customer['email'] ?? ''),
                'customer_mobile' => (string) ($customer['mobile'] ?? ''),
                'ordered_datetime' => $now,
                'outlet_id' => $outletId,
                'outlet_name' => (string) ($outlet['name'] ?? ''),
                'outlet_address' => (string) ($outlet['address'] ?? ''),
                'outlet_contact' => (string) ($outlet['contact_number'] ?? ''),
                'outlet_receipt_footer' => (string) ($outlet['receipt_footer'] ?? ''),
                'gift_card' => (string) $ctx['card_number'],
                'subtotal' => $sale->subTotal,
                'discount_total' => $sale->discountAmount(),
                'discount_percentage' => $sale->isPercentageDiscount() ? $sale->discountRaw : '',
                'tax' => $sale->tax,
                'grandtotal' => $sale->payable(),
                'total_items' => $sale->totalQty,
                'payment_method' => $sale->paidBy,
                'payment_method_name' => $payName,
                'cheque_number' => (string) $ctx['cheque'],
                'paid_amt' => $allPaid,
                // DOUBLE column: '' is rejected by MySQL (1366), so an omitted
                // change is written as 0.0 rather than as empty text.
                'return_change' => (float) ($sale->returnChange === '' ? 0 : $sale->returnChange),
                'created_user_id' => $userId,
                'created_datetime' => $now,
                'updated_user_id' => '0',
                'updated_datetime' => '0000-00-00 00:00:00',
                'vt_status' => $vtStatus,
                'status' => '1',
                'refund_status' => '0',
                'remark' => '',
                'card_number' => (string) $ctx['addi_card_number'],
            ]);

            $orderId = (int) $this->db()->lastInsertId();

            // ── Tender rows: one per method that actually moved money ──
            $payNumber = '';
            if (\in_array($sale->paidBy, ['3', '4'], true)) {
                $payNumber = (string) $ctx['addi_card_number'];
            } elseif ($sale->paidBy === '5') {
                $payNumber = (string) $ctx['cheque'];
            } elseif ($sale->paidBy === '7') {
                $payNumber = (string) $ctx['card_number'];
            }

            $tenders = [
                [$sale->paidBy, $payName, $tendered, $payNumber],
                ['10', 'POS', $sale->paidPos, $payNumber],
                ['8', 'BANK TRANSFER', $sale->paidBank, $payNumber],
                ['99', 'DEPOSIT', $depositUsed, ''],
            ];

            foreach ($tenders as [$methodId, $methodName, $amount, $number]) {
                if ((float) $amount <= 0) {
                    continue;
                }

                $this->db()->insert('order_payments', [
                    'order_id' => $orderId,
                    'payment_method_id' => $methodId,
                    'payment_method_name' => $methodName,
                    'payment_amount' => (float) $amount,
                    'unpaid_amt' => $unpaidAfter,
                    'number' => $number,
                    'created_user_id' => $userId,
                    'created_datetime' => $now,
                    'updated_user_id' => '0',
                    'updated_datetime' => '0000-00-00 00:00:00',
                    'status' => '1',
                ]);
            }

            if ($depositUsed > 0) {
                // Through the funnel: this records the customer's legacy balance on
                // their first deposit and stores the outstanding the row produced.
                $this->ledger->post([
                    'customer_id' => (int) $customerId,
                    'entry_type' => 'debit',
                    'amount' => $depositUsed,
                    'payment_method_id' => '99',
                    'payment_method_name' => 'DEPOSIT',
                    'reference_id' => 'SALE-' . $orderId,
                    'note' => 'Deposit used for sale #' . $orderId,
                    'created_user_id' => $userId,
                    'created_datetime' => $now,
                ]);
            }

            // Freeze this sale's receipt figure (the outstanding the sale produced).
            $this->db()->update(
                'orders',
                ['current_balance' => $this->ledger->balance((int) $customerId)],
                ['id' => $orderId]
            );

            // ── Items and stock ──
            foreach ($sale->lines as $line) {
                $product = $this->product($line['code']);
                $name = $product['name'] ?? '';
                $category = $product['category'] ?? '0';
                $cost = $product['cost'] ?? 0.0;

                // A product deleted after the bill was held still has its line in
                // suspend_items — that is where the name and cost come from.
                if ($product === null && (int) $ctx['suspend_id'] > 0) {
                    try {
                        $held = $this->db()->fetchAssociative(
                            'SELECT product_name, product_category, product_cost FROM suspend_items'
                            . ' WHERE suspend_id = ? AND product_code = ? LIMIT 1',
                            [(int) $ctx['suspend_id'], $line['code']]
                        );
                    } catch (\Throwable) {
                        $held = false;
                    }

                    if (\is_array($held)) {
                        $name = (string) $held['product_name'];
                        $category = (string) $held['product_category'];
                        $cost = (float) $held['product_cost'];
                    }
                }

                $item = [
                    'order_id' => $orderId,
                    'product_code' => $line['code'],
                    'product_name' => $name,
                    'product_category' => $category === '' ? '0' : $category,
                    'cost' => $cost,
                    'price' => $line['price'],
                    'qty' => $line['qty'],
                    'created_user_id' => $userId,
                    'created_datetime' => $now,
                    'updated_user_id' => '0',
                    'updated_datetime' => '0000-00-00 00:00:00',
                    'status' => '1',
                ];

                if ($this->columnExists('order_items', 'set_code')) {
                    $item['set_code'] = $line['set'] !== '' ? $line['set'] : null;
                }

                $this->db()->insert('order_items', $item);

                $this->deductStock($line['code'], $outletId, $line['qty']);
                $this->updateDailyCount($line['code'], $now, $this->inventoryTotal($line['code'], $outletId));
            }

            if ((int) $ctx['suspend_id'] > 0) {
                $this->db()->update('suspend', [
                    'updated_user_id' => $userId,
                    'updated_datetime' => $now,
                    'status' => '1',
                ], ['id' => (int) $ctx['suspend_id']]);
            }

            if ((string) $ctx['card_number'] !== '') {
                try {
                    $giftId = $this->db()->fetchOne(
                        'SELECT id FROM gift_card WHERE card_number = ? LIMIT 1',
                        [(string) $ctx['card_number']]
                    );

                    if ($giftId !== false && $giftId !== null) {
                        $this->db()->update('gift_card', [
                            'status' => '1',
                            'updated_user_id' => $userId,
                            'updated_datetime' => $now,
                        ], ['id' => (int) $giftId]);
                    }
                } catch (\Throwable) {
                    // A gift-card table that is not there cannot block a paid sale.
                }
            }

            $this->db()->commit();

            return $orderId;
        } catch (\Throwable $e) {
            if ($this->db()->isTransactionActive()) {
                $this->db()->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Deduct stock oldest-row-first, spilling into the next row when needed.
     * A shortfall stays on the oldest row as a negative quantity — the till still
     * sells (port of `Pos::_inventory_deduct()`).
     */
    private function deductStock(string $code, int $outletId, float $qty): void
    {
        $remaining = (float) $qty;

        if ($remaining <= 0) {
            return;
        }

        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT id, qty FROM inventory WHERE product_code = ? AND outlet_id = ? ORDER BY id ASC',
                [$code, $outletId]
            );
        } catch (\Throwable) {
            return;
        }

        if ($rows === []) {
            return;
        }

        foreach ($rows as $row) {
            if ($remaining <= 0) {
                break;
            }

            $have = (float) $row['qty'];

            if ($have <= 0) {
                continue;
            }

            $take = min($have, $remaining);
            $this->db()->update('inventory', ['qty' => $have - $take], ['id' => (int) $row['id']]);
            $remaining -= $take;
        }

        if ($remaining > 0) {
            $this->db()->executeStatement(
                'UPDATE inventory SET qty = qty - ? WHERE id = ?',
                [$remaining, (int) $rows[0]['id']]
            );
        }
    }

    /** Port of `Constant_model::update_daily_count()`: one row per product per day. */
    private function updateDailyCount(string $code, string $datetime, float $qty): void
    {
        try {
            $existing = $this->db()->fetchAssociative(
                'SELECT id FROM daily_inventory WHERE product_id = ? AND count_date = ? LIMIT 1',
                [$code, $datetime]
            );

            if (\is_array($existing)) {
                $this->db()->update(
                    'daily_inventory',
                    ['quantity' => $qty],
                    ['id' => (int) $existing['id']]
                );

                return;
            }

            $this->db()->insert('daily_inventory', [
                'product_id' => $code,
                'count_date' => $datetime,
                'quantity' => $qty,
            ]);
        } catch (\Throwable) {
            // The daily report is a convenience, never a reason to fail a paid sale.
        }
    }

    /**
     * Does this install's table have that column?
     *
     * Asked of INFORMATION_SCHEMA, not of the schema manager: `listTableColumns()`
     * failed here in a way that answered "no" instead of raising, so `set_code` was
     * silently dropped from every sold line while the till showed the set. A cheap
     * question deserves a cheap, honest answer — and the result is cached per
     * request, because this is called once per item column.
     */
    private function columnExists(string $table, string $column): bool
    {
        $key = strtolower($table . '.' . $column);

        if (isset(self::$columnCache[$key])) {
            return self::$columnCache[$key];
        }

        try {
            $found = (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            ) > 0;
        } catch (\Throwable) {
            $found = false;
        }

        return self::$columnCache[$key] = $found;
    }
}
