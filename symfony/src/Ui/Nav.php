<?php

namespace App\Ui;

/**
 * The rail. One definition, used by every screen.
 *
 * Structure and URLs are copied from `views/includes/tailwind_header.php` — the
 * same links in the same groups, because the routes are the same (D5). What is
 * new is that a group is only built when the operator may see it, and every
 * item carries `data-label` for the rail's filter field (AGENTS.md §3.1).
 */
final class Nav
{
    /**
     * @param array<string,bool> $perms flags from Permissions::flags()
     * @return array<int,array<string,mixed>>
     */
    public function build(array $perms): array
    {
        $can = static fn (string $key): bool => (bool) ($perms[$key] ?? false);

        $rail = [];

        $rail[] = $this->link('dashboard', '/dashboard', 'dashboard', $can('dashboard.view') || $can('dashboard'));

        // Online Store admin — the whole back office of the storefront lives in
        // the rail, directly under Dashboard: an order that arrives is the first
        // thing the shop looks at. The gate is the « shop_orders » permission
        // alone: the screens are opened by role (1/2/3, the legacy `guard()`),
        // not by the storefront switch, so a shop with the switch off still
        // needs its store nav instead of an empty rail.
        if ($can('shop_orders')) {
            $rail[] = $this->group('online_store', [
                $this->link('shopadmin', '/shopadmin', 'online_orders', true),
                $this->link('shopadmin_payments', '/shopadmin/payments', 'online_payments', true),
                $this->link('shopadmin_access', '/shopadmin/access_requests', 'online_access_requests', true),
                $this->link('shopadmin_customers', '/shopadmin/customers', 'shopadmin_store_customers', true),
                $this->link('shopadmin_deposits', '/shopadmin/deposits', 'shopadmin_deposits', true),
                $this->link('shopadmin_shipping', '/shopadmin/shipping', 'online_shipping', true),
                $this->link('shopadmin_agencies', '/shopadmin/agencies', 'shopadmin_agencies', true),
            ], true);
        }

        if ($can('customers.view') || $can('customers')) {
            $rail[] = $this->link('customers', '/customers/view', 'customers', true);
        }
        if ($can('debit.receive_payment') || $can('receive_payment')) {
            $rail[] = $this->link('receive_payment', '/debit/receive_payment', 'receive_payment', true);
        }
        if ($can('debit.deposit_list') || $can('repayment_list')) {
            $rail[] = $this->link('deposit_list', '/debit/deposit_today', 'deposit_list', true);
        }

        if ($can('gift_card.view') || $can('gift_card.add')) {
            $rail[] = $this->link('gift_card', '/gift_card/list_gift_card', 'gift_card', true);
        }

        if ($can('sales.view') || $can('sales')) {
            $rail[] = $this->group('sales', [
                $this->link('today_sales', '/sales/list_sales', 'today_sales', true),
                $this->link('sold_products', '/reports/sold_by_products', 'sold_products', $can('reports.view') || $can('reports')),
                $this->link('opened_bill', '/sales/opened_bill', 'opened_bill', true),
                $this->link('sale_edit_audit', '/pos/sale_edits', 'sale_edit_audit', true),
            ], $can('sales.view') || $can('sales'));
        }

        if ($can('reports.view') || $can('reports')) {
            $rail[] = $this->group('reports', [
                $this->link('daily_report', '/dailyreport', 'daily_report', true),
                $this->link('daily_stock', '/reports/daily_stock', 'daily_stock', true),
                $this->link('product_movement', '/reports/product_movement', 'product_movement', true),
                $this->link('multi_branch_sales', '/reports/multi_branch_sales', 'multi_branch_sales', true),
                $this->link('sales_report', '/reports/sales_report', 'sales_report', true),
                $this->link('customer_report', '/customers/report', 'customer_report', true),
            ], true);
        }

        if ($can('pnl.view') || $can('pnl')) {
            $rail[] = $this->group('pnl', [
                $this->link('pnl', '/pnl/pnl_graph_view', 'pnl', true),
                $this->link('pnl_report', '/pnl/pnl_report', 'pnl_report', true),
            ], true);
        }

        if ($can('pos.use') || $can('pos')) {
            $rail[] = $this->link('pos', '/pos', 'pos', true);
        }

        if ($can('return_order.view') || $can('return_order')) {
            $rail[] = $this->group('return_order', [
                $this->link('create_return_order', '/returnorder/create_return', 'create_return_order', true),
                $this->link('return_order_report', '/returnorder/return_report', 'return_order_report', true),
            ], true);
        }

        if ($can('expenses.view') || $can('expenses')) {
            $items = [
                $this->link('expenses', '/expenses/view', 'expenses', true),
                $this->link('expenses_category', '/expenses/expense_category', 'expenses_category', true),
            ];
            if ($can('expense_order.view') || $can('expense_order.add') || $can('expense_order')) {
                $items[] = $this->link('expense_order', '/expenseorder', 'expense_order', true);
            }
            $rail[] = $this->group('expenses', $items, true);
        }

        if ($can('restaurant.view') || $can('running_cost')) {
            $rail[] = $this->link('running_cost', '/restaurant/running_cost', 'running_cost', true);
        }

        if ($can('inventory.view') || $can('inventory')) {
            $rail[] = $this->group('stock', [
                $this->link('inventory', '/inventory/view', 'inventory', true),
                $this->link('search_product', '/inventory/searchInventory', 'search_product', true),
            ], true);
        }


        if ($can('inventory.stock_take') || $can('stock_take')) {
            $rail[] = $this->link('stock_take', '/stock_take', 'stock_take', true);
        }

        if ($can('stock.transfer.view') || $can('stock.transfer.send') || $can('stock.transfer.receive')) {
            $rail[] = $this->link('stock_transfers', '/stock_transfers', 'stock_transfers', true);
        }

        $rail[] = $this->link('subscription', '/subscription', 'subscription', true);

        if ($can('products.view') || $can('products')) {
            $rail[] = $this->group('products', [
                $this->link('list_products', '/products/list_products', 'list_products', true),
                $this->link('product_category', '/products/product_category', 'product_category', true),
                $this->link('collection_sets', '/products/sets', 'collection_sets', true),
            ], true);
        }

        if ($can('settings.suppliers') || $can('suppliers')) {
            $rail[] = $this->link('suppliers', '/setting/suppliers', 'suppliers', true);
        }

        if ($can('purchase_order.view') || $can('purchase_order')) {
            $rail[] = $this->group('purchase_order', [
                $this->link('purchase_order', '/purchase_order/po_view', 'purchase_order', true),
                $this->link('return_purchase_order', '/purchase_order/return_po_view', 'return_purchase_order', true),
                $this->link('purchase_order_report', '/purchase_order/report', 'purchase_order_report', true),
                $this->link('purchase_product_report', '/purchase_order/product_report', 'purchase_product_report', true),
            ], true);
        }

        $settings = [];
        if ($can('settings.outlets') || $can('outlets')) {
            $settings[] = $this->link('outlets', '/setting/outlets', 'outlets', true);
        }
        if ($can('settings.users') || $can('users')) {
            $settings[] = $this->link('users', '/setting/users', 'users', true);
        }
        if ($can('settings.business_profile') || $can('business_profile')) {
            $settings[] = $this->link('business_profile', '/setting/business_profile', 'business_profile', true);
        }
        if ($can('settings.business_profile') || $can('domains')) {
            // 08 — the business's own hostnames (Settings → Domains).
            $settings[] = $this->link('domains', '/setting/domains', 'domains', true);
        }
        if ($can('settings.payment_methods') || $can('payment_methods')) {
            $settings[] = $this->link('payment_methods', '/setting/payment_methods', 'payment_methods', true);
        }
        if ($can('settings.roles') || $can('roles')) {
            $settings[] = $this->link('roles', '/setting/roles', 'roles', true);
        }
        if ($can('settings.branches') || $can('branches')) {
            $settings[] = $this->link('branches', '/setting/branches', 'branches', true);
        }
        if ($settings !== []) {
            $rail[] = $this->group('setting', $settings, true);
        }

        return $rail;
    }

    /** @return array<string,mixed> */
    private function link(string $key, string $href, string $labelKey, bool $visible): array
    {
        return [
            'type' => 'link',
            'key' => $key,
            'href' => $href,
            'labelKey' => $labelKey,
            'visible' => $visible,
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $items
     *
     * @return array<string,mixed>
     */
    private function group(string $key, array $items, bool $visible): array
    {
        $items = array_values(array_filter($items, static fn (array $i): bool => (bool) $i['visible']));

        return [
            'type' => 'group',
            'key' => $key,
            'labelKey' => $key,
            'items' => $items,
            'visible' => $visible && $items !== [],
        ];
    }
}
