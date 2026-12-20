<?php

namespace App\Repository;

use App\Domain\SaleRefused;
use App\Tenancy\TenantContext;

/**
 * Held bills ("open bills") — the `suspend` / `suspend_items` tables.
 *
 * A hold is deliberately NOT a sale. The legacy till writes one `suspend` row and
 * one `suspend_items` row per line and nothing else, so a held bill can never
 * appear in the sales list, the debit list or a day's takings until somebody
 * completes it with a payment. That is the whole point of the feature and it is
 * preserved here exactly:
 *
 *   • `status = 0` means still open. Completing the bill sets it to `1` — and that
 *     is done by SaleRepository::store(), not here, because it happens inside the
 *     same transaction as the sale.
 *   • The product NAME, CATEGORY and COST are frozen onto the line at hold time.
 *     If the product is renamed or re-priced while the bill sits open, the slip
 *     and the resumed cart still show what the cashier held.
 *   • `product_price` is written as the STRING the till sent (the column is
 *     varchar), matching the legacy row byte for byte.
 */
final class HoldRepository
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): \Doctrine\DBAL\Connection
    {
        return $this->tenant->db();
    }

    /**
     * Open bills, newest first.
     *
     * Same visibility rule as `Pos::_opened_bills()`: a head-office operator (role
     * 1) sees every branch, everyone else sees only the outlet they are standing
     * in. Search matches the reference, the customer name, email or mobile.
     *
     * @return array<int,array<string,mixed>>
     */
    public function open(int $outletId, bool $allOutlets, string $search = '', int $limit = 100): array
    {
        $sql = 'SELECT id, customer_id, fullname, email, mobile, ref_number, des_text,
                       outlet_id, subtotal, discount_total, tax, grandtotal, total_items,
                       created_user_id, created_datetime
                  FROM suspend
                 WHERE status = \'0\'';
        $bind = [];

        $search = trim($search);
        if ($search !== '') {
            $sql .= ' AND (ref_number LIKE ? OR fullname LIKE ? OR email LIKE ? OR mobile LIKE ?)';
            $like = '%' . $search . '%';
            $bind = [$like, $like, $like, $like];
        }

        if (!$allOutlets) {
            $sql .= ' AND outlet_id = ?';
            $bind[] = $outletId;
        }

        $sql .= ' ORDER BY created_datetime DESC, id DESC LIMIT ' . max(1, $limit);

        try {
            return $this->db()->fetchAllAssociative($sql, $bind);
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        try {
            $row = $this->db()->fetchAssociative(
                'SELECT * FROM suspend WHERE id = ? AND status = \'0\' LIMIT 1',
                [$id]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /**
     * The lines of a held bill, shaped for the till's cart (and for the slip).
     *
     * @return array<int,array<string,mixed>>
     */
    public function items(int $id): array
    {
        if ($id <= 0) {
            return [];
        }

        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT product_code, product_name, product_category, product_cost,
                        qty, product_price, set_code
                   FROM suspend_items
                  WHERE suspend_id = ?
                  ORDER BY id ASC',
                [$id]
            );
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $r): array => [
            'code' => (string) $r['product_code'],
            'name' => (string) $r['product_name'],
            'category' => (string) $r['product_category'],
            'cost' => (float) $r['product_cost'],
            'qty' => (float) $r['qty'],
            'price' => (float) $r['product_price'],
            'set' => (string) ($r['set_code'] ?? ''),
        ], $rows);
    }

    /**
     * Write a held bill: one `suspend` row, then one `suspend_items` row per line,
     * in ONE transaction so a half-held bill can never be resumed later.
     *
     * The figures come from the till's own cart (the same arithmetic the sale uses),
     * and each line's name/category/cost is read from `products` by code — exactly
     * what `Pos::insertSale()`'s hold branch does inside its loop.
     *
     * @param array<string,mixed>              $bill ref, note, customer_id, outlet, subtotal,
     *                                               discount, tax, grandtotal, total_items
     * @param array<int,array<string,mixed>>   $lines code, qty, price
     */
    public function store(array $bill, array $lines, int $userId): int
    {
        if ($lines === []) {
            throw new SaleRefused('There is nothing on the bill to hold.', 'lines');
        }

        $customerId = (int) ($bill['customer_id'] ?? 0);
        $customer = $this->customer($customerId);

        // The legacy till refuses a hold whose customer row is gone, because the
        // slip is printed from the frozen name/email/mobile columns.
        if ($customer === null) {
            throw new SaleRefused('Choose a customer before holding the bill.', 'customer_id');
        }

        $now = date('Y-m-d H:i:s');
        $db = $this->db();
        $db->beginTransaction();

        try {
            $db->insert('suspend', [
                'customer_id' => $customerId,
                'fullname' => (string) $customer['fullname'],
                'email' => (string) $customer['email'],
                'mobile' => (string) $customer['mobile'],
                'ref_number' => (string) ($bill['ref'] ?? ''),
                'des_text' => substr((string) ($bill['note'] ?? ''), 0, 100),
                'outlet_id' => (int) ($bill['outlet'] ?? 0),
                'subtotal' => (float) ($bill['subtotal'] ?? 0),
                'discount_total' => (float) ($bill['discount'] ?? 0),
                'tax' => (float) ($bill['tax'] ?? 0),
                'grandtotal' => (float) ($bill['grandtotal'] ?? 0),
                'total_items' => (float) ($bill['total_items'] ?? 0),
                'created_user_id' => $userId,
                'created_datetime' => $now,
                'updated_user_id' => 0,
                'updated_datetime' => '0000-00-00 00:00:00',
                'status' => '0',
            ]);

            $suspendId = (int) $db->lastInsertId();

            foreach ($lines as $line) {
                $code = (string) ($line['code'] ?? '');
                $qty = (float) ($line['qty'] ?? 0);

                if ($code === '' || $qty <= 0) {
                    continue;
                }

                $product = $this->product($code);

                // A code with no product row cannot be re-priced or costed later, so
                // it is refused here rather than written as a ghost line.
                if ($product === null) {
                    throw new SaleRefused('Product ' . $code . ' no longer exists.', 'lines');
                }

                $item = [
                    'suspend_id' => $suspendId,
                    'product_code' => $code,
                    'product_name' => (string) $product['name'],
                    'product_category' => (int) $product['category'],
                    'product_cost' => (float) $product['purchase_price'],
                    'qty' => $qty,
                    'product_price' => (string) ($line['price'] ?? '0'),
                ];

                // A held line keeps the set it came from, so resuming restores the
                // group exactly as it was held.
                if (isset($line['set']) && (string) $line['set'] !== '') {
                    $item['set_code'] = (string) $line['set'];
                }

                $db->insert('suspend_items', $item);
            }

            $db->commit();

            return $suspendId;
        } catch (\Throwable $e) {
            $db->rollBack();

            throw $e;
        }
    }

    /**
     * Throw an open bill away. The rows are kept (status 1 = closed) so the
     * reference number can never be re-used by accident and the decision stays
     * traceable, which is how the legacy till closes one too.
     */
    public function discard(int $id, int $userId): bool
    {
        $bill = $this->find($id);

        if ($bill === null) {
            return false;
        }

        $this->db()->update('suspend', [
            'updated_user_id' => $userId,
            'updated_datetime' => date('Y-m-d H:i:s'),
            'status' => '1',
        ], ['id' => $id]);

        return true;
    }

    /**
     * `product_cat.code => category_name` — the map the legacy hold bill builds and
     * then reads with the PRODUCT code (`print_hold.php`), so the lookup is kept
     * exactly as the legacy slip did it.
     *
     * @return array<string,string>
     */
    public function categoryNames(): array
    {
        try {
            return $this->db()->fetchAllKeyValue('SELECT code, category_name FROM product_cat');
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed>|null */
    public function customer(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        try {
            $row = $this->db()->fetchAssociative(
                'SELECT id, fullname, email, mobile FROM customers WHERE id = ? LIMIT 1',
                [$id]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /** @return array<string,mixed>|null */
    private function product(string $code): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                'SELECT code, name, category, purchase_price FROM products WHERE code = ? LIMIT 1',
                [$code]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }
}
