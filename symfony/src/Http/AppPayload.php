<?php

namespace App\Http;

use App\Security\Permissions;
use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use App\Ui\Nav;
use App\Ui\Theme;
use App\Ui\Translator;

/**
 * The one object every shell is handed.
 *
 * Twig draws the boxes; this decides what goes in them. The template therefore
 * contains no queries, no permission calls and no language lookups — it only
 * renders what is already translated and already filtered for this operator
 * (D3, docs/symfony/01-CONVENTIONS.md §2).
 */
final class AppPayload
{
    /**
     * Chrome strings for the shell itself. Screen-specific strings are added by
     * the screen, not here, so this list stays the size of the rail.
     */
    private const CHROME_KEYS = [
        'search', 'no_match_found', 'no_records', 'view_all',
        // The subscription gate (shell/_subscription_gate.html.twig) is on every
        // shell page, so its words travel with the chrome, not with one screen.
        'subscription_expired_title', 'subscription_expired_body', 'subscription_expired_cta',
        'notifications', 'mark_all_read', 'logout', 'help_for_this_page', 'support',
        'change_password', 'point_of_sales', 'read_only_reason',
        'account_read_only', 'loading', 'save', 'cancel', 'close',
        'dashboard', 'customers', 'receive_payment', 'deposit_list', 'sales',
        'today_sales', 'sold_products', 'opened_bill', 'sale_edit_audit',
        'reports', 'daily_report', 'daily_stock', 'product_movement',
        'multi_branch_sales',
        'sales_report', 'customer_report', 'pnl', 'pnl_report', 'pos',
        'return_order', 'create_return_order', 'return_order_report',
        'expenses', 'expenses_category', 'stock', 'inventory', 'search_product',
        'stock_take', 'subscription', 'products', 'list_products',
        'product_category', 'collection_sets', 'suppliers', 'purchase_order',
        'return_purchase_order', 'purchase_order_report',
        'purchase_product_report', 'setting', 'outlets', 'users',
        'business_profile', 'payment_methods', 'roles', 'branches',
        'stock_transfers', 'gift_card', 'add_gift_card',
        'expense_order', 'add_expense_order', 'restaurant', 'running_cost',
        'online_store', 'online_orders', 'online_access_requests',
        'online_payments', 'online_shipping',
    ];

    /** Permission keys the rail and the top bar ask about. */
    private const PERMISSION_KEYS = [
        'dashboard.view', 'customers.view', 'debit.receive_payment',
        'debit.deposit_list', 'sales.view', 'reports.view', 'pnl.view',
        'pos.use', 'return_order.view', 'expenses.view', 'inventory.view',
        'inventory.stock_take', 'products.view', 'settings.suppliers',
        'purchase_order.view', 'settings.outlets', 'settings.users',
        'settings.business_profile', 'settings.payment_methods', 'settings.roles',
        'settings.branches', 'stock.transfer.view', 'stock.transfer.send',
        'stock.transfer.receive', 'gift_card.view', 'gift_card.add',
        'expense_order.view', 'expense_order.add',
        'restaurant.view', 'restaurant.manage', 'shop_orders',
    ];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly Translator $translator,
        private readonly Nav $nav,
        private readonly Theme $theme,
        private readonly Permissions $permissions,
        private readonly string $brand,
        private readonly string $assetDir,
    ) {
    }

    /**
     * @param array<int,string> $extraKeys screen strings, already used by the template
     *
     * @return array<string,mixed>
     */
    public function shell(SessionUser $user, string $title, string $activeRoute, array $extraKeys = []): array
    {
        $setting = $this->setting();
        $locale = Translator::normalise($user->locale);
        $perms = $this->permissions->flags($user, self::PERMISSION_KEYS);
        $siteName = (string) ($setting['site_name'] ?? $this->tenant->tenant()->name);

        return [
            'brand' => $this->brand,
            'title' => $title,
            'route' => $activeRoute,
            'locale' => $locale,
            'dir' => $locale === 'arabic' ? 'rtl' : 'ltr',
            'tenant' => [
                'key' => $this->tenant->key(),
                'name' => $siteName,
                'initial' => mb_strtoupper(mb_substr($siteName, 0, 1)),
                'logo' => (string) ($setting['site_logo'] ?? ''),
                'readOnly' => $this->tenant->isReadOnly(),
            ],
            'user' => $user->toArray(),
            'theme' => $this->theme->tokens((string) ($setting['primary_color'] ?? Theme::FALLBACK)),
            // The same accent as CSS variables on <html>: the compiled stylesheet
            // reads them, so a per-business colour needs no rebuild.
            'themeVars' => $this->theme->cssVars((string) ($setting['primary_color'] ?? Theme::FALLBACK)),
            'css_ver' => $this->version('css/app.css'),
            'js_ver' => $this->version('js/shell.js'),
            'alpine_ver' => $this->version('js/alpine.min.js'),
            'nav' => $this->nav->build($perms, $this->shopEnabled()),
            'perms' => $perms,
            'strings' => $this->translator->slice(
                array_values(array_unique(array_merge(self::CHROME_KEYS, $extraKeys))),
                $locale
            ),
        ];
    }

    /**
     * Cache key for one file under public/assets. The mtime changes when the file
     * does, so a rebuilt stylesheet is picked up immediately and an unchanged one
     * stays cached — the same trick the legacy app uses for kyahi.js.
     */
    private function version(string $relative): string
    {
        $path = $this->assetDir . '/' . ltrim($relative, '/');
        $mtime = @filemtime($path);

        return $mtime === false ? '0' : (string) $mtime;
    }

    /** @return array<string,mixed> */
    private function setting(): array
    {
        try {
            $row = $this->tenant->db()->fetchAssociative(
                'SELECT site_name, site_logo, primary_color, currency, timezone FROM site_setting LIMIT 1'
            );
        } catch (\Throwable) {
            return [];
        }

        return $row === false ? [] : $row;
    }

    /**
     * Is the Online Store switched on? Asked separately from `setting()` so an
     * install that never ran the ecommerce migration keeps its whole shell
     * instead of losing it to one missing column.
     */
    private function shopEnabled(): bool
    {
        try {
            return (int) $this->tenant->db()->fetchOne('SELECT ecommerce_enabled FROM site_setting LIMIT 1') === 1;
        } catch (\Throwable) {
            return false;
        }
    }
}
