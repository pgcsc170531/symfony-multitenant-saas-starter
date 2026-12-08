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
                'SELECT payment_method_name, payment_amount, number FROM order_payments WHERE order_id = ? ORDER BY id ASC',
                [$id]
            );
        } catch (\Throwable) {
            return [];
        }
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

        $allPaid = round($sale->paidCash + $sale->paidPos + $sale->paidBank + $depositUsed, 2);
        $vtStatus = $allPaid >= $sale->payable() ? '1' : '0';
        $unpaidAfter = max(0.0, round($sale->payable() - $allPaid, 2));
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
                [$sale->paidBy, $payName, $sale->paidCash, $payNumber],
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
