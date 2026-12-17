<?php

declare(strict_types=1);

namespace App\Repository;

use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F5.5 — Restaurant running cost: data access.
 *
 * A verbatim port of the `Constant_model` restaurant section:
 * `running_cost_sheet`, `running_cost_save`, `running_cost_categories`,
 * `running_cost_total`, `running_cost_by_category`, `running_cost_by_day`,
 * `sales_summary`, `sales_by_day`, `overhead_total`, `day_margin` and
 * `running_categories_in_expenses`. The category IS the item; a line with
 * `category_id = NULL` is "Unitemised" and never blended into a real category.
 */
final class RestaurantRepository
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SettingRepository $setting,
    ) {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /** Restaurant mode from the business type or the explicit switch. */
    public function isRestaurantMode(): bool
    {
        if ((string) $this->setting->get('business_type', '') === 'restaurant_food') {
            return true;
        }

        if (!$this->setting->has('restaurant_mode')) {
            return false;
        }

        return (int) $this->setting->get('restaurant_mode', 0) === 1;
    }

    /** Which outlet this screen is about (legacy `_outlet`). */
    public function outletFor(SessionUser $user, int $requested = 0): int
    {
        if ($requested > 0 && \in_array((int) $user->role, [1, 2], true)) {
            return $requested;
        }

        if ((int) $user->outlet > 0) {
            return (int) $user->outlet;
        }

        try {
            $first = $this->db()->fetchOne(
                "SELECT id FROM outlets WHERE status = '1' ORDER BY name ASC LIMIT 1"
            );
        } catch (\Throwable) {
            $first = false;
        }

        return $first !== false ? (int) $first : 0;
    }

    /** @return list<array<string,mixed>> */
    public function activeOutlets(): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                "SELECT id, name FROM outlets WHERE status = '1' ORDER BY name ASC"
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return list<array{id:int,name:string,usage:int}> */
    public function categories(string $kind = 'running', int $outletId = 0): array
    {
        try {
            $hasKind = (bool) $this->db()->fetchOne(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_categories'
                    AND COLUMN_NAME = 'kind'"
            );

            if (!$hasKind) {
                return [];
            }
        } catch (\Throwable) {
            return [];
        }

        $usage = [];

        if ($outletId > 0) {
            try {
                $since = date('Y-m-d', strtotime('-30 days'));
                $rows = $this->db()->fetchAllAssociative(
                    'SELECT i.category_id, COUNT(*) AS n
                       FROM restaurant_running_cost_items i
                       JOIN restaurant_running_costs rc ON rc.id = i.running_cost_id
                      WHERE rc.outlet_id = ? AND rc.cost_date >= ? AND i.category_id IS NOT NULL
                   GROUP BY i.category_id',
                    [$outletId, $since]
                );

                foreach ($rows as $r) {
                    $usage[(int) $r['category_id']] = (int) $r['n'];
                }
            } catch (\Throwable) {
                $usage = [];
            }
        }

        try {
            $cats = $this->db()->fetchAllAssociative(
                'SELECT id, name FROM expense_categories WHERE kind = ? AND status = 1 ORDER BY name ASC',
                [$kind]
            );
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($cats as $c) {
            $out[] = [
                'id' => (int) $c['id'],
                'name' => (string) $c['name'],
                'usage' => $usage[(int) $c['id']] ?? 0,
            ];
        }

        usort($out, static function (array $a, array $b): int {
            if ($a['usage'] === $b['usage']) {
                return strcasecmp($a['name'], $b['name']);
            }

            return $a['usage'] < $b['usage'] ? 1 : -1;
        });

        return $out;
    }

    /** @return array<string,mixed>|null */
    public function sheet(int $outletId, string $date): ?array
    {
        try {
            $head = $this->db()->fetchAssociative(
                'SELECT * FROM restaurant_running_costs WHERE outlet_id = ? AND cost_date = ?',
                [$outletId, $date]
            );
        } catch (\Throwable) {
            return null;
        }

        if ($head === false) {
            return null;
        }

        $rows = $this->db()->fetchAllAssociative(
            "SELECT i.id, i.category_id, i.amount, i.note,
                    COALESCE(c.name, '') AS category_name
               FROM restaurant_running_cost_items i
          LEFT JOIN expense_categories c ON c.id = i.category_id
              WHERE i.running_cost_id = ?
           ORDER BY i.sort_order ASC, i.id ASC",
            [(int) $head['id']]
        );

        $items = [];
        $total = 0.0;

        foreach ($rows as $r) {
            $items[] = [
                'id' => (int) $r['id'],
                'category_id' => $r['category_id'] === null ? null : (int) $r['category_id'],
                'category_name' => (string) $r['category_name'],
                'amount' => (float) $r['amount'],
                'note' => (string) $r['note'],
            ];
            $total += (float) $r['amount'];
        }

        return [
            'id' => (int) $head['id'],
            'outlet_id' => (int) $head['outlet_id'],
            'cost_date' => (string) $head['cost_date'],
            'note' => (string) $head['note'],
            'total' => round($total, 2),
            'items' => $items,
        ];
    }

    /**
     * Save or clear one day's sheet; the whole sheet is replaced each time.
     *
     * @param list<array{category_id?:mixed,amount?:mixed,note?:mixed}> $lines
     * @return int|null sheet id, or null when the day was cleared
     */
    public function save(int $outletId, string $date, array $lines, string $note, int $userId): ?int
    {
        if ($outletId <= 0) {
            return null;
        }

        $clean = [];

        foreach ($lines as $line) {
            if (!\is_array($line)) {
                continue;
            }

            $amount = isset($line['amount']) ? (float) $line['amount'] : 0.0;

            if ($amount <= 0) {
                continue;
            }

            $cat = (isset($line['category_id']) && $line['category_id'] !== '' && $line['category_id'] !== null)
                ? (int) $line['category_id']
                : null;

            $clean[] = [
                'category_id' => $cat !== null && $cat > 0 ? $cat : null,
                'amount' => round($amount, 2),
                'note' => mb_substr(strip_tags((string) ($line['note'] ?? '')), 0, 255),
            ];
        }

        $note = mb_substr($note, 0, 255);
        $db = $this->db();

        try {
            $head = $db->fetchAssociative(
                'SELECT id FROM restaurant_running_costs WHERE outlet_id = ? AND cost_date = ?',
                [$outletId, $date]
            );
        } catch (\Throwable) {
            return null;
        }

        $now = date('Y-m-d H:i:s');

        if ($clean === []) {
            if ($head !== false) {
                try {
                    $db->delete('restaurant_running_cost_items', ['running_cost_id' => (int) $head['id']]);
                    $db->delete('restaurant_running_costs', ['id' => (int) $head['id']]);

                    return null;
                } catch (\Throwable) {
                    return null;
                }
            }

            return null;
        }

        $db->beginTransaction();

        try {
            if ($head !== false) {
                $headId = (int) $head['id'];
                $db->update('restaurant_running_costs', [
                    'note' => $note,
                    'updated_user_id' => $userId,
                    'updated_datetime' => $now,
                ], ['id' => $headId]);
            } else {
                $db->insert('restaurant_running_costs', [
                    'outlet_id' => $outletId,
                    'cost_date' => $date,
                    'note' => $note,
                    'created_user_id' => $userId,
                    'created_datetime' => $now,
                    'updated_user_id' => $userId,
                    'updated_datetime' => $now,
                ]);
                $headId = (int) $db->lastInsertId();
            }

            $db->delete('restaurant_running_cost_items', ['running_cost_id' => $headId]);

            $sort = 0;

            foreach ($clean as $line) {
                $db->insert('restaurant_running_cost_items', [
                    'running_cost_id' => $headId,
                    'category_id' => $line['category_id'],
                    'amount' => $line['amount'],
                    'note' => $line['note'],
                    'sort_order' => $sort++,
                ]);
            }

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();

            throw $e;
        }

        return $headId;
    }

    public function total(int $outletId, string $from, string $to): float
    {
        try {
            $value = $this->db()->fetchOne(
                'SELECT COALESCE(SUM(i.amount), 0) AS t
                   FROM restaurant_running_cost_items i
                   JOIN restaurant_running_costs rc ON rc.id = i.running_cost_id
                  WHERE rc.outlet_id = ? AND rc.cost_date >= ? AND rc.cost_date <= ?',
                [$outletId, $from, $to]
            );
        } catch (\Throwable) {
            return 0.0;
        }

        return round((float) $value, 2);
    }

    /** @return list<array<string,mixed>> */
    public function byCategory(int $outletId, string $from, string $to): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                "SELECT i.category_id,
                        COALESCE(c.name, '') AS category_name,
                        COALESCE(SUM(i.amount), 0) AS amount,
                        COUNT(*) AS `lines`
                   FROM restaurant_running_cost_items i
                   JOIN restaurant_running_costs rc ON rc.id = i.running_cost_id
              LEFT JOIN expense_categories c ON c.id = i.category_id
                  WHERE rc.outlet_id = ? AND rc.cost_date >= ? AND rc.cost_date <= ?
               GROUP BY i.category_id, c.name
               ORDER BY amount DESC",
                [$outletId, $from, $to]
            );
        } catch (\Throwable) {
            return [];
        }

        $total = 0.0;

        foreach ($rows as $r) {
            $total += (float) $r['amount'];
        }

        $out = [];

        foreach ($rows as $r) {
            $amount = (float) $r['amount'];
            $unitemised = $r['category_id'] === null;
            $name = (string) $r['category_name'];

            $out[] = [
                'category_id' => $unitemised ? null : (int) $r['category_id'],
                'category_name' => $name === '' ? 'Unitemised' : $name,
                'unitemised' => $unitemised,
                'amount' => round($amount, 2),
                'lines' => (int) $r['lines'],
                'share' => $total > 0 ? round(($amount / $total) * 100, 1) : 0.0,
            ];
        }

        return $out;
    }

    /** @return array<string,float> cost_date => amount, newest first */
    public function byDay(int $outletId, string $from, string $to): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT rc.cost_date, COALESCE(SUM(i.amount), 0) AS amount
                   FROM restaurant_running_costs rc
              LEFT JOIN restaurant_running_cost_items i ON i.running_cost_id = rc.id
                  WHERE rc.outlet_id = ? AND rc.cost_date >= ? AND rc.cost_date <= ?
               GROUP BY rc.id, rc.cost_date
               ORDER BY rc.cost_date DESC',
                [$outletId, $from, $to]
            );
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $r) {
            $out[(string) $r['cost_date']] = round((float) $r['amount'], 2);
        }

        return $out;
    }

    /** @return array{sales:float,returns:float,net_sales:float} */
    public function salesSummary(int $outletId, string $from, string $to): array
    {
        $start = date('Y-m-d 00:00:00', strtotime($from));
        $end = date('Y-m-d 23:59:59', strtotime($to));
        $outletSql = $outletId > 0 ? ' AND o.outlet_id = ' . (int) $outletId : '';

        try {
            $sales = (float) $this->db()->fetchOne(
                'SELECT COALESCE(SUM(grandtotal), 0) FROM orders o
                  WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 1'
                . $outletSql,
                [$start, $end]
            );
            $returns = (float) $this->db()->fetchOne(
                'SELECT COALESCE(SUM(-1 * grandtotal), 0) FROM orders o
                  WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 2'
                . $outletSql,
                [$start, $end]
            );
        } catch (\Throwable) {
            $sales = 0.0;
            $returns = 0.0;
        }

        return [
            'sales' => round($sales, 2),
            'returns' => round($returns, 2),
            'net_sales' => round($sales - $returns, 2),
        ];
    }

    /** @return array<string,array{date:string,sales:float,returns:float,net_sales:float}> */
    public function salesByDay(int $outletId, string $from, string $to): array
    {
        $start = date('Y-m-d 00:00:00', strtotime($from));
        $end = date('Y-m-d 23:59:59', strtotime($to));
        $outletSql = $outletId > 0 ? ' AND o.outlet_id = ' . (int) $outletId : '';

        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT DATE(o.ordered_datetime) AS d,
                        COALESCE(SUM(CASE WHEN o.status = 1 THEN o.grandtotal ELSE 0 END), 0) AS sales,
                        COALESCE(SUM(CASE WHEN o.status = 2 THEN -1 * o.grandtotal ELSE 0 END), 0) AS returns
                   FROM orders o
                  WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ?
                    AND o.status IN (1, 2)' . $outletSql . '
               GROUP BY DATE(o.ordered_datetime)
               ORDER BY d DESC',
                [$start, $end]
            );
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $r) {
            $date = (string) $r['d'];
            $sales = (float) $r['sales'];
            $returns = (float) $r['returns'];

            $out[$date] = [
                'date' => $date,
                'sales' => round($sales, 2),
                'returns' => round($returns, 2),
                'net_sales' => round($sales - $returns, 2),
            ];
        }

        return $out;
    }

    /** @return array{count:int,total:float} */
    public function runningCategoriesInExpenses(int $outletId, string $from, string $to): array
    {
        $start = date('Y-m-d 00:00:00', strtotime($from));
        $end = date('Y-m-d 23:59:59', strtotime($to));
        $outletSql = $outletId > 0 ? ' AND e.outlet_id = ' . (int) $outletId : '';

        try {
            $row = $this->db()->fetchAssociative(
                "SELECT COUNT(*) AS n, COALESCE(SUM(e.amount), 0) AS t
                   FROM expenses e
                   JOIN expense_categories c ON c.id = e.expense_category
                  WHERE e.created_datetime >= ? AND e.created_datetime <= ?
                    AND e.status = 1 AND c.kind = 'running'" . $outletSql,
                [$start, $end]
            );
        } catch (\Throwable) {
            return ['count' => 0, 'total' => 0.0];
        }

        return [
            'count' => $row === false ? 0 : (int) $row['n'],
            'total' => $row === false ? 0.0 : round((float) $row['t'], 2),
        ];
    }

    public function overheadTotal(int $outletId, string $from, string $to): float
    {
        $start = date('Y-m-d 00:00:00', strtotime($from));
        $end = date('Y-m-d 23:59:59', strtotime($to));
        $outletSql = $outletId > 0 ? ' AND e.outlet_id = ' . (int) $outletId : '';

        try {
            $hasKind = (bool) $this->db()->fetchOne(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expense_categories'
                    AND COLUMN_NAME = 'kind'"
            );

            $sql = $hasKind
                ? 'SELECT COALESCE(SUM(e.amount), 0) FROM expenses e
                   LEFT JOIN expense_categories c ON c.id = e.expense_category
                   WHERE e.created_datetime >= ? AND e.created_datetime <= ?
                     AND e.status = 1 AND (c.kind IS NULL OR c.kind = \'overhead\')' . $outletSql
                : 'SELECT COALESCE(SUM(e.amount), 0) FROM expenses e
                   WHERE e.created_datetime >= ? AND e.created_datetime <= ?
                     AND e.status = 1' . $outletSql;

            $value = $this->db()->fetchOne($sql, [$start, $end]);
        } catch (\Throwable) {
            return 0.0;
        }

        return round((float) $value, 2);
    }

    /** @return array<string,mixed> */
    public function dayMargin(int $outletId, string $date): array
    {
        $sales = $this->salesSummary($outletId, $date, $date);
        $sheet = $this->sheet($outletId, $date);
        $cost = $sheet !== null ? (float) $sheet['total'] : 0.0;
        $margin = round($sales['net_sales'] - $cost, 2);
        $pct = $sales['net_sales'] > 0 ? round(($margin / $sales['net_sales']) * 100, 1) : 0.0;

        return [
            'date' => $date,
            'outlet_id' => $outletId,
            'sales' => $sales['sales'],
            'returns' => $sales['returns'],
            'net_sales' => $sales['net_sales'],
            'running_cost' => round($cost, 2),
            'margin' => $margin,
            'margin_pct' => $pct,
            'entered' => $sheet !== null,
            'items' => $sheet !== null ? \count($sheet['items']) : 0,
        ];
    }

    public function daysEntered(int $outletId, string $from, string $to): int
    {
        try {
            return (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM restaurant_running_costs
                  WHERE outlet_id = ? AND cost_date >= ? AND cost_date <= ?',
                [$outletId, $from, $to]
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Everything the report screen needs, assembled exactly as `_report_data`.
     *
     * @return array<string,mixed>
     */
    public function report(int $outletId, string $from, string $to): array
    {
        $sales = $this->salesSummary($outletId, $from, $to);
        $cost = $this->total($outletId, $from, $to);
        $overhead = $this->overheadTotal($outletId, $from, $to);
        $margin = round($sales['net_sales'] - $cost, 2);
        $marginPct = $sales['net_sales'] > 0 ? round(($margin / $sales['net_sales']) * 100, 1) : 0.0;
        $net = round($margin - $overhead, 2);

        $costByDay = $this->byDay($outletId, $from, $to);
        $salesByDay = $this->salesByDay($outletId, $from, $to);
        $days = [];

        foreach ($salesByDay as $date => $s) {
            $c = $costByDay[$date] ?? 0.0;
            $m = round($s['net_sales'] - $c, 2);

            $days[] = [
                'date' => $date,
                'sales' => $s['net_sales'],
                'cost' => $c,
                'entered' => \array_key_exists($date, $costByDay),
                'margin' => $m,
                'margin_pct' => $s['net_sales'] > 0 ? round(($m / $s['net_sales']) * 100, 1) : 0.0,
            ];
        }

        foreach ($costByDay as $date => $c) {
            if (isset($salesByDay[$date])) {
                continue;
            }

            $days[] = [
                'date' => $date,
                'sales' => 0.0,
                'cost' => $c,
                'entered' => true,
                'margin' => round(0 - $c, 2),
                'margin_pct' => 0.0,
            ];
        }

        usort($days, static function (array $a, array $b): int {
            return strcmp((string) $b['date'], (string) $a['date']);
        });

        $daysEntered = $this->daysEntered($outletId, $from, $to);
        $periodDays = (int) ((strtotime($to) - strtotime($from)) / 86400) + 1;

        return [
            'sales' => $sales,
            'running_cost' => $cost,
            'overheads' => $overhead,
            'margin' => $margin,
            'margin_pct' => $marginPct,
            'net' => $net,
            'by_category' => $this->byCategory($outletId, $from, $to),
            'days' => $days,
            'days_entered' => $daysEntered,
            'period_days' => $periodDays,
            'missing_days' => max(0, $periodDays - $daysEntered),
            'dupes' => $this->runningCategoriesInExpenses($outletId, $from, $to),
        ];
    }
}