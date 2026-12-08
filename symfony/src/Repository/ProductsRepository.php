<?php

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * Products, their categories and their per-outlet stock — P4.
 *
 * Ported from `Products_model` + the inline queries in `Products.php`, keeping
 * every rule the shop already lives by:
 *
 *   • a product's CODE is the barcode on the packet, so it is never invented
 *     unless the shop turned auto-coding on and left the field empty;
 *   • `inventory` may hold MORE THAN ONE row per product/outlet. Quantity is
 *     always the SUM of those rows, and an adjustment always lands on the oldest
 *     row — reading `->row()` picked a different row on every call;
 *   • deleting a product removes its stock rows first (they have no owner
 *     afterwards) and never touches order/purchase/return history.
 */
final class ProductsRepository
{
    /** @var array<string,bool> column-name cache per request */
    private array $has = [];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SettingRepository $setting,
    ) {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /* ------------------------------------------------------------------ settings */

    public function businessType(): string
    {
        $type = (string) $this->setting->get('business_type', 'general_merchant');

        return $type === '' ? 'general_merchant' : $type;
    }

    public function priceModel(): string
    {
        $model = (string) $this->setting->get('price_model', 'purchase_retail');

        return $model === '' ? 'purchase_retail' : $model;
    }

    /** Wholesale price is a real field for wholesale shops (AGENTS §7.5). */
    public function showWholesale(): bool
    {
        return $this->priceModel() === 'purchase_wholesale_retail'
            || $this->businessType() === 'wholesale_distributor';
    }

    public function showExpiry(): bool
    {
        return $this->flag('expiry_tracking', false) || $this->businessType() === 'pharmacy';
    }

    /** The percentage helper defaults to ON, exactly as the legacy getter did. */
    public function showPercentage(): bool
    {
        return $this->flag('show_percentage', true);
    }

    public function autoProductCode(): bool
    {
        return $this->flag('auto_product_code', false);
    }

    /** Retail is rounded to the nearest ten for cost+retail shops. */
    public function roundRetailToTen(): bool
    {
        return $this->priceModel() === 'purchase_retail';
    }

    private function flag(string $column, bool $default): bool
    {
        if (!$this->setting->has($column)) {
            return $default;
        }

        return (int) $this->setting->get($column, 0) === 1;
    }

    /**
     * A code for a product nobody has yet — `Constant_model::next_product_code()`.
     *
     * Seconds since 2026-01-01, incremented until free, so two products entered in
     * the same second cannot collide and the code stays short enough to print.
     */
    public function nextProductCode(): string
    {
        $base = time() - strtotime('2026-01-01 00:00:00 UTC');
        $next = (string) ($base > 0 ? $base : time());

        while ($this->findByCode($next) !== null) {
            $next = (string) ((int) $next + 1);
        }

        return $next;
    }

    /* ------------------------------------------------------------------ products */

    /**
     * Rows per list page, with the category name, the summed stock and the date
     * stock last moved — one query, not the legacy 3-per-row.
     *
     * @return list<array<string,mixed>>
     */
    public function page(int $limit, int $offset, int $expiryMonths = 0): array
    {
        [$where, $params] = $this->expiryWhere($expiryMonths);

        $sql = 'SELECT p.*, c.name AS category_name,
                       COALESCE(inv.qty, 0) AS qty,
                       inv.last_update AS last_update
                  FROM products p
             LEFT JOIN category c ON c.id = p.category
             LEFT JOIN (SELECT product_code, SUM(qty) AS qty, MAX(new_qty_date) AS last_update
                          FROM inventory GROUP BY product_code) inv
                    ON inv.product_code = p.code
                ' . $where . '
              ORDER BY (p.exp_date IS NULL), p.exp_date ASC, p.id DESC
                 LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);

        return $this->db()->fetchAllAssociative($sql, $params);
    }

    public function count(int $expiryMonths = 0): int
    {
        [$where, $params] = $this->expiryWhere($expiryMonths);

        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM products p ' . $where, $params);
    }

    /** @return array{0:string,1:array<string,mixed>} */
    private function expiryWhere(int $months): array
    {
        if (!\in_array($months, [1, 2, 3, 4], true)) {
            return ['', []];
        }

        return [
            'WHERE p.exp_date IS NOT NULL AND p.exp_date >= CURDATE()
               AND p.exp_date <= DATE_ADD(CURDATE(), INTERVAL ' . $months . ' MONTH)',
            [],
        ];
    }

    /**
     * One product, with the same category name and summed stock the list shows —
     * so a JSON answer after a save is the row the table is about to draw, not a
     * row that suddenly reads `qty 0`.
     *
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->findWhere('p.id = ?', [$id]);
    }

    /** @return array<string,mixed>|null */
    public function findByCode(string $code): ?array
    {
        return $this->findWhere('p.code = ?', [$code]);
    }

    /**
     * @param  list<mixed> $params
     * @return array<string,mixed>|null
     */
    private function findWhere(string $condition, array $params): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT p.*, c.name AS category_name, COALESCE(inv.qty, 0) AS qty,
                    inv.last_update AS last_update
               FROM products p
          LEFT JOIN category c ON c.id = p.category
          LEFT JOIN (SELECT product_code, SUM(qty) AS qty, MAX(new_qty_date) AS last_update
                       FROM inventory GROUP BY product_code) inv
                 ON inv.product_code = p.code
              WHERE ' . $condition . ' LIMIT 1',
            $params
        );

        return $row === false ? null : $row;
    }

    /**
     * Search for the list screen's live filter (legacy `ajax_search`).
     *
     * @return list<array<string,mixed>>
     */
    public function search(string $term, int $limit = 100): array
    {
        $params = [];
        $where = '';

        if ($term !== '') {
            $where = 'WHERE (p.name LIKE ? OR p.code LIKE ?)';
            $params = ['%' . $term . '%', '%' . $term . '%'];
        }

        return $this->db()->fetchAllAssociative(
            'SELECT p.id, p.code, p.name, p.category, p.purchase_price, p.retail_price,
                    p.wholesale_price, p.exp_date, p.status, c.name AS category_name,
                    COALESCE(inv.qty, 0) AS qty, inv.last_update AS last_update
               FROM products p
          LEFT JOIN category c ON c.id = p.category
          LEFT JOIN (SELECT product_code, SUM(qty) AS qty, MAX(new_qty_date) AS last_update
                       FROM inventory GROUP BY product_code) inv
                 ON inv.product_code = p.code
             ' . $where . '
           ORDER BY p.id DESC
              LIMIT ' . max(1, $limit),
            $params
        );
    }

    /** @param array<string,mixed> $data */
    public function insert(array $data): int
    {
        $this->db()->insert('products', $data);

        return (int) $this->db()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        if ($data === []) {
            return;
        }

        $this->db()->update('products', $data, ['id' => $id]);
    }

    /**
     * Delete a product and the stock rows that belong to it — and only those.
     *
     * `order_items`, `purchase_order_items`, `return_items` and `suspend_items` are
     * HISTORY (the printed documents read their own snapshot), so they keep their
     * rows. Stock has no owner once the product is gone.
     */
    public function deleteWithStock(int $id, string $code): void
    {
        $this->db()->beginTransaction();

        try {
            if ($code !== '') {
                $this->db()->executeStatement('DELETE FROM inventory WHERE product_code = ?', [$code]);
            }

            $this->db()->delete('products', ['id' => $id]);
            $this->db()->commit();
        } catch (\Throwable $e) {
            $this->db()->rollBack();

            throw $e;
        }
    }

    /* ----------------------------------------------------------------- inventory */

    /** @return array<int,float> outlet_id => quantity on hand */
    public function quantitiesByOutlet(string $code): array
    {
        $rows = $this->db()->fetchAllAssociative(
            'SELECT outlet_id, SUM(qty) AS qty FROM inventory WHERE product_code = ? GROUP BY outlet_id',
            [$code]
        );

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['outlet_id']] = (float) $row['qty'];
        }

        return $out;
    }

    /**
     * Add stock to an outlet (the product screens' qty boxes are ADJUSTMENTS).
     *
     * The oldest row is the one adjusted, so a duplicate-row outlet behaves the
     * same way every time instead of adding to a row nobody reads.
     */
    public function addStock(string $code, int $outletId, float $qty): void
    {
        $row = $this->db()->fetchAssociative(
            'SELECT id, qty FROM inventory WHERE product_code = ? AND outlet_id = ? ORDER BY id ASC LIMIT 1',
            [$code, $outletId]
        );

        if ($row === false) {
            $this->insertStockRow($code, $outletId, $qty);

            return;
        }

        $this->db()->update(
            'inventory',
            ['qty' => (float) $row['qty'] + $qty],
            ['id' => (int) $row['id']]
        );
    }

    /**
     * One complete `inventory` row.
     *
     * `new_qty`, `new_qty_date` and `updatetime` are NOT NULL without defaults, so
     * inserting only (product_code, outlet_id, qty) is refused outright (error
     * 1364) and the stock row for a brand-new product never appears. A new row's
     * "new quantity" is its opening count, which is what those columns mean.
     */
    public function insertStockRow(string $code, int $outletId, float $qty): void
    {
        $now = date('Y-m-d H:i:s');

        $this->db()->insert('inventory', [
            'product_code' => $code,
            'outlet_id' => $outletId,
            'qty' => $qty,
            'new_qty' => $qty,
            'new_qty_date' => $now,
            'updatetime' => $now,
        ]);
    }

    /* ------------------------------------------------------------------ outlets */

    /** @return list<array<string,mixed>> */
    public function outlets(bool $activeOnly = true): array
    {
        $sql = 'SELECT id, name, status FROM outlets';
        if ($activeOnly) {
            $sql .= " WHERE status = '1'";
        }

        return $this->db()->fetchAllAssociative($sql . ' ORDER BY name ASC');
    }

    /* --------------------------------------------------------------- categories */

    public function categoryCount(): int
    {
        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM category');
    }

    /** @return list<array<string,mixed>> */
    public function categoryPage(int $limit, int $offset): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT * FROM category ORDER BY id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );
    }

    /** @return array<string,mixed>|null */
    public function categoryFind(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM category WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> the active categories, for every product form */
    public function categoriesActive(): array
    {
        return $this->db()->fetchAllAssociative(
            "SELECT id, name FROM category WHERE status = '1' ORDER BY name ASC"
        );
    }

    public function categoryInsert(string $name, int $userId): int
    {
        $this->db()->insert('category', [
            'name' => $name,
            'created_user_id' => $userId,
            'created_datetime' => date('Y-m-d H:i:s'),
            'updated_user_id' => '0',
            'updated_datetime' => '0000-00-00 00:00:00',
            'status' => '1',
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function categoryUpdate(int $id, array $data): void
    {
        $this->db()->update('category', $data, ['id' => $id]);
    }

    public function categoryDelete(int $id): void
    {
        $this->db()->delete('category', ['id' => $id]);
    }

    /**
     * How many products still sit in this category.
     *
     * Legacy deletes the category regardless, leaving products pointing at a
     * missing category (they render as "-" in the list). The operator is told how
     * many that affects before it happens; the delete itself stays allowed, so a
     * shop can still clean up a category it no longer uses.
     */
    public function categoryProductCount(int $id): int
    {
        return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM products WHERE category = ?', [$id]);
    }

    /* --------------------------------------------------------------- price list */

    /** @return list<array<string,mixed>> */
    public function priceList(): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT p.id, p.name, p.code, p.category, p.wholesale_price, p.retail_price, c.name AS category_name
               FROM products p
          LEFT JOIN category c ON c.id = p.category
           ORDER BY c.name ASC, p.name ASC'
        );
    }
}
