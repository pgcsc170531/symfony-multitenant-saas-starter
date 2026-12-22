<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\ShopAccess;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F6.2 — Store admin: data access.
 *
 * Ported VERBATIM from `application/models/Shopadmin_model.php`: the access
 * requests, the storefront customers, the order screens and — the critical part
 * — the POS mirroring step (`confirm_and_mirror`), which is the ONLY place an
 * online order is written into `orders` / `order_items` / `order_payments` and
 * its stock deducted.
 *
 * Every message a refusal carries is a translation key (`shopadmin_msg_*`), so
 * the controller can answer in the operator's language.
 */
final class ShopadminRepository
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly ShopRepository $shop,
        private readonly LedgerRepository $ledger,
    ) {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /* --------------------------------------------------------- access requests */

    public function accessRequests(string $status = 'all'): array
    {
        try {
            if ($status === 'all') {
                return $this->db()->fetchAllAssociative('SELECT * FROM shop_access_requests ORDER BY id DESC');
            }

            return $this->db()->fetchAllAssociative(
                'SELECT * FROM shop_access_requests WHERE status = ? ORDER BY id DESC',
                [$status]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    public function accessRequest(int $id): ?array
    {
        if (!$this->shop->tableExists('shop_access_requests')) {
            return null;
        }

        try {
            $row = $this->db()->fetchAssociative('SELECT * FROM shop_access_requests WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    public function searchCustomers(string $q): array
    {
        if (trim($q) === '') {
            return [];
        }

        try {
            return $this->db()->fetchAllAssociative(
                'SELECT id, fullname, mobile, email FROM customers WHERE fullname LIKE ? OR mobile LIKE ? ORDER BY id DESC LIMIT 20',
                ['%' . $q . '%', '%' . $q . '%']
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** Issuing a PIN activates the request and (optionally) creates the customer. */
    public function activateAccess(int $requestId, int $customerId, int $userId): array
    {
        if (!$this->shop->tableExists('shop_access_requests')) {
            return ['success' => false, 'message' => 'shopadmin_msg_schema_missing'];
        }

        if (!$this->shop->columnExists('customers', 'shop_password_hash')) {
            return ['success' => false, 'message' => 'shopadmin_msg_schema_missing'];
        }

        $request = $this->accessRequest($requestId);

        if ($request === null) {
            return ['success' => false, 'message' => 'shopadmin_msg_request_missing'];
        }

        $pin = (string) random_int(1000, 9999);
        $hash = ShopAccess::hashPin($pin);

        // Create the customer when the admin did not link one.
        if ($customerId <= 0) {
            $newCustomer = [
                'fullname' => (string) $request['fullname'],
                'email' => '',
                'mobile' => (string) $request['mobile'],
                'created_user_id' => $userId,
                'created_datetime' => date('Y-m-d H:i:s'),
                'current_balance' => 0,
            ];

            if ($this->shop->columnExists('customers', 'branch')) {
                $newCustomer['branch'] = 0;
            }

            $this->db()->insert('customers', $newCustomer);
            $customerId = (int) $this->db()->lastInsertId();
        }

        $this->db()->update('customers', [
            'shop_password_hash' => $hash,
            'shop_access_status' => 'active',
            'shop_password_is_temp' => '1',
        ], ['id' => $customerId]);

        $this->db()->update('shop_access_requests', [
            'customer_id' => $customerId,
            'status' => 'approved',
            'reviewed_user_id' => $userId,
            'reviewed_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $requestId]);

        return ['success' => true, 'pin' => $pin, 'customer_id' => $customerId, 'message' => 'shopadmin_msg_access_activated'];
    }

    public function rejectAccess(int $requestId, int $userId): array
    {
        $this->db()->update('shop_access_requests', [
            'status' => 'rejected',
            'reviewed_user_id' => $userId,
            'reviewed_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $requestId]);

        return ['success' => true, 'message' => 'shopadmin_msg_request_rejected'];
    }

    /* ------------------------------------------------------ storefront customers */

    public function shopCustomers(string $status = 'all'): array
    {
        $select = 'id, fullname, mobile, email, current_balance, shop_access_status, shop_password_is_temp, created_datetime';

        if ($this->shop->columnExists('customers', 'shop_price_mode')) {
            $select .= ', shop_price_mode';
        }

        try {
            if ($status === 'active' || $status === 'disabled') {
                return $this->db()->fetchAllAssociative(
                    "SELECT {$select} FROM customers WHERE shop_access_status = ? ORDER BY id DESC",
                    [$status]
                );
            }

            return $this->db()->fetchAllAssociative(
                "SELECT {$select} FROM customers
                  WHERE shop_access_status IS NOT NULL AND shop_access_status <> '' AND shop_access_status <> 'none'
                  ORDER BY id DESC"
            );
        } catch (\Throwable) {
            return [];
        }
    }

    public function setCustomerShopAccess(int $customerId, string $status): bool
    {
        if ($customerId <= 0 || !\in_array($status, ['active', 'disabled'], true)) {
            return false;
        }

        $this->db()->update('customers', ['shop_access_status' => $status], ['id' => $customerId]);

        return true;
    }

    public function setCustomerPriceMode(int $customerId, string $mode): bool
    {
        if ($customerId <= 0 || !\in_array($mode, ['retail', 'wholesale'], true)) {
            return false;
        }

        if (!$this->shop->columnExists('customers', 'shop_price_mode')) {
            return false;
        }

        $this->db()->update('customers', ['shop_price_mode' => $mode], ['id' => $customerId]);

        return true;
    }

    public function resetCustomerPin(int $customerId, int $userId): array
    {
        if ($customerId <= 0) {
            return ['success' => false, 'message' => 'shopadmin_msg_customer_invalid'];
        }

        $customer = $this->shop->customer($customerId);

        if ($customer === null) {
            return ['success' => false, 'message' => 'shopadmin_msg_customer_missing'];
        }

        $pin = (string) random_int(1000, 9999);

        $this->db()->update('customers', [
            'shop_password_hash' => ShopAccess::hashPin($pin),
            'shop_password_is_temp' => '1',
            'shop_access_status' => 'active',
        ], ['id' => $customerId]);

        return ['success' => true, 'pin' => $pin, 'message' => 'shopadmin_msg_pin_reset'];
    }

    /* -------------------------------------------------------------------- orders */

    public function orders(?string $status = null, int $limit = 100): array
    {
        $sql = 'SELECT * FROM shop_orders';
        $params = [];

        if ($status !== null && $status !== 'all') {
            $sql .= ' WHERE status = ?';
            $params[] = $status;
        }

        $sql .= ' ORDER BY id DESC LIMIT ' . max(1, $limit);

        try {
            $rows = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }

        foreach ($rows as &$row) {
            try {
                $row['item_count'] = (int) $this->db()->fetchOne(
                    'SELECT COALESCE(SUM(qty), 0) FROM shop_order_items WHERE order_id = ?',
                    [$row['id']]
                );
            } catch (\Throwable) {
                $row['item_count'] = 0;
            }
        }
        unset($row);

        return $rows;
    }

    public function orderDetail(int $id): ?array
    {
        $order = $this->shop->getOrder($id);

        if ($order === null) {
            return null;
        }

        $order['customer'] = $order['customer_id'] ? $this->shop->customer((int) $order['customer_id']) : null;

        $order['shipper'] = null;

        if (!empty($order['assigned_shipper_id'])) {
            try {
                $row = $this->db()->fetchAssociative(
                    'SELECT id, fullname, email, mobile FROM users WHERE id = ? LIMIT 1',
                    [(int) $order['assigned_shipper_id']]
                );
                $order['shipper'] = $row === false ? null : $row;
            } catch (\Throwable) {
                $order['shipper'] = null;
            }
        }

        return $order;
    }

    public function pendingPayments(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                "SELECT * FROM shop_orders WHERE payment_status = 'pending_confirmation' ORDER BY id DESC"
            );
        } catch (\Throwable) {
            return [];
        }

        foreach ($rows as &$row) {
            try {
                $pay = $this->db()->fetchAssociative(
                    'SELECT * FROM shop_order_payments WHERE order_id = ? ORDER BY id DESC LIMIT 1',
                    [$row['id']]
                );
                $row['latest_payment'] = $pay === false ? null : $pay;
            } catch (\Throwable) {
                $row['latest_payment'] = null;
            }
        }
        unset($row);

        return $rows;
    }

    public function shippers(): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                "SELECT id, fullname, email, mobile FROM users WHERE role_id = '7' AND status = '1' ORDER BY fullname ASC"
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /* ------------------------------------------------------ payment confirmation */

    public function declinePayment(int $orderId, string $note, int $userId): array
    {
        $now = date('Y-m-d H:i:s');

        $this->db()->executeStatement(
            'UPDATE shop_order_payments SET status = ?, note = ?, confirmed_user_id = ?, confirmed_datetime = ? WHERE order_id = ?',
            ['declined', $note, $userId, $now, $orderId]
        );

        $this->db()->update('shop_orders', [
            'payment_status' => 'declined',
            'updated_user_id' => $userId,
            'updated_datetime' => $now,
        ], ['id' => $orderId]);

        return ['success' => true, 'message' => 'shopadmin_msg_payment_declined'];
    }

    /** Confirm payment → mark paid + confirm order + mirror to POS. */
    public function confirmPayment(int $orderId, int $userId): array
    {
        $result = $this->confirmAndMirror($orderId, $userId, false);

        if ($result['success']) {
            $this->db()->executeStatement(
                'UPDATE shop_order_payments SET status = ?, confirmed_user_id = ?, confirmed_datetime = ? WHERE order_id = ?',
                ['paid', $userId, date('Y-m-d H:i:s'), $orderId]
            );
        }

        return $result;
    }

    /** Confirm a COD order (collected) → mirror to POS. */
    public function confirmOrder(int $orderId, int $userId): array
    {
        return $this->confirmAndMirror($orderId, $userId, false);
    }

    /** Confirm only what is in stock; the shortfall becomes customer credit. */
    public function confirmAvailableOnly(int $orderId, int $userId): array
    {
        return $this->confirmAndMirror($orderId, $userId, true);
    }

    public function holdOrder(int $orderId, string $note, int $userId): array
    {
        $this->db()->update('shop_orders', [
            'note' => $note,
            'updated_user_id' => $userId,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $orderId]);

        return ['success' => true, 'message' => 'shopadmin_msg_order_held'];
    }

    public function cancelOrder(int $orderId, int $userId): array
    {
        $this->db()->update('shop_orders', [
            'status' => 'cancelled',
            'updated_user_id' => $userId,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $orderId]);

        $this->notifyOrderStage($orderId, 'cancelled', 'Your order has been cancelled.');

        return ['success' => true, 'message' => 'shopadmin_msg_order_cancelled'];
    }

    /* ------------------------------------------------------------------ shipping */

    public function assignShipper(int $orderId, int $shipperId, int $userId): array
    {
        $this->db()->update('shop_orders', [
            'assigned_shipper_id' => $shipperId,
            'status' => 'processing',
            'updated_user_id' => $userId,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $orderId]);

        $this->notifyOrderStage($orderId, 'processing', 'Your order is now being processed.');

        return ['success' => true, 'message' => 'shopadmin_msg_shipper_assigned'];
    }

    public function markShipped(int $orderId, int $userId): array
    {
        $now = date('Y-m-d H:i:s');

        $this->db()->update('shop_orders', [
            'status' => 'shipped',
            'shipped_datetime' => $now,
            'updated_user_id' => $userId,
            'updated_datetime' => $now,
        ], ['id' => $orderId]);

        $this->notifyOrderStage($orderId, 'shipped', 'Your order has been shipped.');

        return ['success' => true, 'message' => 'shopadmin_msg_shipped'];
    }

    public function markDelivered(int $orderId, int $userId): array
    {
        $now = date('Y-m-d H:i:s');

        $this->db()->update('shop_orders', [
            'status' => 'delivered',
            'delivered_datetime' => $now,
            'updated_user_id' => $userId,
            'updated_datetime' => $now,
        ], ['id' => $orderId]);

        $this->notifyOrderStage($orderId, 'delivered', 'Your order has been delivered.');

        return ['success' => true, 'message' => 'shopadmin_msg_delivered'];
    }

    public function markReadyPickup(int $orderId, int $userId): array
    {
        $this->db()->update('shop_orders', [
            'status' => 'ready_for_pickup',
            'updated_user_id' => $userId,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $orderId]);

        $this->notifyOrderStage($orderId, 'ready_for_pickup', 'Your order is ready for pickup.');

        return ['success' => true, 'message' => 'shopadmin_msg_ready_pickup'];
    }

    public function markPickedUp(int $orderId, int $userId): array
    {
        $this->db()->update('shop_orders', [
            'status' => 'picked_up',
            'updated_user_id' => $userId,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $orderId]);

        $this->notifyOrderStage($orderId, 'picked_up', 'Your order has been picked up.');

        return ['success' => true, 'message' => 'shopadmin_msg_picked_up'];
    }

    /* ------------------------------------------------------ POS mirroring (core) */

    /**
     * `confirm_and_mirror()` — the ONLY place an online order becomes a sale.
     *
     * Stock is re-checked at the online outlet: with `$availableOnly` false any
     * shortfall refuses the WHOLE confirmation and names the lines; with true
     * the order is fulfilled for what is in stock and the difference becomes a
     * customer credit on the ledger.
     */
    private function confirmAndMirror(int $orderId, int $userId, bool $availableOnly): array
    {
        $order = $this->orderDetail($orderId);

        if ($order === null) {
            return ['success' => false, 'message' => 'shopadmin_msg_order_missing'];
        }

        if ((string) $order['status'] === 'confirmed' || !empty($order['pos_order_id'])) {
            return ['success' => false, 'message' => 'shopadmin_msg_order_already'];
        }

        if (empty($order['items'])) {
            return ['success' => false, 'message' => 'shopadmin_msg_order_no_items'];
        }

        $outletId = $this->shop->onlineOutletId();
        $outlet = $this->outlet($outletId);
        $user = $this->user($userId);

        $shortfalls = [];
        $lines = [];
        $credit = 0.0;

        foreach ($order['items'] as $item) {
            $stock = $this->shop->stockQty((string) $item['product_code'], $outletId);
            $requested = (int) $item['qty'];
            $availableQty = min($requested, (int) floor($stock));

            if ($availableQty < $requested) {
                $shortfalls[] = [
                    'name' => (string) $item['product_name'],
                    'requested' => $requested,
                    'available' => (int) floor($stock),
                ];

                if ($availableOnly) {
                    $credit += round((float) $item['price'] * ($requested - $availableQty), 2);
                }
            }

            if ($availableQty > 0) {
                $lines[] = [
                    'product_code' => (string) $item['product_code'],
                    'product_name' => (string) $item['product_name'],
                    'product_category' => '0',
                    'cost' => 0.0,
                    'price' => (float) $item['price'],
                    'qty' => $availableQty,
                ];
            }
        }

        if ($shortfalls !== [] && !$availableOnly) {
            return [
                'success' => false,
                'message' => 'shopadmin_msg_order_short',
                'data' => ['shortfalls' => $shortfalls],
            ];
        }

        if ($lines === []) {
            return ['success' => false, 'message' => 'shopadmin_msg_order_none_available'];
        }

        // Fill in category + cost for each line.
        foreach ($lines as $idx => $line) {
            $product = $this->productByCode($line['product_code']);

            if ($product !== null) {
                $lines[$idx]['product_category'] = (string) ($product['category'] ?? '0');
                $lines[$idx]['cost'] = (float) ($product['purchase_price'] ?? 0);
            }
        }

        $now = date('Y-m-d H:i:s');
        $customer = $order['customer'];
        $customerEmail = ($customer !== null && !empty($customer['email'])) ? (string) $customer['email'] : '';

        $totalItems = 0;

        foreach ($lines as $line) {
            $totalItems += $line['qty'];
        }

        // POS conventions: 1 = Cash, 8 = Transfer.
        if ((string) $order['payment_mode'] === 'bank_transfer') {
            $payMethodId = 8;
            $payMethodName = 'BANK TRANSFER';
        } else {
            $payMethodId = 1;
            $payMethodName = 'Cash';
        }

        $this->db()->insert('orders', [
            'customer_id' => (int) $order['customer_id'],
            'customer_name' => (string) $order['customer_name'],
            'customer_email' => $customerEmail,
            'customer_mobile' => (string) $order['customer_mobile'],
            'ordered_datetime' => $now,
            'outlet_id' => $outletId,
            'outlet_name' => (string) ($outlet['name'] ?? ''),
            'outlet_address' => (string) ($outlet['address'] ?? ''),
            'outlet_contact' => (string) ($outlet['contact_number'] ?? ''),
            'outlet_receipt_footer' => (string) ($outlet['receipt_footer'] ?? ''),
            'gift_card' => '',
            'subtotal' => (float) $order['subtotal'],
            'discount_total' => 0,
            'discount_percentage' => '',
            'tax' => 0,
            'grandtotal' => (float) $order['grandtotal'],
            'total_items' => $totalItems,
            'payment_method' => $payMethodId,
            'payment_method_name' => $payMethodName,
            'cheque_number' => '',
            'paid_amt' => (float) $order['grandtotal'],
            'return_change' => 0,
            'created_user_id' => $userId,
            'fullname' => (string) ($user['fullname'] ?? ''),
            'created_datetime' => $now,
            'updated_user_id' => '0',
            'updated_datetime' => '0000-00-00 00:00:00',
            'vt_status' => '1',
            'status' => '1',
            'refund_status' => '0',
            'remark' => '',
            'card_number' => '',
            'current_balance' => '',
        ]);

        $posOrderId = (int) $this->db()->lastInsertId();

        foreach ($lines as $line) {
            $this->db()->insert('order_items', [
                'order_id' => $posOrderId,
                'product_code' => $line['product_code'],
                'product_name' => $line['product_name'],
                'product_category' => $line['product_category'],
                'cost' => $line['cost'],
                'price' => $line['price'],
                'qty' => $line['qty'],
                'created_user_id' => $userId,
                'created_datetime' => $now,
                'updated_user_id' => '0',
                'updated_datetime' => '0000-00-00 00:00:00',
                'status' => '1',
            ]);

            $this->deductStock($line['product_code'], $outletId, $line['qty']);
        }

        $this->db()->insert('order_payments', [
            'order_id' => $posOrderId,
            'payment_method_id' => $payMethodId,
            'payment_method_name' => $payMethodName,
            'payment_amount' => (float) $order['grandtotal'],
            'number' => '',
            'created_user_id' => $userId,
            'created_datetime' => $now,
            'updated_user_id' => '0',
            'updated_datetime' => '0000-00-00 00:00:00',
            'status' => '1',
            'unpaid_amt' => 0,
        ]);

        // Shortfall → customer credit (only in "available only" mode), through
        // the one ledger funnel.
        if ($availableOnly && $credit > 0) {
            $this->ledger->post([
                'customer_id' => (int) $order['customer_id'],
                'entry_type' => 'credit',
                'amount' => $credit,
                'payment_method_id' => null,
                'payment_method_name' => 'Online Store Shortfall',
                'reference_id' => 'SHOP-' . $order['order_number'],
                'note' => 'Credit for out-of-stock items on online order ' . $order['order_number'],
                'created_user_id' => $userId,
                'created_datetime' => $now,
            ]);
        }

        $this->db()->update('shop_orders', [
            'pos_order_id' => $posOrderId,
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'updated_user_id' => $userId,
            'updated_datetime' => $now,
        ], ['id' => $orderId]);

        $this->notifyOrderStage(
            $orderId,
            'payment_confirmed',
            'Payment confirmed for your order ' . $order['order_number'] . '.'
        );

        return [
            'success' => true,
            'message' => 'shopadmin_msg_order_confirmed',
            'data' => [
                'pos_order_id' => $posOrderId,
                'shortfalls' => $shortfalls,
                'credit' => $credit,
            ],
        ];
    }

    private function outlet(int $id): array
    {
        if ($id <= 0) {
            return [];
        }

        try {
            $row = $this->db()->fetchAssociative(
                'SELECT id, name, address, contact_number, receipt_footer FROM outlets WHERE id = ? LIMIT 1',
                [$id]
            );
        } catch (\Throwable) {
            return [];
        }

        return $row === false ? [] : $row;
    }

    private function user(int $id): array
    {
        try {
            $row = $this->db()->fetchAssociative('SELECT id, fullname, email FROM users WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable) {
            return [];
        }

        return $row === false ? [] : $row;
    }

    private function productByCode(string $code): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                'SELECT name, category, purchase_price FROM products WHERE code = ? LIMIT 1',
                [$code]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /** `deduct_stock()` + `update_daily_count()` (same helper the POS uses). */
    private function deductStock(string $productCode, int $outletId, int $qty): void
    {
        if ($qty <= 0) {
            return;
        }

        $this->db()->executeStatement(
            'UPDATE inventory SET qty = qty - ? WHERE product_code = ? AND outlet_id = ?',
            [$qty, $productCode, $outletId]
        );

        $this->updateDailyCount($productCode, date('Y-m-d H:i:s'), $this->shop->stockQty($productCode, $outletId));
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
                $this->db()->update('daily_inventory', ['quantity' => $qty], ['id' => (int) $existing['id']]);

                return;
            }

            $this->db()->insert('daily_inventory', [
                'product_id' => $code,
                'count_date' => $datetime,
                'quantity' => $qty,
            ]);
        } catch (\Throwable) {
            // The daily report is a convenience, never a reason to fail a confirmation.
        }
    }

    private function notifyOrderStage(int $orderId, string $stage, string $message): void
    {
        $order = $this->shop->getOrder($orderId);

        if ($order === null) {
            return;
        }

        $this->shop->notify(
            (int) $order['customer_id'],
            (int) $order['id'],
            (string) $order['order_number'],
            $stage,
            $message
        );
    }
}