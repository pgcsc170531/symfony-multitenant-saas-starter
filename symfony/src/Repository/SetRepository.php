<?php

namespace App\Repository;

use App\Tenancy\TenantContext;

/**
 * Collection sets ("sets") — a bundle of products sold together, and whether the
 * shelf can actually fill one right now.
 *
 * This is a straight port of `Constant_model::sets_for_outlet()`, including its
 * arithmetic and its sentences, because the till has printed those sentences to
 * customers for years ("Coke needs 2, 1 in stock"). Changing the wording or the
 * `sets_available` rule would change what a cashier tells a customer at the
 * counter.
 *
 *   sets_available = the smallest `floor(stock / required_qty)` across the members
 *   sellable       = the set is on, has members, no member is missing/disabled,
 *                    and at least one whole set can be built
 *
 * Nothing here writes: a set is sold by putting its members in the cart, and the
 * sale itself writes ordinary `order_items` rows carrying `set_code`.
 */
final class SetRepository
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

    /** Is the collection-sale feature switched on for this business? */
    public function enabled(): bool
    {
        if (!$this->setting->has('collection_sale')) {
            return false;
        }

        return (int) $this->setting->get('collection_sale', '0') === 1;
    }

    /**
     * Every live set for one outlet, keyed by set code.
     *
     * @return array<string,array<string,mixed>>
     */
    public function forOutlet(int $outletId): array
    {
        if (!$this->tablesExist()) {
            return [];
        }

        try {
            $sets = $this->db()->fetchAllAssociative(
                'SELECT ps.id, ps.code, ps.name, ps.description, ps.category, ps.status,
                        COALESCE(c.name, \'\') AS category_name
                   FROM product_sets ps
                   LEFT JOIN category c ON c.id = ps.category
                  WHERE ps.deleted_at IS NULL
                  ORDER BY ps.sort_order ASC, ps.name ASC'
            );

            if ($sets === []) {
                return [];
            }

            $members = $this->db()->fetchAllAssociative(
                'SELECT psi.set_id, psi.product_code, psi.qty, p.name, p.status AS product_status,
                        p.retail_price, COALESCE(p.wholesale_price, 0) AS wholesale_price,
                        COALESCE(inv.qty, 0) AS in_stock
                   FROM product_set_items psi
                   LEFT JOIN products p ON p.code = psi.product_code
                   LEFT JOIN (SELECT product_code, SUM(qty) AS qty
                                FROM inventory
                               WHERE outlet_id = ?
                               GROUP BY product_code) inv ON inv.product_code = psi.product_code
                  ORDER BY psi.set_id ASC, psi.sort_order ASC, psi.id ASC',
                [$outletId]
            );
        } catch (\Throwable) {
            return [];
        }

        $bySet = [];

        foreach ($members as $m) {
            $bySet[(int) $m['set_id']][] = $m;
        }

        $out = [];

        foreach ($sets as $s) {
            $setId = (int) $s['id'];
            $rows = $bySet[$setId] ?? [];

            $set = [
                'id' => $setId,
                'code' => (string) $s['code'],
                'name' => (string) $s['name'],
                'sellable' => false,
                'sets_available' => 0,
                'reason' => '',
                'retail_total' => 0.0,
                'wholesale_total' => 0.0,
                'members' => [],
            ];

            $short = [];
            $missing = [];
            $minSets = null;

            foreach ($rows as $m) {
                $req = (int) $m['qty'];
                if ($req < 1) {
                    $req = 1;
                }

                $stock = (float) $m['in_stock'];
                $active = ($m['name'] !== null) && ((int) $m['product_status'] === 1);
                $supported = ($active && $stock >= $req) ? (int) floor($stock / $req) : 0;
                $label = ($m['name'] !== null) ? (string) $m['name'] : (string) $m['product_code'];

                $line = [
                    'pcode' => (string) $m['product_code'],
                    'name' => $label,
                    'required_qty' => $req,
                    'price' => (float) $m['retail_price'],
                    'wholesale_price' => (float) $m['wholesale_price'],
                    'retail' => (float) $m['retail_price'],
                    'wholesale' => (float) $m['wholesale_price'],
                    'in_stock' => $stock,
                    'sets_supported' => $supported,
                    'short' => ($active && $stock < $req) ? ($req - $stock) : 0,
                    'active' => $active,
                ];

                $set['retail_total'] += (float) $m['retail_price'] * $req;
                $set['wholesale_total'] += (float) $m['wholesale_price'] * $req;
                $set['members'][] = $line;

                if (!$active) {
                    $missing[] = $label;
                } elseif ($stock < $req) {
                    $short[] = $line;
                }

                $minSets = ($minSets === null) ? $supported : min($minSets, $supported);
            }

            $set['sets_available'] = ($minSets === null) ? 0 : (int) $minSets;
            $set['sellable'] = ((int) $s['status'] === 1)
                && (\count($rows) > 0)
                && ($missing === [])
                && ($set['sets_available'] >= 1);

            // The exact sentence the legacy tile shows — the cashier reads it out.
            if ($rows === []) {
                $set['reason'] = 'No items in this set yet.';
            } elseif ($missing !== []) {
                $set['reason'] = 'Not available any more: ' . implode(', ', \array_slice($missing, 0, 3));
            } elseif ($set['sets_available'] < 1) {
                $parts = [];
                foreach (\array_slice($short, 0, 3) as $line) {
                    $parts[] = $line['name'] . ' needs ' . $line['required_qty']
                        . ', ' . $line['in_stock'] . ' in stock';
                }
                $set['reason'] = implode('; ', $parts);
            } elseif ((int) $s['status'] !== 1) {
                $set['reason'] = 'Switched off by the shop.';
            }

            $out[(string) $s['code']] = $set;
        }

        return $out;
    }

    /**
     * Are the set tables there at all? Asked with a cheap probe rather than through
     * the schema manager: an install that predates the feature simply has no tables,
     * and that is a "no sets" answer, not an error.
     */
    private function tablesExist(): bool
    {
        try {
            $this->db()->fetchOne('SELECT 1 FROM product_sets LIMIT 1');
            $this->db()->fetchOne('SELECT 1 FROM product_set_items LIMIT 1');
        } catch (\Throwable) {
            return [];
        }

        return true;
    }

}
