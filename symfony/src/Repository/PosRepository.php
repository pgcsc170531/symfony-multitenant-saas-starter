<?php

namespace App\Repository;

use App\Tenancy\TenantContext;

/**
 * What the till reads: the outlet list, the product grid and the customer picker.
 *
 * Stock is shown from `SUM(inventory.qty)` per product for the OUTLET THE CASHIER IS
 * SELLING FROM — never a global figure, because a shop with two branches would
 * otherwise promise stock that is not on that shelf.
 */
final class PosRepository
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SettingRepository $setting,
        private readonly LedgerRepository $ledger,
    ) {
    }

    private function db(): \Doctrine\DBAL\Connection
    {
        return $this->tenant->db();
    }

    /** @return array<int,array<string,mixed>> */
    public function outlets(): array
    {
        try {
            return $this->db()->fetchAllAssociative('SELECT id, name, address, contact_number, receipt_footer FROM outlets ORDER BY id ASC');
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed>|null */
    public function outlet(int $id): ?array
    {
        foreach ($this->outlets() as $outlet) {
            if ((int) $outlet['id'] === $id) {
                return $outlet;
            }
        }

        return null;
    }

    /**
     * The grid. `q` matches the name OR the code, because a barcode scanner types
     * into the same box the cashier types into.
     *
     * @return array<int,array<string,mixed>>
     */
    public function products(int $outletId, string $q = '', int $limit = 60): array
    {
        $params = [$outletId];
        $where = '';

        if (trim($q) !== '') {
            $where = ' AND (p.name LIKE ? OR p.code LIKE ?)';
            $like = '%' . trim($q) . '%';
            $params[] = $like;
            $params[] = $like;
        }

        // The tile prints the category NAME. The legacy till builds a map from
        // `product_cat` and reads it with the PRODUCT code ($categoryMap[$p->code]),
        // not with `products.category` — in the shipped data `product_cat.code` is
        // the product code. Joining on p.category showed a bare number, so the join
        // reproduces the legacy lookup exactly.
        $sql = "SELECT p.code, p.name, COALESCE(pc.category_name, '') AS category,
                       p.retail_price, p.wholesale_price, p.purchase_price, p.thumbnail,
                       COALESCE(SUM(i.qty), 0) AS stock
                  FROM products p
                  LEFT JOIN product_cat pc ON pc.code = p.code
                  LEFT JOIN inventory i ON i.product_code = p.code AND i.outlet_id = ?
                 WHERE 1 = 1" . $where . "
                 GROUP BY p.code, p.name, pc.category_name, p.retail_price, p.wholesale_price,
                           p.purchase_price, p.thumbnail
                 ORDER BY p.name ASC
                 LIMIT " . max(1, $limit);

        try {
            $rows = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $r): array => [
            'code' => (string) $r['code'],
            'name' => (string) $r['name'],
            'category' => (string) ($r['category'] ?? ''),
            'retail' => (float) $r['retail_price'],
            'wholesale' => (float) ($r['wholesale_price'] ?? 0),
            // The till needs the cost to keep a price and a discount above it — the
            // same figure the legacy till already holds for its own clamp.
            'cost' => (float) ($r['purchase_price'] ?? 0),
            'stock' => (float) $r['stock'],
            'thumbnail' => (string) ($r['thumbnail'] ?? ''),
        ], $rows);
    }

    /**
     * Today's takings for one outlet, split by payment method — the numbers behind
     * the till's "Today's Sales" panel.
     *
     * Same rule as `Pos::loadTodaySales()`: only PAID tender rows (`status = '1'`)
     * whose timestamp falls inside today, and only for orders belonging to this
     * outlet. Method ids are the legacy fixed ones (1 cash, 2 nett, 3 visa,
     * 4 master, 5 cheque); the total adds every tender row, whatever its method,
     * exactly as the legacy loop does — changing that would change a figure the
     * shop has reconciled against for years.
     *
     * @return array<string,mixed>
     */
    public function todayTakings(int $outletId): array
    {
        $start = date('Y-m-d 00:00:00');
        $end = date('Y-m-d 23:59:59');

        $out = [
            'totalCash' => 0.0,
            'totalNett' => 0.0,
            'totalVisa' => 0.0,
            'totalMaster' => 0.0,
            'totalCheque' => 0.0,
            'totalAmt' => 0.0,
        ];

        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT p.payment_method_id AS method_id, SUM(p.payment_amount) AS amount
                   FROM order_payments p
                   JOIN orders o ON o.id = p.order_id
                  WHERE p.created_datetime BETWEEN ? AND ?
                    AND p.status = \'1\'
                    AND o.outlet_id = ?
                  GROUP BY p.payment_method_id',
                [$start, $end, $outletId]
            );
        } catch (\Throwable) {
            return $out;
        }

        $map = ['1' => 'totalCash', '2' => 'totalNett', '3' => 'totalVisa', '4' => 'totalMaster', '5' => 'totalCheque'];

        foreach ($rows as $row) {
            $amount = (float) $row['amount'];
            $key = $map[(string) $row['method_id']] ?? null;

            if ($key !== null) {
                $out[$key] += $amount;
            }

            $out['totalAmt'] += $amount;
        }

        return $out;
    }

    /**
     * One product, with its cost — the till needs the cost to keep a price above it.
     *
     * @return array<string,mixed>|null
     */
    public function product(string $code, int $outletId): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                "SELECT p.code, p.name, COALESCE(pc.category_name, '') AS category,
                        p.retail_price, p.wholesale_price, p.purchase_price,
                        (SELECT COALESCE(SUM(i.qty), 0) FROM inventory i
                          WHERE i.product_code = p.code AND i.outlet_id = ?) AS stock
                   FROM products p
                   LEFT JOIN product_cat pc ON pc.code = p.code
                  WHERE p.code = ? LIMIT 1",
                [$outletId, $code]
            );
        } catch (\Throwable) {
            return null;
        }

        if ($row === false) {
            return null;
        }

        return [
            'code' => (string) $row['code'],
            'name' => (string) $row['name'],
            'category' => (string) ($row['category'] ?? ''),
            'retail' => (float) $row['retail_price'],
            'wholesale' => (float) ($row['wholesale_price'] ?? 0),
            'cost' => (float) $row['purchase_price'],
            'stock' => (float) $row['stock'],
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function customers(string $q = '', int $limit = 20): array
    {
        $where = '';
        $params = [];

        if (trim($q) !== '') {
            $like = '%' . trim($q) . '%';
            $where = ' WHERE (fullname LIKE ? OR mobile LIKE ?)';
            $params = [$like, $like];
        }

        // The walk-in account comes first, as it does in the customer list: the
        // till reads its name from this list to label the customer field, and
        // ordering by id alone dropped it off the end once a shop had more than
        // a page of customers — the till then opened with an empty label.
        $walkIn = $this->setting->defaultCustomerId();
        $first = $walkIn > 0 ? 'CASE WHEN id = ' . $walkIn . ' THEN 0 ELSE 1 END, ' : '';

        try {
            $rows = $this->db()->fetchAllAssociative(
                "SELECT id, fullname, mobile, email, kind, linked_tenant FROM customers" . $where
                . ' ORDER BY ' . $first . "(kind = 'linked_tenant') DESC, id DESC LIMIT " . max(1, $limit),
                $params
            );
        } catch (\Throwable) {
            try {
                $rows = $this->db()->fetchAllAssociative(
                    'SELECT id, fullname, mobile, email FROM customers' . $where
                    . ' ORDER BY ' . $first . 'id DESC LIMIT ' . max(1, $limit),
                    $params
                );
            } catch (\Throwable) {
                return [];
            }
        }

        $out = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $kind = (string) ($row['kind'] ?? 'person');
            $balance = $this->ledger->balance($id);
            $out[] = [
                'id' => $id,
                'fullname' => (string) $row['fullname'],
                'mobile' => (string) ($row['mobile'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'is_walk_in' => $walkIn > 0 && $id === $walkIn,
                'kind' => $kind,
                'is_linked' => $kind === 'linked_tenant',
                'linked_tenant' => (string) ($row['linked_tenant'] ?? ''),
                // Negative balance = money the shop holds; the till offers it as deposit.
                'balance' => $balance,
                'cust_deposit' => $balance < 0 ? abs($balance) : 0.0,
            ];
        }

        return $out;
    }

    /** Tax percentage the till adds to the discounted total. */
    public function taxPercent(): float
    {
        return (float) $this->setting->get('tax', 0);
    }
}
