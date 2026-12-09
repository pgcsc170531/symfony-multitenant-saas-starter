<?php

namespace App\Repository;

use App\Tenancy\TenantContext;

/**
 * Stock takes — a physical count, then one decision about what to do with it.
 *
 * Ported from `Stock_take.php`, with its two safety rules kept and one doubled:
 *
 *   • a count row stores the LIVE system quantity at the moment of counting, plus
 *     the variance the counter saw. That snapshot is the report — later sales must
 *     not rewrite yesterday's count;
 *   • applying a count adds the VARIANCE to live stock instead of overwriting it,
 *     so a sale made while counting is preserved rather than erased. It lands on
 *     the OLDEST inventory row, because the table is not unique on
 *     (product_code, outlet_id) and an unqualified update multiplied the
 *     correction across every duplicate row.
 *
 * A count can never be written to outlet 0: a session that expired used to write
 * rows for a non-existent outlet, invisible to every stock screen.
 */
final class StockTakeRepository
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly ProductsRepository $products,
    ) {
    }

    private function db(): \Doctrine\DBAL\Connection
    {
        return $this->tenant->db();
    }

    /**
     * Counts for the list screen: this outlet's, or every outlet for an owner who
     * has none of their own.
     *
     * @return list<array<string,mixed>>
     */
    public function takes(?int $outletId = null): array
    {
        $sql = 'SELECT st.*, o.name AS outlet_name, u.fullname AS user_name
                  FROM stock_takes st
             LEFT JOIN outlets o ON o.id = st.outlet_id
             LEFT JOIN users u ON u.id = st.created_user_id';
        $params = [];

        if ($outletId !== null && $outletId > 0) {
            $sql .= ' WHERE st.outlet_id = ?';
            $params[] = $outletId;
        }

        return $this->db()->fetchAllAssociative($sql . ' ORDER BY st.id DESC LIMIT 200', $params);
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT st.*, o.name AS outlet_name FROM stock_takes st
          LEFT JOIN outlets o ON o.id = st.outlet_id
              WHERE st.id = ? LIMIT 1',
            [$id]
        );

        return $row === false ? null : $row;
    }

    /** Start a count for one outlet. Reference is unique to the second. */
    public function start(int $outletId, int $userId): int
    {
        $this->db()->insert('stock_takes', [
            'reference_no' => 'ST-' . date('YmdHis'),
            'outlet_id' => $outletId,
            'status' => 0,
            'created_user_id' => $userId,
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Rows already counted in this session, keyed by product code.
     *
     * @return array<string,array<string,mixed>>
     */
    public function counted(int $takeId): array
    {
        $rows = $this->db()->fetchAllAssociative(
            'SELECT * FROM stock_take_items WHERE stock_take_id = ?',
            [$takeId]
        );

        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['product_code']] = $row;
        }

        return $out;
    }

    /**
     * Active products with the quantity this outlet holds right now.
     *
     * @return list<array<string,mixed>>
     */
    public function productsForCount(int $outletId): array
    {
        return $this->db()->fetchAllAssociative(
            "SELECT p.code, p.name, COALESCE(inv.qty, 0) AS current_qty
               FROM products p
          LEFT JOIN (SELECT product_code, SUM(qty) AS qty
                       FROM inventory WHERE outlet_id = ? GROUP BY product_code) inv
                 ON inv.product_code = p.code
              WHERE p.status = '1'
           ORDER BY p.name ASC",
            [$outletId]
        );
    }

    /**
     * Save one count row, storing the live system quantity at this second.
     *
     * @return array{system_qty:float,variance:float}
     */
    public function saveCount(int $takeId, string $code, int $outletId, float $counted, float $costPrice, int $userId): array
    {
        $systemQty = (float) ($this->db()->fetchOne(
            'SELECT COALESCE(SUM(qty), 0) FROM inventory WHERE product_code = ? AND outlet_id = ?',
            [$code, $outletId]
        ) ?? 0);

        $variance = $counted - $systemQty;
        $row = [
            'system_qty' => $systemQty,
            'counted_qty' => $counted,
            'variance' => $variance,
            'cost_price' => $costPrice,
            'variance_value' => $variance * $costPrice,
            'counted_by_user_id' => $userId,
            'counted_datetime' => date('Y-m-d H:i:s'),
            'status' => 1,
        ];

        $existingId = $this->db()->fetchOne(
            'SELECT id FROM stock_take_items WHERE stock_take_id = ? AND product_code = ? AND outlet_id = ? LIMIT 1',
            [$takeId, $code, $outletId]
        );

        if ($existingId !== false && $existingId !== null) {
            $this->db()->update('stock_take_items', $row, ['id' => (int) $existingId]);
        } else {
            $this->db()->insert('stock_take_items', $row + [
                'stock_take_id' => $takeId,
                'product_code' => $code,
                'outlet_id' => $outletId,
            ]);
        }

        return ['system_qty' => $systemQty, 'variance' => $variance];
    }

    /**
     * Apply every counted row to live stock and close the count.
     *
     * The variance is ADDED, so anything sold while the shelf was being counted is
     * preserved. Items are marked 2 (applied) and the header 1 (closed).
     *
     * @return array{items:int,closed_at:string}
     */
    public function apply(int $takeId, int $fallbackOutletId): array
    {
        $items = $this->db()->fetchAllAssociative(
            'SELECT * FROM stock_take_items WHERE stock_take_id = ? AND status = 1',
            [$takeId]
        );

        $db = $this->db();
        $db->beginTransaction();

        try {
            $applied = 0;

            foreach ($items as $item) {
                $outletId = (int) $item['outlet_id'];

                if ($outletId <= 0) {
                    $outletId = $fallbackOutletId;
                }

                $variance = (float) $item['variance'];

                if ($variance !== 0.0 && $outletId > 0) {
                    // addStock() adjusts the oldest row and writes a COMPLETE row
                    // when the outlet has none — the legacy insert left out
                    // new_qty/new_qty_date/updatetime and was refused by MySQL.
                    $this->products->addStock((string) $item['product_code'], $outletId, $variance);
                }

                $db->update('stock_take_items', ['status' => 2], ['id' => (int) $item['id']]);
                $applied++;
            }

            $closedAt = date('Y-m-d H:i:s');
            $db->update('stock_takes', ['status' => 1, 'closed_datetime' => $closedAt], ['id' => $takeId]);

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();

            throw $e;
        }

        return ['items' => $applied, 'closed_at' => $closedAt];
    }

    /**
     * The finished report: the counted rows with product names.
     *
     * @return list<array<string,mixed>>
     */
    public function reportItems(int $takeId): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT sti.*, p.name
               FROM stock_take_items sti
          LEFT JOIN products p ON p.code = sti.product_code
              WHERE sti.stock_take_id = ?
           ORDER BY p.name ASC',
            [$takeId]
        );
    }
}
