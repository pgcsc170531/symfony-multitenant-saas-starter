<?php

namespace App\Repository;

use App\Branch\BranchLinkRepository;
use App\Branch\SupplyRepository;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Tenancy\TenantContext;

/**
 * The dashboard's figures — a line-by-line port of `Dashboard::dashboard_data()`
 * and `Dashboard::notifications()`.
 *
 * Two rules are load-bearing and must stay exactly as the CI3 code has them:
 *
 * 1. **Cashier accountability.** An admin (role 1–2) sees the whole business;
 *    staff (role ≥ 3) sees only the orders they wrote themselves. Purchases,
 *    expenses and cash flow stay business-wide — they are not the cashier's.
 *
 * 2. **Returns are sales with a negative total** (status 2), so the day's takings
 *    are `sales − returns`. Both figures travel; the net one is the headline and
 *    the refund is named next to it, never folded away.
 *
 * Gross margin is gated by its own permission (`dashboard.gross_margin`) and is
 * not even computed for a role without it, so nothing leaks in the JSON.
 */
final class DashboardRepository
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SettingRepository $setting,
        private readonly CustomerRepository $customers,
        private readonly Permissions $permissions,
        private readonly BranchLinkRepository $links,
        private readonly SupplyRepository $supplies,
    ) {
    }

    private function db(): \Doctrine\DBAL\Connection
    {
        return $this->tenant->db();
    }

    private function scoped(SessionUser $user): bool
    {
        return $user->role >= 3;
    }

    /** @return array<string,mixed> */
    public function overview(SessionUser $user): array
    {
        $today = date('Y-m-d');
        $start = $today . ' 00:00:00';
        $end = $today . ' 23:59:59';

        $scoped = $this->scoped($user);
        $salesScope = $scoped ? ' AND created_user_id = ' . (int) $user->id : '';
        $salesScopeO = $scoped ? ' AND o.created_user_id = ' . (int) $user->id : '';

        $sales = (float) $this->one(
            "SELECT COALESCE(SUM(grandtotal), 0) FROM orders"
            . " WHERE status = 1 AND ordered_datetime >= ? AND ordered_datetime <= ?" . $salesScope,
            [$start, $end]
        );

        $returns = (float) $this->one(
            "SELECT COALESCE(SUM(-1 * grandtotal), 0) FROM orders"
            . " WHERE status = 2 AND ordered_datetime >= ? AND ordered_datetime <= ?" . $salesScope,
            [$start, $end]
        );

        $returnCount = (int) $this->one(
            "SELECT COUNT(*) FROM orders WHERE status = 2 AND ordered_datetime >= ? AND ordered_datetime <= ?" . $salesScope,
            [$start, $end]
        );

        $marginVisible = $user->isSuperAdmin() || $this->hasPermission($user, 'dashboard.gross_margin');
        $margin = 0.0;
        $marginPct = 0.0;

        if ($marginVisible) {
            $tax = (float) $this->one(
                "SELECT COALESCE(SUM(tax), 0) FROM orders"
                . " WHERE status = 1 AND ordered_datetime >= ? AND ordered_datetime <= ?" . $salesScope,
                [$start, $end]
            );

            $cost = (float) $this->one(
                'SELECT COALESCE(SUM(oi.cost * oi.qty), 0) FROM order_items oi'
                . ' JOIN orders o ON o.id = oi.order_id'
                . " WHERE o.status = 1 AND oi.status = '1' AND o.ordered_datetime >= ? AND o.ordered_datetime <= ?"
                . $salesScopeO,
                [$start, $end]
            );

            $margin = round($sales - $tax - $cost, 2);
            $marginPct = $sales > 0 ? round(($margin / $sales) * 100, 1) : 0.0;
        }

        $purchases = (float) $this->one(
            'SELECT COALESCE(SUM(poi.received_qty * poi.cost), 0) FROM purchase_order_items poi'
            . ' JOIN purchase_order po ON po.id = poi.po_id'
            . ' WHERE po.received_datetime >= ? AND po.received_datetime <= ?',
            [$start, $end]
        );

        $expenses = (float) $this->one(
            'SELECT COALESCE(SUM(amount), 0) FROM expenses'
            . ' WHERE status = 1 AND created_datetime >= ? AND created_datetime <= ?',
            [$start, $end]
        );

        $cashFlow = (float) $this->one(
            "SELECT COALESCE(SUM(amount), 0) FROM customer_ledger"
            . " WHERE entry_type = 'credit' AND deleted_at IS NULL"
            . ' AND created_datetime >= ? AND created_datetime <= ?',
            [$start, $end]
        );

        [$outOfStock, $lowStock, $expiring] = $this->stockWatch($today);

        return [
            'currency' => $this->setting->currencySymbol(),
            'today' => [
                'sales' => $sales,
                'returns' => $returns,
                'returns_count' => $returnCount,
                'net_sales' => round($sales - $returns, 2),
                'margin' => $margin,
                'margin_pct' => $marginPct,
                'margin_visible' => $marginVisible,
                'purchases' => $purchases,
                'expenses' => $expenses,
                'cash_flow' => $cashFlow,
                'scoped' => $scoped,
            ],
            'out_of_stock' => \array_slice($outOfStock, 0, 5),
            'low_stock' => \array_slice($lowStock, 0, 5),
            'expiring' => \array_slice($expiring, 0, 5),
            'counts' => [
                'out_of_stock' => \count($outOfStock),
                'low_stock' => \count($lowStock),
                'expiring' => \count($expiring),
                'low_stock_level' => $this->setting->lowStockThreshold(),
            ],
            'top_items' => $this->topItems(),
            'logged_in' => $this->loggedInToday(),
            'outstanding' => $this->outstanding(),
            'supplier' => $this->supplierPayable(),
        ];
    }

    /**
     * Business notifications for the admin modal (AGENTS.md §7.2).
     *
     * @return array<string,mixed>
     */
    public function notifications(SessionUser $user): array
    {
        $today = date('Y-m-d');

        return [
            'currency' => $this->setting->currencySymbol(),
            'supply_requests' => $this->supplyRequestsFor($user),
            'supply_deliveries' => $this->supplyDeliveriesFor($user),
            'today_sales' => (float) $this->one(
                'SELECT COALESCE(SUM(grandtotal), 0) FROM orders WHERE DATE(ordered_datetime) = ?',
                [$today]
            ),
            'low_stock' => $this->lowStockProducts(10),
            'pending_po' => $this->pendingPurchaseOrders(),
            'outstanding' => \array_slice($this->outstanding(), 0, 10),
            'recent_activity' => $this->recentSales(),
            'can_see_margin' => $user->isSuperAdmin() || $this->hasPermission($user, 'dashboard.gross_margin'),
        ];
    }

    /**
     * Supply link requests waiting for this business to accept. Shown as a
     * dashboard alert and inside the admin notification modal; clicking goes to
     * Settings → Branches (supply links).
     *
     * @return list<array<string,mixed>>
     */
    public function supplyRequestsFor(SessionUser $user): array
    {
        if (!$this->permissions->can($user, 'settings.branches')) {
            return [];
        }

        try {
            $incoming = $this->links->supplyLinks()['incoming'] ?? [];
        } catch (\Throwable) {
            return [];
        }

        return array_slice(array_values($incoming), 0, 10);
    }

    /**
     * Supply purchase orders the buyer has received but not yet confirmed in
     * stock. The dashboard alert links straight to the receive screen.
     *
     * @return list<array<string,mixed>>
     */
    public function supplyDeliveriesFor(SessionUser $user): array
    {
        if (!$this->permissions->can($user, 'purchase_order.view')) {
            return [];
        }

        try {
            return $this->supplies->pendingDeliveries(10);
        } catch (\Throwable) {
            return [];
        }
    }

    /* --------------------------------------------------------------- internals */

    private function one(string $sql, array $params): mixed
    {
        try {
            return $this->db()->fetchOne($sql, $params);
        } catch (\Throwable) {
            return 0;
        }
    }

    private function hasPermission(SessionUser $user, string $key): bool
    {
        // Delegated so the dashboard cannot invent a permission rule of its own.
        return $this->permissions->can($user, $key);
    }

    /* -------------------------------------------------- the four "view all" lists */

    /**
     * The full lists behind the dashboard's "view all" pages — the port of CI3
     * `Dashboard::out_of_stock()`, `low_stock()`, `expiring_soon()` and
     * `top_performing()` (`views/dashboard_list.php`).
     *
     * Same queries as `stockWatch()` (the overview's five-row teaser) without
     * the slice: the pages show EVERY row, in the legacy order.
     *
     * @return list<array{code:string,name:string,qty:float}>
     */
    public function outOfStock(): array
    {
        $rows = [];

        foreach ($this->stockRows() as $row) {
            if ((float) $row['qty'] <= 0) {
                $rows[] = ['code' => (string) $row['code'], 'name' => (string) $row['name'], 'qty' => (float) $row['qty']];
            }
        }

        usort($rows, static fn (array $a, array $b): int => $a['qty'] <=> $b['qty']);

        return $rows;
    }

    /** @return list<array{code:string,name:string,qty:float}> */
    public function lowStock(): array
    {
        $threshold = $this->setting->lowStockThreshold();
        $rows = [];

        foreach ($this->stockRows() as $row) {
            $qty = (float) $row['qty'];

            if ($qty > 0 && $qty <= $threshold) {
                $rows[] = ['code' => (string) $row['code'], 'name' => (string) $row['name'], 'qty' => $qty];
            }
        }

        usort($rows, static fn (array $a, array $b): int => $a['qty'] <=> $b['qty']);

        return $rows;
    }

    /** @return list<array{code:string,name:string,exp_date:string}> */
    public function expiringSoon(): array
    {
        $today = date('Y-m-d');
        $in30 = date('Y-m-d', strtotime('+30 days'));
        $rows = [];

        foreach ($this->stockRows() as $row) {
            $exp = (string) ($row['exp_date'] ?? '');

            if ($exp !== '' && $exp !== '0000-00-00' && $exp >= $today && $exp <= $in30) {
                $rows[] = ['code' => (string) $row['code'], 'name' => (string) $row['name'], 'exp_date' => $exp];
            }
        }

        usort($rows, static fn (array $a, array $b): int => strcmp($a['exp_date'], $b['exp_date']));

        return $rows;
    }

    /**
     * The 50 best-selling products of the last 30 days (CI3 `top_performing()`).
     *
     * @return list<array{code:string,name:string,qty:float}>
     */
    public function topPerforming(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                "SELECT oi.product_code AS code, COALESCE(oi.product_name, '') AS name, SUM(oi.qty) AS qty"
                . ' FROM order_items oi JOIN orders o ON o.id = oi.order_id'
                . ' WHERE o.ordered_datetime >= ?'
                . ' GROUP BY oi.product_code, oi.product_name ORDER BY qty DESC LIMIT 50',
                [date('Y-m-d', strtotime('-30 days')) . ' 00:00:00']
            );
        } catch (\Throwable) {
            return [];
        }

        return array_map(
            static fn (array $r): array => [
                'code' => (string) $r['code'],
                'name' => (string) $r['name'],
                'qty' => (float) $r['qty'],
            ],
            $rows
        );
    }

    /** The products-and-stock query the overview teaser and the lists both read. */
    private function stockRows(): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT p.code, p.name, COALESCE(SUM(i.qty), 0) AS qty, p.exp_date'
                . ' FROM products p LEFT JOIN inventory i ON i.product_code = p.code'
                . ' GROUP BY p.code, p.name, p.exp_date'
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Stock per product: out of stock, low, expiring within 30 days.
     *
     * @return array{0:array<int,array>,1:array<int,array>,2:array<int,array>}
     */
    private function stockWatch(string $today): array
    {
        $threshold = $this->setting->lowStockThreshold();
        $in30 = date('Y-m-d', strtotime('+30 days'));

        $rows = $this->stockRows();

        $out = [];
        $low = [];
        $expiring = [];

        foreach ($rows as $row) {
            $qty = (float) $row['qty'];

            if ($qty <= 0) {
                $out[] = ['code' => $row['code'], 'name' => $row['name'], 'qty' => $qty];
            } elseif ($qty <= $threshold) {
                $low[] = ['code' => $row['code'], 'name' => $row['name'], 'qty' => $qty];
            }

            $exp = (string) ($row['exp_date'] ?? '');
            if ($exp !== '' && $exp !== '0000-00-00' && $exp >= $today && $exp <= $in30) {
                $expiring[] = ['code' => $row['code'], 'name' => $row['name'], 'exp_date' => $exp];
            }
        }

        return [$out, $low, $expiring];
    }

    /** @return array<int,array<string,mixed>> */
    private function topItems(): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                "SELECT oi.product_code, COALESCE(oi.product_name, '') AS name, SUM(oi.qty) AS qty"
                . ' FROM order_items oi JOIN orders o ON o.id = oi.order_id'
                . ' WHERE o.ordered_datetime >= ?'
                . ' GROUP BY oi.product_code, oi.product_name ORDER BY qty DESC LIMIT 5',
                [date('Y-m-d', strtotime('-30 days')) . ' 00:00:00']
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> */
    private function loggedInToday(): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT user_id, fullname, MIN(login_datetime) AS first_login, MAX(login_datetime) AS last_login'
                . ' FROM login_logs WHERE DATE(login_datetime) = CURDATE()'
                . ' GROUP BY user_id, fullname ORDER BY first_login ASC'
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> customers who still owe money, biggest first */
    private function outstanding(): array
    {
        $names = [];

        try {
            foreach ($this->db()->fetchAllAssociative('SELECT id, fullname FROM customers') as $row) {
                $names[(int) $row['id']] = (string) $row['fullname'];
            }
        } catch (\Throwable) {
            return [];
        }

        $out = [];
        foreach ($this->customers->totals() as $id => $parts) {
            if ($parts['balance'] <= 0) {
                continue;
            }

            $out[] = [
                'customer_id' => $id,
                'customer_name' => $names[$id] ?? '',
                'balance' => $parts['balance'],
            ];
        }

        usort($out, static fn (array $a, array $b): int => $b['balance'] <=> $a['balance']);

        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function lowStockProducts(int $limit): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT p.id, p.name, p.code, COALESCE(SUM(i.qty), 0) AS item_qty'
                . ' FROM products p LEFT JOIN inventory i ON i.product_code = p.code'
                . ' GROUP BY p.id, p.name, p.code'
                . ' HAVING item_qty <= ? ORDER BY item_qty ASC LIMIT ' . max(1, $limit),
                [$this->setting->lowStockThreshold()]
            );
        } catch (\Throwable) {
            return [];
        }

        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    private function pendingPurchaseOrders(): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                "SELECT id, po_number, supplier_name, grandTotal FROM purchase_order"
                . " WHERE status IN ('1', '2') ORDER BY id DESC LIMIT 10"
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<int,array<string,mixed>> */
    private function recentSales(): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT id, customer_name, grandtotal, ordered_datetime FROM orders ORDER BY id DESC LIMIT 10'
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * What the shop still owes its suppliers. Absent on installs that have not run
     * db_upgrade_035 — then there is nothing to report, which is the truth.
     *
     * @return array<string,mixed>
     */
    private function supplierPayable(): array
    {
        $blank = ['visible' => false, 'total' => 0.0, 'count' => 0, 'advances' => 0.0, 'advanced_count' => 0];

        try {
            $row = $this->db()->fetchAssociative(
                "SELECT COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE 0 END), 0)"
                . "      - COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END), 0) AS total,"
                . ' COUNT(DISTINCT supplier_id) AS suppliers FROM supplier_ledger'
            );
        } catch (\Throwable) {
            return $blank;
        }

        if ($row === false) {
            return $blank;
        }

        $total = round((float) $row['total'], 2);

        return [
            'visible' => true,
            'total' => $total,
            'count' => (int) $row['suppliers'],
            'advances' => 0.0,
            'advanced_count' => 0,
        ];
    }
}
