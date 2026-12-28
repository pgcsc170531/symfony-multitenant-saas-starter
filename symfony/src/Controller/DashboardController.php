<?php

namespace App\Controller;

use App\Billing\BillingSettings;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\DashboardRepository;
use App\Repository\LandlordInvoiceRepository;
use App\Repository\LandlordSubscriptionRepository;
use App\Repository\LandlordTenantRepository;
use App\Repository\SettingRepository;
use App\Repository\TenantGroupRepository;
use App\Tenancy\TenantContext;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The dashboard — P2.
 *
 * One request paints the whole screen from the database (D10): a phone at the
 * counter must not wait for a second round trip to learn today's takings.
 * `/api/dashboard` exists for the "refresh" button and for anything that wants the
 * same numbers as JSON.
 */
final class DashboardController extends AbstractController
{
    /** Strings this screen adds to the shell's dictionary. */
    private const STRINGS = [
        'dashboard', 'today_sales', 'today_purchases', 'expenses', 'receive_payment',
        'cash_flow', 'returns', 'return_order_report', 'supplier_payable',
        'all_suppliers_settled', 'logged_in_today', 'out_of_stock', 'low_stock_warning',
        'expiring_soon', 'top_performing_items', 'product_name', 'qty', 'view_all',
        'no_records', 'gross_margin', 'net_sales', 'returns_today', 'settle_suppliers',
        'show_value', 'hide_value', 'refresh', 'customers', 'outstanding_balances',
        'pending_purchase_orders', 'recent_activity', 'notifications', 'close',
        'your_sales_only', 'expiring', 'last_payment', 'customer_name', 'amount',
        'search_product', 'supply_incoming', 'supply_request_alert_hint',
        'supply_request_open', 'supply_request_alert', 'supply_request_wants',
        'supply_request_review', 'supply_delivery_alert', 'supply_delivery_hint',
        'supply_delivery_receive',
        // Short labels for the phone tab strip (the same keys the legacy
        // dashboard uses, so the two can never say different things).
        'pulse_sales', 'pulse_stock_in', 'pulse_cash',
        // Link to the customer storefront (shown when the shop is on).
        'shop_online_view',
        // The subscription notice (F7.5): an issued invoice, or a term ending.
        'billing_notice_title', 'billing_notice_body', 'billing_notice_due',
        'billing_notice_overdue', 'billing_notice_cta', 'billing_notice_ending',
        'billing_notice_ending_body', 'billing_notice_alerts',
        'billing_notice_alerts_on',
        // 07 (G3) — the head-office band: the branches, the next group invoice
        // and whether this period is paid.
        'group_band_title', 'group_band_hint', 'group_band_branch_one',
        'group_band_branch_many', 'group_band_next_invoice', 'group_band_paid',
        'group_band_unpaid', 'group_band_due', 'group_band_overdue',
        'group_band_nothing_invoiced', 'group_band_period_ends', 'group_band_cta',
        'group_band_next_invoice_solo',
    ];

    /**
     * Strings the four "view all" list pages print: their titles, the two
     * column headers, the search row and the shared product edit modal
     * (`products/_edit_modal.html.twig`) a row click opens.
     */
    private const LIST_STRINGS = [
        'out_of_stock', 'low_stock_warning', 'expiring_soon', 'top_performing_items',
        'product_name', 'qty', 'exp_date', 'reset', 'back', 'click_row_to_edit',
        // the shared edit modal
        'edit_product', 'product_code', 'category', 'select_product_category',
        'purchase_price', 'percentage', 'retail_price', 'wholesale_price',
        'status', 'active', 'inactive', 'loading', 'update', 'cancel',
        'adjust_qty', 'current', 'please_wait',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly DashboardRepository $dashboard,
        private readonly SettingRepository $setting,
        private readonly Csrf $csrf,
        private readonly \App\Ui\LocaleOverride $locale,
        private readonly TenantContext $tenant,
        private readonly LandlordTenantRepository $tenants,
        private readonly LandlordInvoiceRepository $invoices,
        private readonly LandlordSubscriptionRepository $subscriptions,
        private readonly BillingSettings $billingSettings,
        private readonly TenantGroupRepository $groups,
        private readonly Permissions $permissions,
        private readonly Translator $translator,
    ) {
    }

    #[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        // F1.5 — first run. Until the business profile has been saved once, the
        // figures below describe a shop that has not told us what it sells, so a
        // role 1/2 operator is sent to finish the profile first (AGENTS.md §7.4).
        // Only this screen redirects: a global guard would trap every URL,
        // including the profile itself.
        if ($user->role <= 2
            && $this->setting->has('setup_completed')
            && (string) $this->setting->get('setup_completed', '1') !== '1') {
            return $this->redirect('/setting/business_profile');
        }

        $token = $this->csrf->token($request);
        $supplyRequests = $this->dashboard->supplyRequestsFor($user);
        $supplyDeliveries = $this->dashboard->supplyDeliveriesFor($user);
        $data = $this->payload->shell($user, 'dashboard', 'dashboard', self::STRINGS);

        // What the Alpine layer needs, and nothing else. The figures stay out of it:
        // they are already in the markup, and shipping them twice would double the
        // page for no gain.
        $app = $data + [
            'csrf' => $token,
            'currency' => $this->setting->currencySymbol(),
            'valuesHidden' => (string) $this->setting->get('dashboard_values_hidden', '1') === '1',
            'showNotifications' => \in_array($user->role, [1, 2], true),
            'pageJs' => '/assets/js/pages/dashboard.js',
        ];

        $response = $this->render('dashboard.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'metrics' => $this->dashboard->overview($user),
            'supply_requests' => $supplyRequests,
            'supply_deliveries' => $supplyDeliveries,
            'values_hidden' => $app['valuesHidden'],
            'currency' => $app['currency'],
            // The online store is switched on AND this operator is allowed to
            // see online orders (the same two tests the rail's group uses).
            'show_shop_link' => (string) $this->setting->get('ecommerce_enabled', '0') === '1'
                && !empty($data['perms']['shop_orders']),
            'billing_notice' => $this->billingNotice(),
            'group_band' => $this->groupBand(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * The subscription notice for the top of the dashboard.
     *
     * WHY HERE AND NOT ONLY ON `/subscription`: when the console issues an
     * invoice, the shop's owner is working in the shop — they are not going to
     * remember a billing screen exists. So the one screen they open every day
     * says what is owed, how long is left, and offers the single button that
     * answers it.
     *
     * Two shapes, one card:
     *   • an ISSUED invoice — amount, invoice number, due date (or how many days
     *     it is overdue) and a link to the desk;
     *   • no invoice but a term that ends soon — a quieter line saying when,
     *     with a link to see the plan.
     *
     * Everything is read from the registry: this is the platform's money, never
     * a shop's own books, so nothing here touches the tenant database.
     *
     * @return array<string,mixed>|null
     */
    private function billingNotice(): ?array
    {
        try {
            $tenant = $this->tenants->byKey($this->tenant->key());

            if ($tenant === null) {
                return null;
            }

            $tenantId = (int) $tenant['id'];
            $open = $this->invoices->search('', 'issued', $tenantId);
            $currency = $this->billingSettings->get('currency', 'NGN');
            $today = strtotime(date('Y-m-d')) ?: time();

            if ($open !== []) {
                $invoice = $open[0];
                $outstanding = max(0.0, (float) $invoice['total'] - (float) $invoice['amount_paid']);
                $due = strtotime((string) $invoice['due_date']) ?: $today;
                $days = (int) round(($due - $today) / 86400);

                return [
                    'kind' => 'invoice',
                    'invoice_no' => (string) $invoice['invoice_no'],
                    'amount' => number_format($outstanding, 2),
                    'currency' => $currency,
                    'due_date' => (string) $invoice['due_date'],
                    'days' => $days,
                    'overdue' => $days < 0,
                    'count' => \count($open),
                ];
            }

            $current = $this->subscriptions->current($tenantId);

            if ($current !== null && !empty($current['period_end'])) {
                $end = strtotime((string) $current['period_end']) ?: $today;
                $days = (int) round(($end - $today) / 86400);

                if ($days <= 14) {
                    return [
                        'kind' => 'ending',
                        'period_end' => (string) $current['period_end'],
                        'days' => $days,
                        'currency' => $currency,
                    ];
                }
            }
        } catch (\Throwable) {
            // A registry blip must never cost a shop its dashboard.
            return null;
        }

        return null;
    }

    /**
     * 07 (G3) — the head-office band: how many branches this business carries,
     * what the next group invoice is, and whether the period is paid.
     *
     * A branch is a tenant, not an outlet, so this is read from the registry and
     * never from the shop's own books. It returns **null** for a business that
     * has no branches: a shop that is not an HQ must not be told about a group
     * it does not have.
     *
     * @return array<string,mixed>|null
     */
    private function groupBand(): ?array
    {
        try {
            $tenant = $this->tenants->byKey($this->tenant->key());

            if ($tenant === null) {
                return null;
            }

            $hqId = (int) $tenant['id'];
            $children = $this->groups->children($hqId);

            if ($children === []) {
                return null;
            }

            $currency = $this->billingSettings->get('currency', 'NGN');
            $today = strtotime(date('Y-m-d')) ?: time();

            // ISSUED invoices only: a draft is the console's own proposal and is
            // invisible to the business until an operator presses Issue (05 §4).
            // Before that the band simply says nothing is invoiced yet.
            $issued = $this->invoices->search('', 'issued', $hqId);
            $invoice = $issued !== [] ? $issued[0] : null;
            $current = $this->subscriptions->current($hqId);

            $next = null;

            if ($invoice !== null) {
                $outstanding = max(0.0, (float) $invoice['total'] - (float) $invoice['amount_paid']);
                $due = strtotime((string) $invoice['due_date']) ?: $today;

                $next = [
                    'invoice_no' => (string) $invoice['invoice_no'],
                    'status' => (string) $invoice['status'],
                    // An invoice issued before the group formed has no line per
                    // branch yet (E5: the group takes over at the next period).
                    // It is still the HQ's invoice, but calling it a "group
                    // invoice" would be a promise the paper does not keep.
                    'covers_group' => (int) ($invoice['group_lines'] ?? 0) > 0,
                    'amount' => number_format($outstanding, 2),
                    'currency' => $currency,
                    'due_date' => (string) $invoice['due_date'],
                    'days' => (int) round(($due - $today) / 86400),
                    'overdue' => $due < $today,
                ];
            }

            // "Paid" is a fact about the period, not a guess: no invoice is open
            // and the agreement runs past today. A group that is past due is
            // shown as unpaid even if nothing has been invoiced yet.
            $paid = $next === null
                && $current !== null
                && (string) $current['status'] !== 'past_due'
                && !empty($current['period_end'])
                && (strtotime((string) $current['period_end']) ?: 0) >= $today;

            return [
                'branches' => \count($children),
                'names' => array_values(array_filter(array_map(
                    static fn (array $row): string => (string) ($row['name'] ?? ''),
                    \array_slice($children, 0, 3)
                ))),
                'invoice' => $next,
                'paid' => $paid,
                'period_end' => (string) ($current['period_end'] ?? ''),
                'currency' => $currency,
            ];
        } catch (\Throwable) {
            // A registry blip must never cost a shop its dashboard.
            return null;
        }
    }

    /* -------------------------------------------- the four "view all" pages */

    /** CI3 `Dashboard::out_of_stock()` — every product at qty <= 0, lowest first. */
    #[Route('/dashboard/out_of_stock', name: 'dashboard_out_of_stock', methods: ['GET'])]
    public function outOfStock(Request $request): Response
    {
        return $this->listScreen(
            $request,
            'out_of_stock',
            ['product_name', 'qty'],
            $this->listRows($this->dashboard->outOfStock(), false)
        );
    }

    /** CI3 `Dashboard::low_stock()` — 0 < qty <= the shop's low-stock threshold. */
    #[Route('/dashboard/low_stock', name: 'dashboard_low_stock', methods: ['GET'])]
    public function lowStock(Request $request): Response
    {
        return $this->listScreen(
            $request,
            'low_stock_warning',
            ['product_name', 'qty'],
            $this->listRows($this->dashboard->lowStock(), false)
        );
    }

    /** CI3 `Dashboard::expiring_soon()` — expiring within 30 days, soonest first. */
    #[Route('/dashboard/expiring_soon', name: 'dashboard_expiring_soon', methods: ['GET'])]
    public function expiringSoon(Request $request): Response
    {
        return $this->listScreen(
            $request,
            'expiring_soon',
            ['product_name', 'exp_date'],
            $this->listRows($this->dashboard->expiringSoon(), true)
        );
    }

    /** CI3 `Dashboard::top_performing()` — the 50 best sellers of 30 days. */
    #[Route('/dashboard/top_performing', name: 'dashboard_top_performing', methods: ['GET'])]
    public function topPerforming(Request $request): Response
    {
        return $this->listScreen(
            $request,
            'top_performing_items',
            ['product_name', 'qty'],
            $this->listRows($this->dashboard->topPerforming(), false)
        );
    }

    /**
     * The JSON shape CI3's `dash_list` Alpine component filtered: one key per
     * row (the product code — stable, never the loop index), the code for the
     * edit modal, and the cells already formatted for the table.
     *
     * @param  list<array<string,mixed>>        $rows
     * @return list<array<string,mixed>>
     */
    private function listRows(array $rows, bool $expiring): array
    {
        $out = [];

        foreach ($rows as $i => $row) {
            $code = (string) ($row['code'] ?? '');

            $out[] = [
                'key' => $code !== '' ? $code : 'row-' . $i,
                'code' => $code,
                'cells' => $expiring
                    ? [(string) $row['name'], (string) $row['exp_date']]
                    : [(string) $row['name'], number_format((float) $row['qty'], 2)],
            ];
        }

        return $out;
    }

    /**
     * The shared page for the four lists: back link, client-side search and —
     * for an operator allowed to edit products — click-a-row to open the edit
     * modal (CI3 `dashList`, `views/dashboard_list.php`).
     *
     * @param list<string>               $headers
     * @param list<array<string,mixed>>  $rows
     */
    private function listScreen(Request $request, string $headingKey, array $headers, array $rows): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);

        $heading = $this->translator->t($headingKey, $user->locale);
        $data = $this->payload->shell($user, $heading, 'dashboard', array_merge(self::STRINGS, self::LIST_STRINGS));

        $app = $data + [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/dashboard-list.js',
            // the shared 'Edit product' modal lives in products.js
            'page_scripts' => ['/assets/js/pages/products.js'],
        ];

        $response = $this->render('dashboard_list.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'heading' => $heading,
            'headers' => $headers,
            'rows_json' => json_encode(
                $rows,
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            ),
            'can_edit' => $this->permissions->can($user, 'products.edit'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/api/dashboard', name: 'api_dashboard', methods: ['GET'])]
    public function metrics(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        return Json::ok($this->dashboard->overview($user));
    }

    /** Admin-only business notifications (AGENTS.md §7.2). */
    #[Route('/api/dashboard/notifications', name: 'api_dashboard_notifications', methods: ['GET'])]
    public function notifications(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!\in_array($user->role, [1, 2], true)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        return Json::ok($this->dashboard->notifications($user));
    }
}
