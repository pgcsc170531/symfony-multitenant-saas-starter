<?php

namespace App\Repository;

use App\Tenancy\TenantContext;

/**
 * Stock levels — the Inventory screen (P4).
 *
 * Ported from `Inventory_model` + the inline queries in `Inventory.php`, keeping
 * the two habits that matter in a real shop:
 *
 *   • `inventory` is NOT unique on (product_code, outlet_id), so every quantity
 *     here is a SUM, never one arbitrary row;
 *   • a row whose outlet no longer exists is not stock on the shelf — the legacy
 *     screen counted only rows belonging to a real outlet, and so do we.
 *
 * Stock is never written here: an adjustment goes through
 * `ProductsRepository::addStock()`, so the product screen and the inventory
 * screen can never disagree about which row a change lands on.
 */
final class InventoryRepository
{
    /** The windows the expiry screen offers. The legacy screen hard-coded six months. */
    public const EXPIRY_WINDOWS = [1, 3, 6, 12];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SettingRepository $setting,
    ) {
    }

    private function db(): \Doctrine\DBAL\Connection
    {
        return $this->tenant->db();
    }

    /**
     * Rows for the stock-level table: one line per product, with the summed
     * quantity for this outlet (or every real outlet), its prices and the date
     * stock last moved.
     *
     * @return list<array<string,mixed>>
     */
    public function page(string $search, int $limit, int $offset, ?int $outletId): array
    {
        [$where, $params] = $this->searchWhere($search);

        $stock = $this->stockSubquery($outletId);

        return $this->db()->fetchAllAssociative(
            'SELECT p.code, p.name, p.purchase_price, p.retail_price,
                    COALESCE(p.wholesale_price, 0) AS wholesale_price,
                    COALESCE(inv.qty, 0) AS qty, inv.last_update AS last_update
               FROM products p
          LEFT JOIN (' . $stock['sql'] . ') inv ON inv.product_code = p.code
             ' . $where . '
           ORDER BY p.id DESC
              LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            array_merge($stock['params'], $params)
        );
    }

    public function count(string $search): int
    {
        [$where, $params] = $this->searchWhere($search);

        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM products p ' . $where, $params);
    }

    /**
     * @return array{0:string,1:list<mixed>}
     */
    private function searchWhere(string $search): array
    {
        // The paginated list searches the NAME only — that is what the legacy
        // list did; the live search is the one that also looks at the code.
        return $search === '' ? ['', []] : ['WHERE p.name LIKE ?', ['%' . $search . '%']];
    }

    /** @return array{sql:string,params:list<mixed>} */
    private function stockSubquery(?int $outletId): array
    {
        // Only rows whose outlet still exists count: a retired outlet's leftover
        // rows are not stock anyone can sell.
        $sql = 'SELECT i.product_code, SUM(i.qty) AS qty, MAX(i.new_qty_date) AS last_update
                  FROM inventory i
                  JOIN outlets o ON o.id = i.outlet_id';
        $params = [];

        if ($outletId !== null && $outletId > 0) {
            $sql .= ' WHERE i.outlet_id = ?';
            $params[] = $outletId;
        }

        return ['sql' => $sql . ' GROUP BY i.product_code', 'params' => $params];
    }

    /**
     * The live search behind the stock-level table (legacy `ajax_search`):
     * code OR name, capped at 100 rows, each with its summed quantity.
     *
     * @return list<array<string,mixed>>
     */
    public function search(string $term, ?int $outletId, int $limit = 100): array
    {
        $params = [];
        $where = '';

        if ($term !== '') {
            $where = 'WHERE (p.code LIKE ? OR p.name LIKE ?)';
            $params = ['%' . $term . '%', '%' . $term . '%'];
        }

        $stock = $this->stockSubquery($outletId);

        return $this->db()->fetchAllAssociative(
            'SELECT p.code, p.name, p.purchase_price, p.retail_price,
                    COALESCE(p.wholesale_price, 0) AS wholesale_price,
                    COALESCE(inv.qty, 0) AS qty, inv.last_update AS last_update
               FROM products p
          LEFT JOIN (' . $stock['sql'] . ') inv ON inv.product_code = p.code
             ' . $where . '
           ORDER BY p.name ASC
              LIMIT ' . max(1, $limit),
            array_merge($stock['params'], $params)
        );
    }

    /**
     * The four headline numbers above the table.
     *
     * `qty` is the raw shelf count; the three values are quantity × that price.
     * Margin stays a subtraction of two measured numbers — it is never recomputed
     * from a percentage, because the shop's prices are what they are.
     *
     * @return array{qty:float,purchase:float,retail:float,wholesale:float,margin:float}
     */
    public function summary(?int $outletId): array
    {
        $sql = 'SELECT COALESCE(SUM(i.qty), 0) AS qty,
                       COALESCE(SUM(i.qty * p.purchase_price), 0) AS purchase,
                       COALESCE(SUM(i.qty * p.retail_price), 0) AS retail,
                       COALESCE(SUM(i.qty * COALESCE(p.wholesale_price, 0)), 0) AS wholesale
                  FROM inventory i
                  JOIN outlets o ON o.id = i.outlet_id
                  JOIN products p ON p.code = i.product_code';
        $params = [];

        if ($outletId !== null && $outletId > 0) {
            $sql .= ' WHERE i.outlet_id = ?';
            $params[] = $outletId;
        }

        $row = $this->db()->fetchAssociative($sql, $params) ?? [];

        $purchase = (float) ($row['purchase'] ?? 0);
        $retail = (float) ($row['retail'] ?? 0);

        return [
            'qty' => (float) ($row['qty'] ?? 0),
            'purchase' => $purchase,
            'retail' => $retail,
            'wholesale' => (float) ($row['wholesale'] ?? 0),
            'margin' => $retail - $purchase,
        ];
    }

    /** @return array<int,float> outlet_id => quantity on hand for this product */
    public function stockByOutlet(string $code): array
    {
        $rows = $this->db()->fetchAllAssociative(
            'SELECT i.outlet_id, SUM(i.qty) AS qty
               FROM inventory i
               JOIN outlets o ON o.id = i.outlet_id
              WHERE i.product_code = ?
           GROUP BY i.outlet_id',
            [$code]
        );

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['outlet_id']] = (float) $row['qty'];
        }

        return $out;
    }

    /**
     * The "Search Product" screen: products filtered by code prefix and/or name,
     * each with its total quantity across every real outlet.
     *
     * @return list<array<string,mixed>>
     */
    public function searchByCodeName(string $code, string $name, int $limit = 500): array
    {
        $where = [];
        $params = [];

        if ($code !== '') {
            $where[] = 'p.code LIKE ?';
            $params[] = $code . '%';
        }

        if ($name !== '') {
            $where[] = 'p.name LIKE ?';
            $params[] = '%' . $name . '%';
        }

        $stock = $this->stockSubquery(null);

        return $this->db()->fetchAllAssociative(
            'SELECT p.code, p.name, COALESCE(inv.qty, 0) AS qty
               FROM products p
          LEFT JOIN (' . $stock['sql'] . ') inv ON inv.product_code = p.code
             ' . ($where === [] ? '' : 'WHERE ' . implode(' AND ', $where)) . '
           ORDER BY p.name ASC
              LIMIT ' . max(1, $limit),
            array_merge($stock['params'], $params)
        );
    }

    /* ------------------------------------------------------------------ expiry */

    /**
     * Does this install's `products` table have an `exp_date` column at all?
     *
     * Older shops were upgraded without expiry tracking, and the legacy screen
     * did not check — it ran `WHERE exp_date <= …` and answered a 500. A screen
     * that degrades to "this shop does not track expiry" is the fix.
     *
     * The probe reads `information_schema` deliberately: DBAL's
     * `createSchemaManager()` answers "not there" on the tenant connection even
     * when the column exists (see the `set_code` incident).
     */
    public function hasExpiryColumn(): bool
    {
        try {
            return (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['products', 'exp_date']
            ) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Products whose expiry date falls on or before `today + $months` — already
     * expired stock included, which is most of the reason the screen exists.
     *
     * The legacy view built `AND code LIKE '$code%'` / `AND name LIKE '%$name%'`
     * by concatenation, ran one inventory query and one price query per product,
     * and returned the rows in whatever order the table happened to hold. Here the
     * filters are bound, the shelf quantity is one grouped subquery, and the order
     * is the only one a shop can act on: soonest expiry first.
     *
     * `qty` is a SUM because `inventory` is not unique on (product_code, outlet_id),
     * and — as in the legacy screen — it covers every outlet.
     *
     * @return list<array<string,mixed>>
     */
    public function expiring(string $code, string $name, int $months = 6, int $limit = 2000): array
    {
        if (!$this->hasExpiryColumn()) {
            return [];
        }

        $months = \in_array($months, self::EXPIRY_WINDOWS, true) ? $months : 6;

        // Whitelisted above, so pasting it is safe; a bound parameter inside
        // `INTERVAL ? MONTH` is refused by older MySQL builds.
        $where = [
            'p.exp_date IS NOT NULL',
            'p.exp_date <= DATE_ADD(CURDATE(), INTERVAL ' . $months . ' MONTH)',
        ];
        $params = [];

        if ($code !== '') {
            $where[] = 'p.code LIKE ?';
            $params[] = $code . '%';
        }

        if ($name !== '') {
            $where[] = 'p.name LIKE ?';
            $params[] = '%' . $name . '%';
        }

        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT p.code, p.name, p.purchase_price, p.exp_date,
                        COALESCE(inv.qty, 0) AS qty
                   FROM products p
              LEFT JOIN (SELECT product_code, SUM(qty) AS qty
                           FROM inventory GROUP BY product_code) inv
                     ON inv.product_code = p.code
                  WHERE ' . implode(' AND ', $where) . '
               ORDER BY p.exp_date ASC, p.name ASC
                  LIMIT ' . max(1, $limit),
                $params
            );
        } catch (\Throwable) {
            return [];
        }

        $today = new \DateTimeImmutable('today');

        return array_map(static function (array $row) use ($today): array {
            $qty = (float) $row['qty'];
            $cost = (float) $row['purchase_price'];
            $days = null;

            try {
                // Negative when the date has already passed — an expired line is
                // not "0 days left", it is overdue.
                $days = (int) $today->diff(new \DateTimeImmutable((string) $row['exp_date']))->format('%r%a');
            } catch (\Throwable) {
                // A malformed date stays listed; it just cannot be counted down.
            }

            return [
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'qty' => $qty,
                'purchase_price' => $cost,
                'total_cost' => $qty * $cost,
                'exp_date' => (string) $row['exp_date'],
                'days_left' => $days,
            ];
        }, $rows);
    }

    /**
     * The figures above the expiry table, computed from the same rows the table
     * shows so a card can never disagree with the list under it.
     *
     * @param  list<array<string,mixed>> $rows
     * @return array{products:int,qty:float,cost:float,expired:int}
     */
    public function expirySummary(array $rows): array
    {
        $qty = 0.0;
        $cost = 0.0;
        $expired = 0;

        foreach ($rows as $row) {
            $qty += (float) $row['qty'];
            $cost += (float) $row['total_cost'];

            if ($row['days_left'] !== null && (int) $row['days_left'] < 0) {
                $expired++;
            }
        }

        return ['products' => \count($rows), 'qty' => $qty, 'cost' => $cost, 'expired' => $expired];
    }

    /* ------------------------------------------------------------------ export */

    /**
     * The legacy inventory workbook: every product against every outlet, with the
     * summed quantity for that pair.
     *
     * Port of `Inventory::exportInventory()`. The legacy asked the database once
     * per product per outlet (a 400-product, 3-outlet shop: 1,200 queries) and
     * wrote a blank row after each product. Here it is three queries and the
     * caller lays the workbook out.
     *
     * Product order is the legacy's `id DESC`; outlets stay alphabetical.
     *
     * @return array{
     *   products: list<array{code:string,name:string}>,
     *   outlets: list<array{id:int,name:string}>,
     *   qty: array<string,array<int,float>>
     * }
     */
    public function exportMatrix(): array
    {
        try {
            $products = $this->db()->fetchAllAssociative('SELECT code, name FROM products ORDER BY id DESC');
            $outlets = $this->db()->fetchAllAssociative('SELECT id, name FROM outlets ORDER BY name ASC');
            $stock = $this->db()->fetchAllAssociative(
                'SELECT product_code, outlet_id, SUM(qty) AS qty FROM inventory GROUP BY product_code, outlet_id'
            );
        } catch (\Throwable) {
            return ['products' => [], 'outlets' => [], 'qty' => []];
        }

        $qty = [];

        foreach ($stock as $row) {
            $qty[(string) $row['product_code']][(int) $row['outlet_id']] = (float) $row['qty'];
        }

        return [
            'products' => array_map(static fn (array $row): array => [
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
            ], $products),
            'outlets' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
            ], $outlets),
            'qty' => $qty,
        ];
    }
}
