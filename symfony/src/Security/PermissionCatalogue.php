<?php

declare(strict_types=1);

namespace App\Security;

/**
 * F1.3 — the permission catalogue.
 *
 * Port of `Constant_model::permission_catalogue()` / `permission_list()` /
 * `permission_aliases()`. The KEYS are unchanged (`customers.edit`,
 * `debit.receive_payment`, …) because a shop's roles are already stored with
 * them in `role_permissions`; only the human labels moved into the translation
 * packs so the matrix reads in French and Arabic too.
 *
 * The catalogue is the single source of truth for three things:
 *   1. the matrix the Roles screen draws (one row per module, one column per
 *      action kind);
 *   2. the set of keys a save is allowed to keep — anything else the browser
 *      posts is dropped, and anything already stored that the catalogue does
 *      not know is preserved untouched (see RoleRepository::savePermissions);
 *   3. the alias table, so a row written before the upgrade ('sales') and a row
 *      written now ('sales.view') mean the same thing.
 */
final class PermissionCatalogue
{
    /**
     * module key => [
     *   'label'   => translation key for the module name,
     *   'actions' => permission key => ['label' => translation key,
     *                                   'action' => view|add|edit|delete|special],
     * ]
     */
    private const MODULES = [
        'dashboard' => [
            'label' => 'dashboard',
            'actions' => [
                'dashboard.view' => ['label' => 'dashboard', 'action' => 'view'],
                'dashboard.gross_margin' => ['label' => 'gross_margin', 'action' => 'special'],
            ],
        ],
        'customers' => [
            'label' => 'customers',
            'actions' => [
                'customers.view' => ['label' => 'perm_view', 'action' => 'view'],
                'customers.add' => ['label' => 'perm_add', 'action' => 'add'],
                'customers.edit' => ['label' => 'perm_edit', 'action' => 'edit'],
                'customers.delete' => ['label' => 'perm_delete', 'action' => 'delete'],
                'customers.history' => ['label' => 'customer_history', 'action' => 'special'],
                'customers.statement' => ['label' => 'account_statement', 'action' => 'special'],
            ],
        ],
        'debit' => [
            'label' => 'debit',
            'actions' => [
                'debit.view' => ['label' => 'perm_view', 'action' => 'view'],
                'debit.receive_payment' => ['label' => 'receive_payment', 'action' => 'special'],
                'debit.deposit_list' => ['label' => 'deposit_list', 'action' => 'special'],
            ],
        ],
        'sales' => [
            'label' => 'sales',
            'actions' => [
                'sales.view' => ['label' => 'perm_view', 'action' => 'view'],
                'sales.opened_bill' => ['label' => 'opened_bill', 'action' => 'special'],
                'sales.edit' => ['label' => 'edit_sale', 'action' => 'special'],
                'sales.gross_margin' => ['label' => 'gross_margin', 'action' => 'special'],
            ],
        ],
        'pos' => [
            'label' => 'pos',
            'actions' => [
                'pos.use' => ['label' => 'perm_view', 'action' => 'view'],
                'pos.discount' => ['label' => 'apply_discount', 'action' => 'special'],
                'pos.price_adjust' => ['label' => 'adjust_price', 'action' => 'special'],
                'pos.hold' => ['label' => 'hold_bill', 'action' => 'special'],
            ],
        ],
        'products' => [
            'label' => 'products',
            'actions' => [
                'products.view' => ['label' => 'perm_view', 'action' => 'view'],
                'products.add' => ['label' => 'perm_add', 'action' => 'add'],
                'products.edit' => ['label' => 'perm_edit', 'action' => 'edit'],
                'products.delete' => ['label' => 'perm_delete', 'action' => 'delete'],
                'products.category' => ['label' => 'product_category', 'action' => 'special'],
            ],
        ],
        'inventory' => [
            'label' => 'inventory',
            'actions' => [
                'inventory.view' => ['label' => 'perm_view', 'action' => 'view'],
                'inventory.adjust' => ['label' => 'adjust_stock', 'action' => 'special'],
                'inventory.stock_take' => ['label' => 'stock_take', 'action' => 'special'],
            ],
        ],
        'stock_transfer' => [
            'label' => 'stock_transfers',
            'actions' => [
                'stock.transfer.view' => ['label' => 'stock_transfers', 'action' => 'view'],
                'stock.transfer.send' => ['label' => 'stock_transfer_dispatch', 'action' => 'special'],
                'stock.transfer.receive' => ['label' => 'stock_transfer_confirm_receive', 'action' => 'special'],
            ],
        ],
        'purchase_order' => [
            'label' => 'purchase_order',
            'actions' => [
                'purchase_order.view' => ['label' => 'perm_view', 'action' => 'view'],
                'purchase_order.add' => ['label' => 'perm_add', 'action' => 'add'],
                'purchase_order.edit' => ['label' => 'perm_edit', 'action' => 'edit'],
                'purchase_order.receive' => ['label' => 'receive', 'action' => 'special'],
                'purchase_order.return' => ['label' => 'return_purchase_order', 'action' => 'special'],
            ],
        ],
        'return_order' => [
            'label' => 'return_order',
            'actions' => [
                'return_order.view' => ['label' => 'perm_view', 'action' => 'view'],
                'return_order.create' => ['label' => 'create_return_order', 'action' => 'add'],
            ],
        ],
        'expenses' => [
            'label' => 'expenses',
            'actions' => [
                'expenses.view' => ['label' => 'perm_view', 'action' => 'view'],
                'expenses.add' => ['label' => 'perm_add', 'action' => 'add'],
                'expenses.edit' => ['label' => 'perm_edit', 'action' => 'edit'],
                'expenses.delete' => ['label' => 'perm_delete', 'action' => 'delete'],
            ],
        ],
        'expense_order' => [
            'label' => 'expense_order',
            'actions' => [
                'expense_order.view' => ['label' => 'perm_view', 'action' => 'view'],
                'expense_order.add' => ['label' => 'perm_add', 'action' => 'add'],
            ],
        ],
        'gift_card' => [
            'label' => 'gift_card',
            'actions' => [
                'gift_card.view' => ['label' => 'perm_view', 'action' => 'view'],
                'gift_card.add' => ['label' => 'perm_add', 'action' => 'add'],
            ],
        ],
        'reports' => [
            'label' => 'reports',
            'actions' => [
                'reports.view' => ['label' => 'reports', 'action' => 'view'],
            ],
        ],
        'pnl' => [
            'label' => 'pnl',
            'actions' => [
                'pnl.view' => ['label' => 'pnl', 'action' => 'view'],
            ],
        ],
        'collection_sale' => [
            'label' => 'collection_sale',
            'actions' => [
                'collection_sale.use' => ['label' => 'collection_sale', 'action' => 'view'],
                'collection_sale.manage' => ['label' => 'collection_sets', 'action' => 'special'],
            ],
        ],
        'restaurant' => [
            'label' => 'restaurant',
            'actions' => [
                'restaurant.view' => ['label' => 'restaurant', 'action' => 'view'],
                'restaurant.manage' => ['label' => 'manage_categories', 'action' => 'special'],
            ],
        ],
        'online_store' => [
            'label' => 'online_store',
            'actions' => [
                'shop_orders' => ['label' => 'shop_orders', 'action' => 'view'],
            ],
        ],
        'settings' => [
            'label' => 'setting',
            'actions' => [
                'settings.view' => ['label' => 'perm_view', 'action' => 'view'],
                'settings.users' => ['label' => 'users', 'action' => 'special'],
                'settings.outlets' => ['label' => 'outlets', 'action' => 'special'],
                'settings.suppliers' => ['label' => 'suppliers', 'action' => 'special'],
                'settings.payment_methods' => ['label' => 'payment_methods', 'action' => 'special'],
                'settings.business_profile' => ['label' => 'business_profile', 'action' => 'special'],
                'settings.branches' => ['label' => 'branches', 'action' => 'special'],
                'settings.system' => ['label' => 'system_setting', 'action' => 'special'],
                'settings.roles' => ['label' => 'roles', 'action' => 'special'],
            ],
        ],
    ];

    /**
     * Legacy flat key => canonical `module.action` key.
     *
     * Kept because rows written before the upgrade hold the flat spelling and
     * the CI3 screens still ask for it. A save normalises to the canonical key;
     * Permissions::variants() accepts either side.
     */
    private const ALIASES = [
        'dashboard' => 'dashboard.view',
        'customers' => 'customers.view',
        'add_customer' => 'customers.add',
        'edit_customer' => 'customers.edit',
        'delete_customer' => 'customers.delete',
        'customer_history' => 'customers.history',
        'receive_payment' => 'debit.receive_payment',
        'repayment_list' => 'debit.deposit_list',
        'debit_transaction' => 'debit.view',
        'sales' => 'sales.view',
        'opened_bill' => 'sales.opened_bill',
        'pos' => 'pos.use',
        'products' => 'products.view',
        'product_category' => 'products.category',
        'inventory' => 'inventory.view',
        'stock_take' => 'inventory.stock_take',
        'purchase_order' => 'purchase_order.view',
        'return_purchase_order' => 'purchase_order.return',
        'expenses' => 'expenses.view',
        'expense_order' => 'expense_order.view',
        'gift_card' => 'gift_card.view',
        'return_order' => 'return_order.view',
        'reports' => 'reports.view',
        'pnl' => 'pnl.view',
        'collection_sale' => 'collection_sale.use',
        'collection_sale_manage' => 'collection_sale.manage',
        'running_cost' => 'restaurant.view',
        'running_cost_manage' => 'restaurant.manage',
        'setting' => 'settings.view',
        'users' => 'settings.users',
        'outlets' => 'settings.outlets',
        'suppliers' => 'settings.suppliers',
        'payment_methods' => 'settings.payment_methods',
        'business_profile' => 'settings.business_profile',
        'branches' => 'settings.branches',
        'system_setting' => 'settings.system',
        'roles' => 'settings.roles',
    ];

    /** @return array<string,array{label:string,actions:array<string,array{label:string,action:string}>}> */
    public static function modules(): array
    {
        return self::MODULES;
    }

    /** @return array<string,string> legacy flat key => canonical key */
    public static function aliases(): array
    {
        return self::ALIASES;
    }

    /** The canonical spelling of any accepted key (aliases are folded). */
    public static function canonical(string $permission): string
    {
        return self::ALIASES[$permission] ?? $permission;
    }

    /** True when the key — canonical or legacy — exists in the catalogue. */
    public static function knows(string $permission): bool
    {
        return \in_array(self::canonical($permission), self::keys(), true);
    }

    /** @return array<int,string> every permission key, canonical only */
    public static function keys(): array
    {
        $keys = [];

        foreach (self::MODULES as $module) {
            foreach (array_keys($module['actions']) as $key) {
                $keys[] = (string) $key;
            }
        }

        return $keys;
    }

    /**
     * The matrix the Roles screen draws: one row per module, its actions split
     * into the four generic columns plus the "special" ones. Labels are
     * translation KEYS; the caller resolves them for the active locale.
     *
     * @return array<int,array{key:string,label:string,view:array<int,array{key:string,label:string}>,add:array<int,array{key:string,label:string}>,edit:array<int,array{key:string,label:string}>,delete:array<int,array{key:string,label:string}>,special:array<int,array{key:string,label:string}>}>
     */
    public static function matrix(): array
    {
        $rows = [];

        foreach (self::MODULES as $moduleKey => $module) {
            $row = [
                'key' => (string) $moduleKey,
                'label' => $module['label'],
                'view' => [],
                'add' => [],
                'edit' => [],
                'delete' => [],
                'special' => [],
            ];

            foreach ($module['actions'] as $key => $meta) {
                $column = \in_array($meta['action'], ['view', 'add', 'edit', 'delete'], true)
                    ? $meta['action']
                    : 'special';

                $row[$column][] = ['key' => (string) $key, 'label' => $meta['label']];
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * A stored permission list as the matrix knows it: aliases folded to their
     * canonical key, duplicates dropped, order preserved.
     *
     * Unknown keys (a module this build has not ported yet, a typo written by
     * hand) are returned separately so a save can put them back untouched.
     *
     * @param  array<int,string> $stored
     * @return array{known:array<int,string>,unknown:array<int,string>}
     */
    public static function split(array $stored): array
    {
        $known = [];
        $unknown = [];

        foreach ($stored as $raw) {
            $permission = trim((string) $raw);

            if ($permission === '') {
                continue;
            }

            if (self::knows($permission)) {
                $canonical = self::canonical($permission);

                if (!\in_array($canonical, $known, true)) {
                    $known[] = $canonical;
                }

                continue;
            }

            if (!\in_array($permission, $unknown, true)) {
                $unknown[] = $permission;
            }
        }

        return ['known' => $known, 'unknown' => $unknown];
    }
}
