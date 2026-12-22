<?php

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\DashboardRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\SessionUser;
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
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly DashboardRepository $dashboard,
        private readonly SettingRepository $setting,
        private readonly Csrf $csrf,
        private readonly \App\Ui\LocaleOverride $locale,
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
