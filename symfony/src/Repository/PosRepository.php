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
            return $this->db()->fetchAllAssociative('SELECT id, name, address, contact_number FROM outlets ORDER BY id ASC');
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

        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT id, fullname, mobile, email FROM customers' . $where
                . ' ORDER BY id DESC LIMIT ' . max(1, $limit),
                $params
            );
        } catch (\Throwable) {
            return [];
        }

        $walkIn = $this->setting->defaultCustomerId();
        $out = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $out[] = [
                'id' => $id,
                'fullname' => (string) $row['fullname'],
                'mobile' => (string) ($row['mobile'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'is_walk_in' => $walkIn > 0 && $id === $walkIn,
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
