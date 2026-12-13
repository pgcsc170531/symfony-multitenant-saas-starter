<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

/**
 * "What was on the shelf at the end of that day" — the shop's reverse walk:
 *
 *     current qty + sold after − received after − returned after, floored at 0
 *
 * This is the definition both reports use (F3.2's sold-by-products and F3.4's
 * multi-branch). It lives here, once, taking the connection it should read from,
 * because the multi-branch report walks **other branch databases** and must not
 * grow a second, slightly different copy of the arithmetic.
 *
 * Four grouped queries answer the whole catalogue, whatever its size — the legacy
 * asked four questions per product.
 */
final class StockWalk
{
    /**
     * @param  string $at       a `Y-m-d` date; the walk is at its 23:59:59
     * @param  int    $outletId 0 = every outlet in that database
     * @return array<string,float> product code => quantity
     */
    public function at(Connection $db, string $at, int $outletId = 0): array
    {
        $endOfDay = date('Y-m-d 23:59:59', strtotime($at));

        $inventory = $this->sumByProduct($db, 'SELECT product_code, SUM(qty) AS qty FROM inventory'
            . ($outletId > 0 ? ' WHERE outlet_id = ?' : '')
            . ' GROUP BY product_code', $outletId > 0 ? [$outletId] : []);

        $soldAfter = $this->sumByProduct(
            $db,
            'SELECT oi.product_code, SUM(oi.qty) AS qty FROM order_items oi'
            . ' INNER JOIN orders o ON o.id = oi.order_id'
            . ' WHERE o.ordered_datetime > ? AND o.status = 1'
            . ($outletId > 0 ? ' AND o.outlet_id = ?' : '')
            . ' GROUP BY oi.product_code',
            $outletId > 0 ? [$endOfDay, $outletId] : [$endOfDay]
        );

        $receivedAfter = $this->sumByProduct(
            $db,
            'SELECT poi.product_code, SUM(poi.received_qty) AS qty FROM purchase_order_items poi'
            . ' INNER JOIN purchase_order po ON po.id = poi.po_id'
            . ' WHERE po.received_datetime > ?'
            . ($outletId > 0 ? ' AND po.outlet_id = ?' : '')
            . ' GROUP BY poi.product_code',
            $outletId > 0 ? [$endOfDay, $outletId] : [$endOfDay]
        );

        $returnedAfter = $this->sumByProduct(
            $db,
            'SELECT ri.product_code, SUM(ri.qty) AS qty FROM return_items ri'
            . ' INNER JOIN orders o ON o.id = ri.order_id'
            . ' WHERE o.updated_datetime > ?'
            . ($outletId > 0 ? ' AND o.outlet_id = ?' : '')
            . ' GROUP BY ri.product_code',
            $outletId > 0 ? [$endOfDay, $outletId] : [$endOfDay]
        );

        $out = [];

        foreach (array_unique(array_merge(array_keys($inventory), array_keys($soldAfter))) as $code) {
            $historic = ($inventory[$code] ?? 0.0)
                + ($soldAfter[$code] ?? 0.0)
                - ($receivedAfter[$code] ?? 0.0)
                - ($returnedAfter[$code] ?? 0.0);

            $out[(string) $code] = $historic < 0 ? 0.0 : $historic;
        }

        return $out;
    }

    /**
     * @param  list<mixed> $params
     * @return array<string,float>
     */
    private function sumByProduct(Connection $db, string $sql, array $params): array
    {
        try {
            $rows = $db->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            $out[(string) $row['product_code']] = (float) $row['qty'];
        }

        return $out;
    }
}
