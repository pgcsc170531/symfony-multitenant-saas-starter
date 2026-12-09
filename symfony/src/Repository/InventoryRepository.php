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
}
