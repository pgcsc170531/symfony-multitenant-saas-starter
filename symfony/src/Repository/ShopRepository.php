<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\ShopAccess;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F6.1 — Customer storefront: data access.
 *
 * Ported from `application/models/Shop_model.php` and the `shop_*` helpers of
 * `application/helpers/shop_helper.php`. The queries, the price rule and the
 * checkout arithmetic are kept VERBATIM — an order placed online must be the
 * same order the till would have written.
 *
 * Tenancy comes from TenantContext only; no database is ever named here.
 */
final class ShopRepository
{
    /** @var array<string,bool> */
    private static array $schema = [];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SettingRepository $setting,
        private readonly CustomerRepository $customers,
    ) {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    public function tableExists(string $table): bool
    {
        $key = 'table:' . strtolower($table);

        if (isset(self::$schema[$key])) {
            return self::$schema[$key];
        }

        try {
            $found = (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table]
            ) > 0;
        } catch (\Throwable) {
            $found = false;
        }

        return self::$schema[$key] = $found;
    }

    public function columnExists(string $table, string $column): bool
    {
        $key = 'column:' . strtolower($table . '.' . $column);

        if (isset(self::$schema[$key])) {
            return self::$schema[$key];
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

        return self::$schema[$key] = $found;
    }

    /* ------------------------------------------------------------------ settings */

    /** `shop_enabled()`: the column guard matters on older installs. */
    public function enabled(): bool
    {
        return $this->setting->has('ecommerce_enabled')
            && (int) $this->setting->get('ecommerce_enabled', 0) === 1;
    }

    /** `shop_online_outlet_id()`: the chosen outlet, else the first active one. */
    public function onlineOutletId(): int
    {
        $id = (int) $this->setting->get('ecommerce_outlet_id', 0);

        if ($id > 0) {
            return $id;
        }

        try {
            $fallback = $this->db()->fetchOne("SELECT id FROM outlets WHERE status = '1' ORDER BY id ASC LIMIT 1");
        } catch (\Throwable) {
            $fallback = false;
        }

        return $fallback === false ? 0 : (int) $fallback;
    }

    /** @return array{id:int,name:string}|null */
    public function onlineOutlet(): ?array
    {
        $id = $this->onlineOutletId();

        if ($id <= 0) {
            return null;
        }

        try {
            $row = $this->db()->fetchAssociative('SELECT id, name FROM outlets WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : ['id' => (int) $row['id'], 'name' => (string) $row['name']];
    }

    /** `shop_low_stock_threshold()` */
    public function lowStockThreshold(): int
    {
        $threshold = (int) $this->setting->get('ecommerce_low_stock_threshold', 5);

        return $threshold > 0 ? $threshold : 5;
    }

    /** `shop_checkout_policy()` */
    public function checkoutPolicy(): string
    {
        return (string) $this->setting->get('ecommerce_checkout_stock_policy', 'block') === 'allow_backorder'
            ? 'allow_backorder'
            : 'block';
    }

    /**
     * Product photos. ON by default — a storefront without photos is a list of
     * text; the owner only stores `0` when they deliberately want text cards.
     */
    public function showImages(): bool
    {
        return (string) $this->setting->get('ecommerce_show_images', '1') !== '0';
    }

    /**
     * Can a brand-new customer create their account from the storefront and
     * order straight away? ON by default: waiting for the shop to issue a PIN
     * is the single biggest friction in the checkout. The owner can require
     * approval (OFF) and the legacy request -> activate flow takes over.
     */
    public function openSignup(): bool
    {
        return (string) $this->setting->get('ecommerce_open_signup', '1') !== '0';
    }

    /** Are prices visible to a visitor who is not signed in? */
    public function showPrices(): bool
    {
        return (string) $this->setting->get('ecommerce_show_prices', '1') !== '0';
    }

    /** Storefront-wide promo percentage (0 = off), clamped to 0..90. */
    public function discountPercent(): float
    {
        $pct = (float) $this->setting->get('ecommerce_discount_percent', 0);

        return max(0.0, min(90.0, $pct));
    }

    /** `shop_customer_price_mode()`: a per-customer override, else the site mode. */
    public function priceMode(?int $customerId = null): string
    {
        if ($customerId !== null && $customerId > 0 && $this->columnExists('customers', 'shop_price_mode')) {
            try {
                $mode = (string) $this->db()->fetchOne('SELECT shop_price_mode FROM customers WHERE id = ?', [$customerId]);
            } catch (\Throwable) {
                $mode = '';
            }

            if ($mode === 'wholesale') {
                return 'wholesale';
            }
        }

        return (string) $this->setting->get('ecommerce_price_mode', 'retail') === 'wholesale' ? 'wholesale' : 'retail';
    }

    /**
     * `shop_selling_price()`: retail unless wholesale mode has a wholesale
     * price — then the storefront-wide promo percentage, when the owner set one.
     */
    public function priceFor(array $product, ?int $customerId = null): float
    {
        $base = (float) ($product['retail_price'] ?? 0);

        if ($this->priceMode($customerId) === 'wholesale'
            && isset($product['wholesale_price'])
            && (float) $product['wholesale_price'] > 0) {
            $base = (float) $product['wholesale_price'];
        }

        $pct = $this->discountPercent();

        return $pct > 0 ? round($base * (1 - $pct / 100), 2) : $base;
    }

    /** `shop_currency_symbol()`: the configured symbol (the legacy `currency` column). */
    public function currency(): string
    {
        return (string) $this->setting->currencySymbol((string) $this->setting->get('currency', ''));
    }

    /** `shop_payment_whatsapp()`: digits and a leading +, empty when not set. */
    public function whatsapp(): string
    {
        $raw = trim((string) $this->setting->get('payment_whatsapp_number', ''));

        return (string) preg_replace('/[^\d+]/', '', $raw);
    }

    /**
     * `shop_payment_bank_details()`
     *
     * @return array{bank_name:string,account_name:string,account_number:string}
     */
    public function bank(): array
    {
        return [
            'bank_name' => (string) $this->setting->get('payment_bank_name', ''),
            'account_name' => (string) $this->setting->get('payment_account_name', ''),
            'account_number' => (string) $this->setting->get('payment_account_number', ''),
        ];
    }

    /** `shop_payment_has_bank()` */
    public function hasBank(): bool
    {
        $bank = $this->bank();

        return $bank['bank_name'] !== '' || $bank['account_name'] !== '' || $bank['account_number'] !== '';
    }

    /** @return array{title:string,message:string} */
    public function welcome(): array
    {
        return [
            'title' => trim((string) $this->setting->get('ecommerce_welcome_title', '')),
            'message' => trim((string) $this->setting->get('ecommerce_welcome_message', '')),
        ];
    }

    /* ------------------------------------------------------------------- catalog */

    /** @return array<int,array{id:int,name:string}> */
    public function categories(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative("SELECT id, name FROM category WHERE status = '1' ORDER BY name ASC");
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']], $rows);
    }

    public function stockQty(string $code, int $outletId): float
    {
        try {
            $qty = $this->db()->fetchOne(
                'SELECT COALESCE(SUM(qty), 0) FROM inventory WHERE product_code = ? AND outlet_id = ?',
                [$code, $outletId]
            );
        } catch (\Throwable) {
            return 0.0;
        }

        return (float) $qty;
    }

    /** `availability()`: the three words the storefront prints. */
    public function availability(float $qty, ?int $threshold = null): string
    {
        $threshold ??= $this->lowStockThreshold();

        if ($qty <= 0) {
            return 'out_of_stock';
        }

        if ($qty <= $threshold) {
            return 'only_a_few';
        }

        return 'available';
    }

    /**
     * `catalog()` — the grid: active products with the stock at the online
     * outlet and the price THIS customer sees.
     *
     * @return array<int,array<string,mixed>>
     */
    public function catalog(string $search, int $category, int $limit, int $offset, ?int $customerId): array
    {
        $where = '';
        $params = [];

        if ($category > 0) {
            $where .= ' AND p.category = ?';
            $params[] = $category;
        }

        if ($search !== '') {
            $where .= ' AND (p.name LIKE ? OR p.code LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
        }

        return $this->decorate($this->catalogRows($where, $params, $limit, $offset), $customerId, true);
    }

    public function catalogCount(string $search, int $category): int
    {
        $sql = "SELECT COUNT(*) FROM products WHERE status = '1'";
        $params = [];

        if ($category > 0) {
            $sql .= ' AND category = ?';
            $params[] = $category;
        }

        if ($search !== '') {
            $sql .= ' AND (name LIKE ? OR code LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
        }

        try {
            return (int) $this->db()->fetchOne($sql, $params);
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * `best_sellers()` — what sold in the last 90 days, at this outlet.
     *
     * @return array<int,array<string,mixed>>
     */
    public function bestSellers(int $limit, ?int $customerId): array
    {
        $outletId = $this->onlineOutletId();
        $since = date('Y-m-d H:i:s', time() - (90 * 86400));

        try {
            $rows = $this->db()->fetchAllAssociative(
                "SELECT p.id, p.code, p.name, p.thumbnail, p.retail_price, p.wholesale_price,
                        COALESCE(SUM(oi.qty), 0) AS sold_qty
                 FROM order_items oi
                 JOIN products p ON p.code = oi.product_code
                 WHERE oi.status = '1' AND oi.created_datetime >= ? AND p.status = '1'
                 GROUP BY p.id, p.code, p.name, p.thumbnail, p.retail_price, p.wholesale_price
                 ORDER BY sold_qty DESC
                 LIMIT " . max(1, $limit),
                [$since]
            );
        } catch (\Throwable) {
            return [];
        }

        $rows = $this->decorate($rows, $customerId, false);

        foreach ($rows as &$row) {
            $row['stock_qty'] = $this->stockQty((string) $row['code'], $outletId);
            $row['availability'] = $this->availability((float) $row['stock_qty']);
        }
        unset($row);

        return $rows;
    }

    /**
     * Add `selling_price` + `availability` (and stock, when the query did not).
     *
     * @param  array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private function decorate(array $rows, ?int $customerId, bool $hasStock): array
    {
        $threshold = $this->lowStockThreshold();
        $outletId = $hasStock ? 0 : $this->onlineOutletId();

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['selling_price'] = $this->priceFor($row, $customerId);

            if ($hasStock) {
                $row['stock_qty'] = (float) $row['stock_qty'];
                $row['availability'] = $this->availability($row['stock_qty'], $threshold);
            } elseif (!isset($row['availability'])) {
                $row['stock_qty'] = $this->stockQty((string) $row['code'], $outletId);
                $row['availability'] = $this->availability((float) $row['stock_qty'], $threshold);
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * The leanest read the live poller can make: one order, the columns the
     * pills and the track need — no items, no payments.
     *
     * @return array<string,mixed>|null
     */
    public function orderState(int $id): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                'SELECT id, order_number, customer_id, status, payment_status, fulfillment, created_datetime, updated_datetime
                 FROM shop_orders WHERE id = ? LIMIT 1',
                [$id]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /** Unread notifications for a customer — one COUNT instead of the rows. */
    public function unreadNotificationCount(int $customerId): int
    {
        if (!$this->tableExists('shop_notifications')) {
            return 0;
        }

        try {
            return (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM shop_notifications WHERE customer_id = ? AND read_at IS NULL',
                [$customerId]
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    /** `product()`: an ACTIVE product only — a retired product cannot be ordered. */
    public function product(int $id): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                "SELECT id, code, name, thumbnail, retail_price, wholesale_price, category
                 FROM products WHERE id = ? AND status = '1' LIMIT 1",
                [$id]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /**
     * One product as its own page wants it: the card's fields plus the category
     * name and this outlet's stock.
     */
    public function productDetail(int $id, ?int $customerId): ?array
    {
        $rows = array_slice($this->catalogRows(' AND p.id = ?', [$id], 1, 0), 0, 1);

        return $rows === [] ? null : $this->decorate($rows, $customerId, true)[0];
    }

    /**
     * More from the same shelf (the product page's “more like this”).
     *
     * @return array<int,array<string,mixed>>
     */
    public function related(int $categoryId, int $excludeId, int $limit, ?int $customerId): array
    {
        if ($categoryId <= 0) {
            return [];
        }

        $rows = $this->catalogRows(' AND p.category = ? AND p.id <> ?', [$categoryId, $excludeId], $limit, 0);

        return $this->decorate($rows, $customerId, true);
    }

    /**
     * The catalogue SELECT the grid, the product page and “more like this” share
     * — one stock join, so the three can never disagree about availability.
     *
     * @param  array<int,mixed> $params
     * @return array<int,array<string,mixed>>
     */
    private function catalogRows(string $whereSql, array $params, int $limit, int $offset): array
    {
        $sql = "SELECT p.id, p.code, p.name, p.thumbnail, p.retail_price, p.wholesale_price, p.category,
                       c.name AS category_name, COALESCE(i.qty, 0) AS stock_qty
                FROM products p
                LEFT JOIN category c ON c.id = p.category
                LEFT JOIN (
                    SELECT product_code, SUM(qty) AS qty FROM inventory
                    WHERE outlet_id = ? GROUP BY product_code
                ) i ON i.product_code = p.code
                WHERE p.status = '1'" . $whereSql . '
                ORDER BY p.name ASC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);

        try {
            return $this->db()->fetchAllAssociative($sql, array_merge([$this->onlineOutletId()], $params));
        } catch (\Throwable) {
            return [];
        }
    }

    /* ----------------------------------------------------------------- customers */

    public function customer(int $id): ?array
    {
        try {
            $row = $this->db()->fetchAssociative('SELECT * FROM customers WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /** `get_customer_by_mobile()`: match on the last 10 digits, newest first. */
    public function customerByMobile(string $mobile): ?array
    {
        $normalized = ShopAccess::normalizePhone($mobile);

        if ($normalized === '') {
            return null;
        }

        try {
            $row = $this->db()->fetchAssociative(
                'SELECT * FROM customers WHERE mobile LIKE ? ORDER BY id DESC LIMIT 1',
                ['%' . $normalized]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /** `customer_outstanding()`: the one balance rule, through CustomerRepository. */
    public function outstanding(int $customerId): float
    {
        return (float) ($this->customers->totalsOne($customerId)['balance'] ?? 0.0);
    }

    public function recentPurchases(int $customerId, int $limit = 5): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                "SELECT id, grandtotal, created_datetime, paid_amt, vt_status
                 FROM orders WHERE customer_id = ? AND status = '1' ORDER BY id DESC LIMIT " . max(1, $limit),
                [$customerId]
            );
        } catch (\Throwable) {
            return [];
        }

        foreach ($rows as &$row) {
            try {
                $row['item_count'] = (int) $this->db()->fetchOne(
                    'SELECT COALESCE(SUM(qty), 0) FROM order_items WHERE order_id = ?',
                    [$row['id']]
                );
            } catch (\Throwable) {
                $row['item_count'] = 0;
            }
        }
        unset($row);

        return $rows;
    }

    public function customerOrders(int $customerId, int $limit = 30): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT * FROM shop_orders WHERE customer_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit),
                [$customerId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /* -------------------------------------------------------------- notifications */

    public function notifications(int $customerId, int $limit = 30): array
    {
        if (!$this->tableExists('shop_notifications')) {
            return [];
        }

        try {
            return $this->db()->fetchAllAssociative(
                'SELECT * FROM shop_notifications WHERE customer_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit),
                [$customerId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    public function markNotificationsRead(int $customerId): void
    {
        if (!$this->tableExists('shop_notifications')) {
            return;
        }

        try {
            $this->db()->executeStatement(
                'UPDATE shop_notifications SET read_at = ? WHERE customer_id = ? AND read_at IS NULL',
                [date('Y-m-d H:i:s'), $customerId]
            );
        } catch (\Throwable) {
            // A missing table never blocks the request.
        }
    }

    public function markNotificationRead(int $customerId, int $notificationId): void
    {
        if (!$this->tableExists('shop_notifications')) {
            return;
        }

        try {
            $this->db()->executeStatement(
                'UPDATE shop_notifications SET read_at = ? WHERE id = ? AND customer_id = ?',
                [date('Y-m-d H:i:s'), $notificationId, $customerId]
            );
        } catch (\Throwable) {
            // ignored — same as the legacy no-op
        }
    }

    /** `shop_notify()` */
    public function notify(int $customerId, int $orderId, string $orderNumber, string $stage, string $message): void
    {
        if (!$this->tableExists('shop_notifications')) {
            return;
        }

        try {
            $this->db()->insert('shop_notifications', [
                'customer_id' => $customerId,
                'order_id' => $orderId,
                'order_number' => $orderNumber,
                'stage' => $stage,
                'message' => $message,
                'read_at' => null,
                'created_datetime' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
            // The order itself must not fail because a bell row could not be written.
        }
    }

    /* -------------------------------------------------------------------- orders */

    public function getOrder(int $id): ?array
    {
        try {
            $order = $this->db()->fetchAssociative('SELECT * FROM shop_orders WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable) {
            return null;
        }

        if ($order === false) {
            return null;
        }

        try {
            $order['items'] = $this->db()->fetchAllAssociative(
                'SELECT * FROM shop_order_items WHERE order_id = ? ORDER BY id ASC',
                [$id]
            );
        } catch (\Throwable) {
            $order['items'] = [];
        }

        try {
            $order['payments'] = $this->db()->fetchAllAssociative(
                'SELECT * FROM shop_order_payments WHERE order_id = ? ORDER BY id ASC',
                [$id]
            );
        } catch (\Throwable) {
            $order['payments'] = [];
        }

        return $order;
    }

    /** `generate_order_number()`: SO-YYYYMMDD-NNNN, counting today's orders. */
    public function generateOrderNumber(): string
    {
        $prefix = 'SO-' . date('Ymd') . '-';

        try {
            $count = (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM shop_orders WHERE order_number LIKE ?',
                [$prefix . '%']
            );
        } catch (\Throwable) {
            $count = 0;
        }

        return $prefix . str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * `create_order()` — the checkout, verbatim.
     *
     * The stock re-check gate is the important part: with the default `block`
     * policy a line whose quantity exceeds what the online outlet holds refuses
     * the WHOLE order and names the lines, so the customer can adjust. With
     * `allow_backorder` the order is written and the line is marked partial /
     * out of stock for the shop admin to see.
     *
     * @param  array<int,mixed> $items product_id / qty pairs from the browser
     * @return array{success:bool,message:string,order_id?:int,order_number?:string,data?:array<string,mixed>}
     */
    public function createOrder(
        int $customerId,
        array $items,
        string $fulfillment,
        string $deliveryAddress,
        string $deliveryCity,
        string $paymentMode,
    ): array {
        $customer = $this->customer($customerId);

        if ($customer === null) {
            return ['success' => false, 'message' => 'shop_msg_customer_missing'];
        }

        if ($items === []) {
            return ['success' => false, 'message' => 'shop_msg_cart_empty'];
        }

        $outletId = $this->onlineOutletId();
        $threshold = $this->lowStockThreshold();
        $policy = $this->checkoutPolicy();

        $lines = [];
        $subtotal = 0.0;
        $blocked = [];

        foreach ($items as $item) {
            $pid = \is_array($item) ? (int) ($item['product_id'] ?? 0) : 0;
            $qty = \is_array($item) ? (int) ($item['qty'] ?? 0) : 0;

            if ($pid <= 0 || $qty <= 0) {
                continue;
            }

            $product = $this->product($pid);

            if ($product === null) {
                return ['success' => false, 'message' => 'shop_msg_product_gone'];
            }

            $price = $this->priceFor($product, $customerId);
            $stock = $this->stockQty((string) $product['code'], $outletId);
            $avail = $this->availability($stock, $threshold);

            $stockStatus = 'available';

            if ($qty > $stock) {
                $stockStatus = $stock <= 0 ? 'out_of_stock' : 'partial';
            }

            if ($policy === 'block' && $stockStatus !== 'available') {
                $blocked[] = [
                    'product_id' => $pid,
                    'name' => (string) $product['name'],
                    'requested' => $qty,
                    'available' => (int) $stock,
                    'availability' => $avail,
                ];
            }

            $lineTotal = round($price * $qty, 2);

            $lines[] = [
                'product_id' => $pid,
                'product_code' => (string) $product['code'],
                'product_name' => (string) $product['name'],
                'price' => $price,
                'qty' => $qty,
                'line_total' => $lineTotal,
                'stock_status' => $stockStatus,
            ];

            $subtotal += $lineTotal;
        }

        if ($lines === []) {
            return ['success' => false, 'message' => 'shop_msg_cart_empty'];
        }

        if ($policy === 'block' && $blocked !== []) {
            return [
                'success' => false,
                'message' => 'shop_msg_items_blocked',
                'data' => ['blocked' => $blocked],
            ];
        }

        // Delivery fee, with the free-delivery threshold applied to the goods
        // subtotal (before the fee), exactly like the legacy checkout.
        $deliveryFee = 0.0;
        $isDelivery = $fulfillment === 'delivery';

        if ($isDelivery) {
            $fee = (float) $this->setting->get('ecommerce_delivery_fee', 0);
            $freeFrom = (float) $this->setting->get('ecommerce_free_delivery_threshold', 0);

            if ($freeFrom > 0 && $subtotal >= $freeFrom) {
                $fee = 0.0;
            }

            $deliveryFee = $fee;
        }

        $subtotal = round($subtotal, 2);
        $grandtotal = round($subtotal + $deliveryFee, 2);
        $orderNumber = $this->generateOrderNumber();
        $now = date('Y-m-d H:i:s');
        $mode = $paymentMode === 'bank_transfer' ? 'bank_transfer' : 'cod';

        $this->db()->insert('shop_orders', [
            'order_number' => $orderNumber,
            'customer_id' => $customerId,
            'customer_name' => (string) $customer['fullname'],
            'customer_mobile' => (string) ($customer['mobile'] ?? ''),
            'subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'grandtotal' => $grandtotal,
            'fulfillment' => $isDelivery ? 'delivery' : 'pickup',
            'pickup_outlet_id' => $isDelivery ? null : $outletId,
            'delivery_address' => $isDelivery ? strip_tags($deliveryAddress) : null,
            'delivery_city' => $isDelivery ? strip_tags($deliveryCity) : null,
            'payment_mode' => $mode,
            'payment_status' => $mode === 'bank_transfer' ? 'pending_confirmation' : 'unpaid',
            'status' => 'pending',
            'created_datetime' => $now,
        ]);

        $orderId = (int) $this->db()->lastInsertId();

        foreach ($lines as $line) {
            $this->db()->insert('shop_order_items', [
                'order_id' => $orderId,
                'product_id' => $line['product_id'],
                'product_code' => $line['product_code'],
                'product_name' => $line['product_name'],
                'price' => $line['price'],
                'qty' => $line['qty'],
                'line_total' => $line['line_total'],
                'stock_status' => $line['stock_status'],
            ]);
        }

        $this->notify(
            $customerId,
            $orderId,
            $orderNumber,
            ShopAccess::STAGE_ORDER_PLACED,
            'Your order ' . $orderNumber . ' has been placed.'
        );

        return [
            'success' => true,
            'message' => 'shop_msg_order_placed',
            'order_id' => $orderId,
            'order_number' => $orderNumber,
        ];
    }

    /** `save_proof()`: the customer's transfer receipt against the order. */
    public function saveProof(int $orderId, int $customerId, string $fileName): array
    {
        $order = $this->getOrder($orderId);

        if ($order === null) {
            return ['success' => false, 'message' => 'shop_msg_order_missing'];
        }

        if ((int) $order['customer_id'] !== $customerId) {
            return ['success' => false, 'message' => 'shop_msg_unauthorized'];
        }

        $this->db()->insert('shop_order_payments', [
            'order_id' => $orderId,
            'payment_method_id' => null,
            'payment_method_name' => 'Bank Transfer',
            'amount' => $order['grandtotal'],
            'proof_file' => $fileName,
            'status' => 'pending_confirmation',
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        $this->db()->executeStatement(
            'UPDATE shop_orders SET payment_status = ? WHERE id = ?',
            ['pending_confirmation', $orderId]
        );

        return ['success' => true, 'message' => 'shop_msg_proof_uploaded'];
    }

    /** `mark_proof_sent()`: the "I sent it on WhatsApp" note on the order page. */
    public function markProofSent(int $orderId, int $customerId): array
    {
        $order = $this->getOrder($orderId);

        if ($order === null) {
            return ['success' => false, 'message' => 'shop_msg_order_missing'];
        }

        if ((int) $order['customer_id'] !== $customerId) {
            return ['success' => false, 'message' => 'shop_msg_unauthorized'];
        }

        if (!$this->columnExists('shop_orders', 'proof_sent_datetime')) {
            return ['success' => false, 'message' => 'shop_msg_not_available'];
        }

        $this->db()->executeStatement(
            'UPDATE shop_orders SET proof_sent_datetime = ? WHERE id = ?',
            [date('Y-m-d H:i:s'), $orderId]
        );

        return ['success' => true, 'message' => 'shop_msg_proof_ack'];
    }

    /* --------------------------------------------------------------------- login */

    /** Failed tries for this number in the last 10 minutes (the 5-try cap). */
    public function recentFailedAttempts(string $normalized): int
    {
        if (!$this->tableExists('shop_login_attempts')) {
            return 0;
        }

        try {
            return (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM shop_login_attempts WHERE mobile_normalized = ? AND attempt_datetime >= ?',
                [$normalized, date('Y-m-d H:i:s', time() - 600)]
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    public function recordAttempt(string $normalized, string $ip): void
    {
        if (!$this->tableExists('shop_login_attempts')) {
            return;
        }

        try {
            $this->db()->insert('shop_login_attempts', [
                'mobile_normalized' => $normalized,
                'ip_address' => substr($ip, 0, 45),
                'attempt_datetime' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
            // ignored
        }
    }

    public function clearAttempts(string $normalized): void
    {
        if (!$this->tableExists('shop_login_attempts')) {
            return;
        }

        try {
            $this->db()->executeStatement('DELETE FROM shop_login_attempts WHERE mobile_normalized = ?', [$normalized]);
        } catch (\Throwable) {
            // ignored
        }
    }

    public function pendingRequestExists(string $normalized): bool
    {
        if (!$this->tableExists('shop_access_requests')) {
            return false;
        }

        try {
            return (int) $this->db()->fetchOne(
                "SELECT COUNT(*) FROM shop_access_requests WHERE mobile_normalized = ? AND status = 'pending'",
                [$normalized]
            ) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    public function createAccessRequest(string $fullname, string $mobile, string $normalized): void
    {
        $this->db()->insert('shop_access_requests', [
            'fullname' => strip_tags($fullname),
            'mobile' => strip_tags($mobile),
            'mobile_normalized' => $normalized,
            'status' => 'pending',
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);
    }

    public function updatePin(int $customerId, string $pin): void
    {
        $this->db()->executeStatement(
            'UPDATE customers SET shop_password_hash = ?, shop_password_is_temp = ? WHERE id = ?',
            [ShopAccess::hashPin($pin), '0', $customerId]
        );
    }

    /**
     * Instant storefront signup: create the customer account and record an
     * already-approved access request, so the shop can see who joined and when.
     * The PIN returned is the one the customer uses on another device.
     *
     * @return array{id:int,fullname:string,mobile:string,pin:string}
     */
    public function registerCustomer(string $fullname, string $mobile, string $pin): array
    {
        $now = date('Y-m-d H:i:s');
        $name = strip_tags($fullname);
        $phone = strip_tags($mobile);

        $row = [
            'fullname' => $name,
            'email' => '',
            'mobile' => $phone,
            'shop_password_hash' => ShopAccess::hashPin($pin),
            'shop_access_status' => 'active',
            'shop_password_is_temp' => '1',
            'created_user_id' => 0,
            'created_datetime' => $now,
            'current_balance' => 0,
        ];

        if ($this->columnExists('customers', 'branch')) {
            $row['branch'] = 0;
        }

        $this->db()->insert('customers', $row);
        $id = (int) $this->db()->lastInsertId();

        if ($this->tableExists('shop_access_requests')) {
            try {
                $this->db()->insert('shop_access_requests', [
                    'fullname' => $name,
                    'mobile' => $phone,
                    'mobile_normalized' => ShopAccess::normalizePhone($phone),
                    'customer_id' => $id,
                    'status' => 'approved',
                    'created_datetime' => $now,
                    'reviewed_datetime' => $now,
                ]);
            } catch (\Throwable) {
                // The account exists either way; the request row is the shop's record.
            }
        }

        return ['id' => $id, 'fullname' => $name, 'mobile' => $phone, 'pin' => $pin];
    }
}