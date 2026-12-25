<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\ShopadminRepository;
use App\Repository\ShopDepositRepository;
use App\Repository\ShopRepository;
use App\Security\Ci3SessionBridge;
use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F6.2 — Store admin (wave 6).
 *
 * Port of `application/controllers/Shopadmin.php`: the back office of the
 * online store — incoming orders, payment confirmation, shipping, access
 * requests and the storefront customers. Same URLs, same words, and the same
 * one rule that matters: an online order becomes a POS sale ONLY when an
 * operator confirms it (`confirm_and_mirror`), and only once.
 *
 * Gate: roles 1 (super admin), 2 (admin) and 3 (manager), the same three the
 * legacy `guard()` let in. The storefront itself stays a separate session — an
 * operator opens this screen with their own back-office login, never with a
 * customer PIN.
 */
final class ShopadminController extends AbstractController
{
    private const STRINGS = [
        'online_store', 'online_orders', 'online_access_requests', 'online_payments',
        'online_shipping', 'shopadmin_title', 'shopadmin_back_to_pos',
        'shop_online_view', 'shopadmin_deposits', 'shopadmin_no_deposits', 'shopadmin_deposit_confirm',
        'shopadmin_deposit_reject',
        'shop_deposit_pending', 'shop_deposit_approved', 'shop_deposit_rejected',
        'shop_deposit_method_bank_transfer', 'shop_deposit_method_cash',
        'shopadmin_msg_deposit_missing', 'shopadmin_msg_deposit_failed',
        'shopadmin_msg_deposit_confirmed', 'shopadmin_msg_deposit_rejected',
        // 10 — the delivery-agency endorsement screen.
        'shopadmin_agencies', 'shopadmin_agencies_hint', 'shopadmin_agencies_empty',
        // the one-line context each screen's page head prints
        'shopadmin_orders_hint', 'shopadmin_payments_hint', 'shopadmin_deposits_hint',
        'shopadmin_shipping_hint', 'shopadmin_access_hint', 'shopadmin_customers_hint',
        'shopadmin_order_hint',
        'shopadmin_agency_endorsements', 'shopadmin_agency_verified', 'shopadmin_agency_endorsed',
        'shopadmin_agency_endorse', 'shopadmin_msg_agency_endorsed', 'shopadmin_msg_agency_already',
        'shopadmin_msg_agency_missing', 'err_forbidden', 'err_session',
        'shopadmin_agency_warning_title', 'shopadmin_agency_warning', 'shopadmin_agency_rule',
        'shopadmin_agency_confirm_title', 'shopadmin_agency_confirm_body',
        'shopadmin_agency_confirm_yes', 'shopadmin_agency_confirm_cancel',
        'shopadmin_agency_docs_pending',
        'shopadmin_deposit_confirmed_notice', 'shopadmin_deposit_rejected_notice',
        'shopadmin_store_customers', 'shopadmin_incoming_orders', 'shopadmin_order',
        'shopadmin_customer', 'shopadmin_items', 'shopadmin_placed', 'shopadmin_view',
        'shopadmin_no_orders', 'shopadmin_status_filter', 'shopadmin_confirm',
        'shopadmin_confirm_available', 'shopadmin_hold', 'shopadmin_cancel_order',
        'shopadmin_confirm_payment', 'shopadmin_decline_payment', 'shopadmin_note',
        'shopadmin_assign_shipper', 'shopadmin_shipper', 'shopadmin_mark_shipped',
        'shopadmin_mark_delivered', 'shopadmin_mark_ready', 'shopadmin_mark_picked_up',
        'shopadmin_activate', 'shopadmin_reject', 'shopadmin_pin_issued',
        'shopadmin_relay_pin', 'shopadmin_link_customer', 'shopadmin_selected_customer',
        'shopadmin_new_customer_note', 'shopadmin_no_requests', 'shopadmin_requested',
        'shopadmin_disable_access', 'shopadmin_enable_access', 'shopadmin_wholesale_price',
        'shopadmin_retail_price', 'shopadmin_reset_pin', 'shopadmin_no_customers',
        'shopadmin_access', 'shopadmin_price', 'shopadmin_no_payments', 'shopadmin_proof',
        'shopadmin_method', 'shopadmin_deliver_to', 'shopadmin_payments_title',
        'shopadmin_shortfalls_title', 'shopadmin_msg_ok', 'shopadmin_msg_forbidden',
        'shopadmin_msg_invalid_request', 'shopadmin_msg_request_missing',
        'shopadmin_msg_access_activated', 'shopadmin_msg_request_rejected',
        'shopadmin_msg_access_enabled', 'shopadmin_msg_access_disabled',
        'shopadmin_msg_customer_invalid', 'shopadmin_msg_customer_missing',
        'shopadmin_msg_customer_update_failed', 'shopadmin_msg_pin_reset',
        'shopadmin_msg_price_wholesale', 'shopadmin_msg_price_retail',
        'shopadmin_msg_order_invalid', 'shopadmin_msg_order_missing',
        'shopadmin_msg_order_already', 'shopadmin_msg_order_no_items',
        'shopadmin_msg_order_short', 'shopadmin_msg_order_none_available',
        'shopadmin_msg_order_confirmed', 'shopadmin_msg_payment_declined',
        'shopadmin_msg_order_held', 'shopadmin_msg_order_cancelled',
        'shopadmin_msg_shipper_required', 'shopadmin_msg_shipper_assigned',
        'shopadmin_msg_shipped', 'shopadmin_msg_delivered', 'shopadmin_msg_ready_pickup',
        'shopadmin_msg_picked_up', 'shopadmin_msg_schema_missing',
        'shopadmin_msg_price_column_missing',
        // shared vocabulary the screens print
        'search', 'status', 'date', 'total', 'subtotal', 'delivery_fee', 'mobile',
        'email', 'name', 'amount', 'close', 'save', 'cancel', 'loading', 'back', 'all',
        'online_store_enable', 'shopadmin_pos_order',
        'shop_status_pending', 'shop_status_confirmed', 'shop_status_processing',
        'shop_status_shipped', 'shop_status_delivered', 'shop_status_ready_pickup',
        'shop_status_picked_up', 'shop_status_cancelled', 'shop_pay_pending_confirmation',
        'shop_pay_unpaid', 'shop_pay_declined', 'shop_pay_paid', 'shop_ful_pickup',
        'shop_ful_delivery', 'shop_mode_bank', 'shop_mode_cod', 'shop_delivery_address',
        'shop_delivery_city', 'shop_payment', 'shop_fulfillment', 'shop_order_id',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly ShopadminRepository $admin,
        private readonly ShopRepository $shop,
        private readonly ShopDepositRepository $deposits,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly TenantContext $tenant,
        private readonly \App\Repository\AgencyRepository $agencies,
        private readonly \App\Repository\LandlordAuditRepository $audit,
    ) {
    }

    /* -------------------------------------------------------------------- screens */

    #[Route('/shopadmin', name: 'shopadmin', methods: ['GET'])]
    #[Route('/shopadmin/index', name: 'shopadmin_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->ordersScreen($request, 'pending');
    }

    #[Route('/shopadmin/orders', name: 'shopadmin_orders', methods: ['GET'])]
    #[Route('/shopadmin/orders/{status}', name: 'shopadmin_orders_status', methods: ['GET'])]
    public function orders(Request $request, ?string $status = 'all'): Response
    {
        return $this->ordersScreen($request, (string) ($status ?: 'all'));
    }

    #[Route('/shopadmin/order_detail/{id}', name: 'shopadmin_order_detail', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[Route('/shopadmin/order_detail', name: 'shopadmin_order_detail_query', methods: ['GET'])]
    public function orderDetail(Request $request, ?int $id = null): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $gate = $this->gate($user);

        if ($gate !== null) {
            return $gate;
        }

        $orderId = (int) ($id ?? $request->query->get('id', 0));
        $order = $orderId > 0 ? $this->admin->orderDetail($orderId) : null;

        if ($order === null) {
            throw new NotFoundHttpException('Order not found.');
        }

        return $this->screen($request, $user, 'shopadmin/order_detail.html.twig', 'shopadmin', [
            'order' => $order,
            'shippers' => $this->admin->shippers(),
            'statusLabel' => $this->label('shop_status_', (string) $order['status']),
            'paymentStatusLabel' => $this->label('shop_pay_', (string) $order['payment_status']),
            'fulfillmentLabel' => $this->label('shop_ful_', (string) $order['fulfillment']),
            'modeLabel' => $this->label('shop_mode_', (string) $order['payment_mode']),
            'whatsapp' => $this->shop->whatsapp(),
        ]);
    }

    #[Route('/shopadmin/access_requests', name: 'shopadmin_access_requests', methods: ['GET'])]
    public function accessRequests(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $gate = $this->gate($user);

        if ($gate !== null) {
            return $gate;
        }

        return $this->screen($request, $user, 'shopadmin/access_requests.html.twig', 'shopadmin_access', [
            'requests' => $this->admin->accessRequests('all'),
        ]);
    }

    /**
     * Customer deposits from the storefront: confirming one writes the credit into
     * the customer ledger — the same funnel the till's "Receive payment" uses.
     */
    #[Route('/shopadmin/deposits', name: 'shopadmin_deposits', methods: ['GET'])]
    public function deposits(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $gate = $this->gate($user);

        if ($gate !== null) {
            return $gate;
        }

        $rows = [];

        foreach ($this->deposits->recent(60) as $row) {
            $row['status_label'] = $this->label('shop_deposit_', (string) $row['status']);
            $row['method_label'] = $this->label('shop_deposit_method_', (string) $row['method']);
            $row['status_class'] = match ((string) $row['status']) {
                'approved' => 'bg-emerald-100 text-emerald-800',
                'rejected' => 'bg-red-100 text-red-700',
                default => 'bg-amber-100 text-amber-800',
            };
            $rows[] = $row;
        }

        return $this->screen($request, $user, 'shopadmin/deposits.html.twig', 'shopadmin_deposits', [
            'deposits' => $rows,
        ]);
    }

    #[Route('/shopadmin/confirm_deposit', name: 'shopadmin_confirm_deposit', methods: ['POST'])]
    public function confirmDeposit(Request $request): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $user = $this->session->user($request);
        $locale = $this->localeOf($request);
        $depositId = (int) $this->input($request, 'deposit_id', 0);
        $deposit = $depositId > 0 ? $this->deposits->find($depositId) : null;

        if ($deposit === null || (string) $deposit['status'] !== 'pending') {
            return Json::fail($this->translator->t('shopadmin_msg_deposit_missing', $locale));
        }

        $methodName = $this->label('shop_deposit_method_', (string) $deposit['method']);
        $done = $this->deposits->confirm($depositId, (int) $user->id, $methodName);

        if ($done === null) {
            return Json::fail($this->translator->t('shopadmin_msg_deposit_failed', $locale), [], Json::SERVER_ERROR);
        }

        $amount = number_format((float) $deposit['amount'], 2);

        $this->shop->notify(
            (int) $deposit['customer_id'],
            0,
            '',
            'deposit',
            str_replace(
                ['{amount}', '{reference}'],
                [$amount, $done['reference']],
                $this->translator->t('shopadmin_deposit_confirmed_notice', $locale)
            )
        );

        return Json::ok(
            ['reference' => $done['reference']],
            $this->translator->t('shopadmin_msg_deposit_confirmed', $locale)
        );
    }

    #[Route('/shopadmin/reject_deposit', name: 'shopadmin_reject_deposit', methods: ['POST'])]
    public function rejectDeposit(Request $request): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $locale = $this->localeOf($request);
        $depositId = (int) $this->input($request, 'deposit_id', 0);
        $deposit = $depositId > 0 ? $this->deposits->find($depositId) : null;

        if ($deposit === null || (string) $deposit['status'] !== 'pending') {
            return Json::fail($this->translator->t('shopadmin_msg_deposit_missing', $locale));
        }

        $this->deposits->reject($depositId, (int) $this->session->user($request)->id);

        $this->shop->notify(
            (int) $deposit['customer_id'],
            0,
            '',
            'deposit',
            $this->translator->t('shopadmin_deposit_rejected_notice', $locale)
        );

        return Json::ok(null, $this->translator->t('shopadmin_msg_deposit_rejected', $locale));
    }

    #[Route('/shopadmin/customers', name: 'shopadmin_customers', methods: ['GET'])]
    public function customers(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $gate = $this->gate($user);

        if ($gate !== null) {
            return $gate;
        }

        return $this->screen($request, $user, 'shopadmin/customers.html.twig', 'shopadmin_customers', [
            'customers' => $this->admin->shopCustomers('all'),
        ]);
    }

    /* ------------------------------------------------------- 10 delivery agencies */

    /** A shop endorses the agencies that deliver for it (10 §4.2). */
    #[Route('/shopadmin/agencies', name: 'shopadmin_agencies', methods: ['GET'])]
    public function agencies(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $gate = $this->gate($user);

        if ($gate !== null) {
            return $gate;
        }

        $shopTenantId = $this->agencies->tenantId($this->tenant->key());

        return $this->screen($request, $user, 'shopadmin/agencies.html.twig', 'shopadmin_agencies', [
            'agencies' => $this->agencies->agencies(),
            'endorsed' => $this->agencies->endorsedBy($shopTenantId),
        ]);
    }

    #[Route('/api/shopadmin/agencies/{id}/endorse', name: 'api_shopadmin_agency_endorse', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function endorseAgency(Request $request, int $id): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!\in_array($user->role, [1, 2, 3], true)) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        if ($this->agencies->agencyById($id) === null) {
            return Json::fail($this->translator->t('shopadmin_msg_agency_missing', $user->locale), [], Json::NOT_FOUND);
        }

        $shopTenantId = $this->agencies->tenantId($this->tenant->key());
        $created = $this->agencies->endorse($id, $shopTenantId, trim(strip_tags((string) ($request->request->get('note') ?? ''))));

        // 10 §5 — the second endorsement can complete the gate: the agency is
        // approved and its 14-day trial starts today.
        $approved = $this->agencies->approveIfReady($id);

        if ($approved['approved']) {
            $this->audit->log(
                'agency.approved',
                'tenant',
                $id,
                'Agency endorsed by ' . AgencyRepository::ENDORSEMENTS_REQUIRED . ' shops; trial until ' . $approved['until'],
                (int) $user->id,
                (string) $user->email,
                (string) ($request->getClientIp() ?? ''),
                (string) $request->headers->get('User-Agent', '')
            );
        }

        return Json::ok(
            ['id' => $id, 'already' => !$created, 'approved' => $approved['approved'], 'trial_until' => $approved['until']],
            $this->translator->t($created ? 'shopadmin_msg_agency_endorsed' : 'shopadmin_msg_agency_already', $user->locale)
        );
    }

    /**
     * 10 §4.1 — the shop asks for a rider: the paid delivery order goes on the
     * board with its city and a quarter, never the customer's address.
     */
    #[Route('/api/delivery/request', name: 'api_delivery_request', methods: ['POST'])]
    public function requestRider(Request $request): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!\in_array($user->role, [1, 2, 3], true)) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $locale = $user->locale;
        $input = json_decode((string) $request->getContent(), true);
        $input = \is_array($input) ? $input : $request->request->all();
        $orderId = (int) ($input['order_id'] ?? 0);
        $order = $orderId > 0 ? $this->admin->getOrder($orderId) : null;

        if ($order === null) {
            return Json::fail($this->translator->t('shopadmin_msg_order_missing', $locale), [], Json::NOT_FOUND);
        }

        $shopTenantId = $this->agencies->tenantId($this->tenant->key());

        if ($this->agencies->liveRequestFor($shopTenantId, $orderId) !== null) {
            return Json::fail($this->translator->t('shopadmin_msg_delivery_exists', $locale), [], Json::CONFLICT);
        }

        $id = $this->agencies->createRequest([
            'shop_tenant_id' => $shopTenantId,
            'order_id' => $orderId,
            'order_number' => (string) ($order['order_number'] ?? ('#' . $orderId)),
            'city' => trim(strip_tags((string) ($input['city'] ?? $order['delivery_city'] ?? ''))),
            'drop_area' => trim(strip_tags((string) ($input['area'] ?? ''))),
            'fee' => (float) ($order['delivery_fee'] ?? 0),
            'cash_on_delivery' => (string) ($order['payment_mode'] ?? '') === 'cod',
        ]);

        return Json::ok(['id' => $id, 'status' => 'open'], $this->translator->t('shopadmin_msg_delivery_requested', $locale));
    }

    #[Route('/shopadmin/payments', name: 'shopadmin_payments', methods: ['GET'])]
    public function payments(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $gate = $this->gate($user);

        if ($gate !== null) {
            return $gate;
        }

        return $this->screen($request, $user, 'shopadmin/payments.html.twig', 'shopadmin_payments', [
            'orders' => $this->admin->pendingPayments(),
            'whatsapp' => $this->shop->whatsapp(),
            // M0 — a proof is stored under the shop's own folder.
            'proof_base' => '/assets/upload/shop_payments/' . $this->tenant->key() . '/',
        ]);
    }

    #[Route('/shopadmin/shipping', name: 'shopadmin_shipping', methods: ['GET'])]
    public function shipping(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $gate = $this->gate($user);

        if ($gate !== null) {
            return $gate;
        }

        return $this->screen($request, $user, 'shopadmin/shipping.html.twig', 'shopadmin_shipping', [
            'orders' => $this->admin->orders('all'),
            'shippers' => $this->admin->shippers(),
        ]);
    }

    /* ----------------------------------------------------------------------- writes */

    #[Route('/shopadmin/search_customers_json', name: 'shopadmin_search_customers', methods: ['POST', 'GET'])]
    public function searchCustomers(Request $request): JsonResponse
    {
        if (($gate = $this->jsonGate($request)) !== null) {
            return $gate;
        }

        $q = trim(strip_tags((string) $this->input($request, 'q')));

        return Json::ok(
            ['customers' => $this->admin->searchCustomers($q)],
            $this->translator->t('shopadmin_msg_ok', $this->localeOf($request))
        );
    }

    #[Route('/shopadmin/activate', name: 'shopadmin_activate', methods: ['POST'])]
    #[Route('/api/shopadmin/access/{id}/activate', name: 'api_shopadmin_activate', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function activate(Request $request, ?int $id = null): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $user = $this->session->user($request);
        $locale = $this->localeOf($request);
        $requestId = (int) ($id ?? $this->input($request, 'request_id', 0));
        $customerId = (int) $this->input($request, 'customer_id', 0);

        if ($requestId <= 0) {
            return Json::fail($this->translator->t('shopadmin_msg_invalid_request', $locale));
        }

        $result = $this->admin->activateAccess($requestId, $customerId, (int) $user->id);

        if (!$result['success']) {
            return Json::fail($this->translator->t((string) $result['message'], $locale));
        }

        return Json::ok(
            ['pin' => $result['pin'], 'customer_id' => $result['customer_id']],
            $this->translator->t((string) $result['message'], $locale)
        );
    }

    #[Route('/shopadmin/reject_request', name: 'shopadmin_reject_request', methods: ['POST'])]
    public function rejectRequest(Request $request): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $user = $this->session->user($request);
        $locale = $this->localeOf($request);
        $requestId = (int) $this->input($request, 'request_id', 0);

        if ($requestId <= 0) {
            return Json::fail($this->translator->t('shopadmin_msg_invalid_request', $locale));
        }

        $result = $this->admin->rejectAccess($requestId, (int) $user->id);

        return Json::ok(null, $this->translator->t((string) $result['message'], $locale));
    }

    #[Route('/shopadmin/toggle_customer_access', name: 'shopadmin_toggle_access', methods: ['POST'])]
    public function toggleCustomerAccess(Request $request): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $locale = $this->localeOf($request);
        $customerId = (int) $this->input($request, 'customer_id', 0);
        $status = (string) $this->input($request, 'status', '');

        if ($customerId <= 0 || !\in_array($status, ['active', 'disabled'], true)) {
            return Json::fail($this->translator->t('shopadmin_msg_invalid_request', $locale));
        }

        if (!$this->admin->setCustomerShopAccess($customerId, $status)) {
            return Json::fail($this->translator->t('shopadmin_msg_customer_update_failed', $locale));
        }

        return Json::ok(
            ['status' => $status],
            $this->translator->t($status === 'active' ? 'shopadmin_msg_access_enabled' : 'shopadmin_msg_access_disabled', $locale)
        );
    }

    #[Route('/shopadmin/toggle_customer_price', name: 'shopadmin_toggle_price', methods: ['POST'])]
    public function toggleCustomerPrice(Request $request): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $locale = $this->localeOf($request);
        $customerId = (int) $this->input($request, 'customer_id', 0);
        $mode = (string) $this->input($request, 'mode', '');

        if ($customerId <= 0 || !\in_array($mode, ['retail', 'wholesale'], true)) {
            return Json::fail($this->translator->t('shopadmin_msg_invalid_request', $locale));
        }

        if (!$this->shop->columnExists('customers', 'shop_price_mode')) {
            return Json::fail($this->translator->t('shopadmin_msg_price_column_missing', $locale));
        }

        if (!$this->admin->setCustomerPriceMode($customerId, $mode)) {
            return Json::fail($this->translator->t('shopadmin_msg_customer_update_failed', $locale));
        }

        return Json::ok(
            ['mode' => $mode],
            $this->translator->t($mode === 'wholesale' ? 'shopadmin_msg_price_wholesale' : 'shopadmin_msg_price_retail', $locale)
        );
    }

    #[Route('/shopadmin/reset_customer_pin', name: 'shopadmin_reset_pin', methods: ['POST'])]
    public function resetCustomerPin(Request $request): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $user = $this->session->user($request);
        $locale = $this->localeOf($request);
        $customerId = (int) $this->input($request, 'customer_id', 0);
        $result = $this->admin->resetCustomerPin($customerId, (int) $user->id);

        if (!$result['success']) {
            return Json::fail($this->translator->t((string) $result['message'], $locale));
        }

        return Json::ok(['pin' => $result['pin']], $this->translator->t((string) $result['message'], $locale));
    }

    #[Route('/shopadmin/confirm_payment', name: 'shopadmin_confirm_payment', methods: ['POST'])]
    #[Route('/api/shopadmin/payments/{id}/confirm', name: 'api_shopadmin_confirm_payment', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function confirmPayment(Request $request, ?int $id = null): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $user = $this->session->user($request);
        $locale = $this->localeOf($request);
        $orderId = (int) ($id ?? $this->input($request, 'order_id', 0));

        if ($orderId <= 0) {
            return Json::fail($this->translator->t('shopadmin_msg_order_invalid', $locale));
        }

        return $this->confirmResult($this->admin->confirmPayment($orderId, (int) $user->id), $locale);
    }

    #[Route('/shopadmin/decline_payment', name: 'shopadmin_decline_payment', methods: ['POST'])]
    public function declinePayment(Request $request): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $user = $this->session->user($request);
        $locale = $this->localeOf($request);
        $orderId = (int) $this->input($request, 'order_id', 0);
        $note = strip_tags((string) $this->input($request, 'note', ''));

        if ($orderId <= 0) {
            return Json::fail($this->translator->t('shopadmin_msg_order_invalid', $locale));
        }

        $result = $this->admin->declinePayment($orderId, $note, (int) $user->id);

        return Json::ok(null, $this->translator->t((string) $result['message'], $locale));
    }

    #[Route('/shopadmin/confirm_order', name: 'shopadmin_confirm_order', methods: ['POST'])]
    public function confirmOrder(Request $request): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $user = $this->session->user($request);
        $locale = $this->localeOf($request);
        $orderId = (int) $this->input($request, 'order_id', 0);

        if ($orderId <= 0) {
            return Json::fail($this->translator->t('shopadmin_msg_order_invalid', $locale));
        }

        return $this->confirmResult($this->admin->confirmOrder($orderId, (int) $user->id), $locale);
    }

    #[Route('/shopadmin/confirm_available_only', name: 'shopadmin_confirm_available', methods: ['POST'])]
    public function confirmAvailableOnly(Request $request): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $user = $this->session->user($request);
        $locale = $this->localeOf($request);
        $orderId = (int) $this->input($request, 'order_id', 0);

        if ($orderId <= 0) {
            return Json::fail($this->translator->t('shopadmin_msg_order_invalid', $locale));
        }

        return $this->confirmResult($this->admin->confirmAvailableOnly($orderId, (int) $user->id), $locale);
    }

    #[Route('/shopadmin/hold_order', name: 'shopadmin_hold_order', methods: ['POST'])]
    public function holdOrder(Request $request): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $user = $this->session->user($request);
        $locale = $this->localeOf($request);
        $orderId = (int) $this->input($request, 'order_id', 0);
        $note = strip_tags((string) $this->input($request, 'note', ''));

        if ($orderId <= 0) {
            return Json::fail($this->translator->t('shopadmin_msg_order_invalid', $locale));
        }

        $result = $this->admin->holdOrder($orderId, $note, (int) $user->id);

        return Json::ok(null, $this->translator->t((string) $result['message'], $locale));
    }

    #[Route('/shopadmin/cancel_order', name: 'shopadmin_cancel_order', methods: ['POST'])]
    public function cancelOrder(Request $request): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $user = $this->session->user($request);
        $locale = $this->localeOf($request);
        $orderId = (int) $this->input($request, 'order_id', 0);

        if ($orderId <= 0) {
            return Json::fail($this->translator->t('shopadmin_msg_order_invalid', $locale));
        }

        $result = $this->admin->cancelOrder($orderId, (int) $user->id);

        return Json::ok(null, $this->translator->t((string) $result['message'], $locale));
    }

    #[Route('/shopadmin/assign_shipper', name: 'shopadmin_assign_shipper', methods: ['POST'])]
    public function assignShipper(Request $request): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $user = $this->session->user($request);
        $locale = $this->localeOf($request);
        $orderId = (int) $this->input($request, 'order_id', 0);
        $shipperId = (int) $this->input($request, 'shipper_id', 0);

        if ($orderId <= 0 || $shipperId <= 0) {
            return Json::fail($this->translator->t('shopadmin_msg_shipper_required', $locale));
        }

        $result = $this->admin->assignShipper($orderId, $shipperId, (int) $user->id);

        return Json::ok(null, $this->translator->t((string) $result['message'], $locale));
    }

    #[Route('/shopadmin/mark_shipped', name: 'shopadmin_mark_shipped', methods: ['POST'])]
    public function markShipped(Request $request): JsonResponse
    {
        return $this->stage($request, 'markShipped');
    }

    #[Route('/shopadmin/mark_delivered', name: 'shopadmin_mark_delivered', methods: ['POST'])]
    public function markDelivered(Request $request): JsonResponse
    {
        return $this->stage($request, 'markDelivered');
    }

    #[Route('/shopadmin/mark_ready_pickup', name: 'shopadmin_mark_ready', methods: ['POST'])]
    public function markReadyPickup(Request $request): JsonResponse
    {
        return $this->stage($request, 'markReadyPickup');
    }

    #[Route('/shopadmin/mark_picked_up', name: 'shopadmin_mark_picked_up', methods: ['POST'])]
    public function markPickedUp(Request $request): JsonResponse
    {
        return $this->stage($request, 'markPickedUp');
    }

    /**
     * POST /api/shopadmin/orders/{id}/status — the backlog's one door for the
     * order stages; each stage calls the same repository method the legacy
     * endpoint called.
     */
    #[Route('/api/shopadmin/orders/{id}/status', name: 'api_shopadmin_order_status', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function status(Request $request, int $id): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $user = $this->session->user($request);
        $locale = $this->localeOf($request);
        $status = (string) $this->input($request, 'status', '');

        $result = match ($status) {
            'confirmed' => $this->admin->confirmOrder($id, (int) $user->id),
            'cancelled' => $this->admin->cancelOrder($id, (int) $user->id),
            'held' => $this->admin->holdOrder($id, strip_tags((string) $this->input($request, 'note', '')), (int) $user->id),
            'shipped' => $this->admin->markShipped($id, (int) $user->id),
            'delivered' => $this->admin->markDelivered($id, (int) $user->id),
            'ready_for_pickup' => $this->admin->markReadyPickup($id, (int) $user->id),
            'picked_up' => $this->admin->markPickedUp($id, (int) $user->id),
            default => ['success' => false, 'message' => 'shopadmin_msg_invalid_request'],
        };

        if (\array_key_exists('data', $result) && \is_array($result['data'])) {
            return $this->confirmResult($result, $locale);
        }

        if (!$result['success']) {
            return Json::fail($this->translator->t((string) $result['message'], $locale));
        }

        return Json::ok(null, $this->translator->t((string) $result['message'], $locale));
    }

    /* ---------------------------------------------------------------------- helpers */

    private function ordersScreen(Request $request, string $status): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $gate = $this->gate($user);

        if ($gate !== null) {
            return $gate;
        }

        $orders = $this->admin->orders($status === '' ? 'all' : $status);

        foreach ($orders as &$order) {
            $order['status_label'] = $this->label('shop_status_', (string) $order['status']);
            $order['payment_status_label'] = $this->label('shop_pay_', (string) $order['payment_status']);
            $order['mode_label'] = $this->label('shop_mode_', (string) $order['payment_mode']);
            $order['fulfillment_label'] = $this->label('shop_ful_', (string) $order['fulfillment']);
        }
        unset($order);

        return $this->screen($request, $user, 'shopadmin/orders.html.twig', 'shopadmin', [
            'status' => $status === '' ? 'all' : $status,
            'orders' => $orders,
            'shopEnabled' => $this->shop->enabled(),
            'filters' => [
                'pending' => 'shop_status_pending',
                'confirmed' => 'shop_status_confirmed',
                'processing' => 'shop_status_processing',
                'shipped' => 'shop_status_shipped',
                'delivered' => 'shop_status_delivered',
                'ready_for_pickup' => 'shop_status_ready_pickup',
                'picked_up' => 'shop_status_picked_up',
                'cancelled' => 'shop_status_cancelled',
            ],
        ]);
    }

    private function stage(Request $request, string $method): JsonResponse
    {
        if (($gate = $this->jsonGate($request, true)) !== null) {
            return $gate;
        }

        $user = $this->session->user($request);
        $locale = $this->localeOf($request);
        $orderId = (int) $this->input($request, 'order_id', 0);

        if ($orderId <= 0) {
            return Json::fail($this->translator->t('shopadmin_msg_order_invalid', $locale));
        }

        $result = $this->admin->$method($orderId, (int) $user->id);

        return Json::ok(null, $this->translator->t((string) $result['message'], $locale));
    }

    /** A confirmation's answer: `data` on success, `errors` (shortfalls) on refusal. */
    private function confirmResult(array $result, string $locale): JsonResponse
    {
        if (!$result['success']) {
            $errors = [];

            if (isset($result['data']['shortfalls'])) {
                $errors['shortfalls'] = (string) json_encode($result['data']['shortfalls']);
            }

            return Json::fail($this->translator->t((string) $result['message'], $locale), $errors);
        }

        return Json::ok(
            [
                'pos_order_id' => $result['data']['pos_order_id'] ?? 0,
                'shortfalls' => $result['data']['shortfalls'] ?? [],
                'credit' => $result['data']['credit'] ?? 0,
            ],
            $this->translator->t((string) $result['message'], $locale)
        );
    }

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/auth/admin');
        }

        return $this->locale->apply($user, $request);
    }

    /** Legacy `guard()`: roles 1, 2 and 3 only. */
    private function gate(SessionUser $user): ?Response
    {
        if (!\in_array($user->role, [1, 2, 3], true)) {
            return $this->redirect('/dashboard');
        }

        return null;
    }

    private function jsonGate(Request $request, bool $assertCsrf = false): ?JsonResponse
    {
        $user = $this->session->user($request);
        $locale = $this->localeOf($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', $locale), [], Json::UNAUTHENTICATED);
        }

        if (!\in_array($user->role, [1, 2, 3], true)) {
            return Json::fail($this->translator->t('shopadmin_msg_forbidden', $locale), [], Json::FORBIDDEN);
        }

        if ($assertCsrf) {
            $this->csrf->assert($request);
        }

        return null;
    }

    /**
     * One screen inside the back-office shell.
     *
     * @param array<string,mixed> $vars
     */
    private function screen(Request $request, SessionUser $user, string $template, string $activeRoute, array $vars): Response
    {
        $token = $this->csrf->token($request);
        $data = $this->payload->shell(
            $user,
            $this->translator->t('shopadmin_title', $user->locale),
            $activeRoute,
            self::STRINGS
        );
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/shopadmin.js';
        // The whole shell payload, not a reduced copy: the rail, the active
        // route and the permissions all travel in APP (as on every other
        // screen) — a smaller object left the store admin with an empty rail.
        $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response = $this->render($template, $vars + $data + ['currency' => $this->shop->currency()]);

        return $this->csrf->attach($response, $token);
    }

    private function label(string $prefix, string $value): string
    {
        $key = $prefix . $value;
        $label = $this->translator->t($key);

        return $label === $key ? $value : $label;
    }

    private function localeOf(Request $request): string
    {
        $user = $this->session->user($request);

        return $user !== null ? $user->locale : $this->session->locale($request);
    }

    /** `api_input()`: JSON body first, then form fields, then the query string. */
    private function input(Request $request, string $key, mixed $default = ''): mixed
    {
        $raw = (string) $request->getContent();

        if ($raw !== '') {
            $json = json_decode($raw, true);

            if (\is_array($json) && \array_key_exists($key, $json)) {
                return $json[$key];
            }
        }

        if ($request->request->has($key)) {
            return $request->request->get($key);
        }

        if ($request->query->has($key)) {
            return $request->query->get($key);
        }

        return $default;
    }
}