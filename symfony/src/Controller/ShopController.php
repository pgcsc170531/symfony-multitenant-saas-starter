<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\ShopAccess;
use App\Http\Csrf;
use App\Http\Json;
use App\Media\ProductMedia;
use App\Repository\CustomerStatementRepository;
use App\Repository\SettingRepository;
use App\Repository\ShopDepositRepository;
use App\Repository\ShopRepository;
use App\Security\Ci3SessionBridge;
use App\Security\LegacySessionWriter;
use App\Tenancy\TenantContext;
use App\Ui\Theme;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F6.1 — Customer storefront (wave 6).
 *
 * Port of `application/controllers/Shop.php`: the same URLs, the same words on
 * the same refusals, the same price rule (`shop_selling_price`) and the same
 * checkout arithmetic as the legacy storefront, so an order placed from the
 * browser is the order the till would have written.
 *
 * The shopper's session is the legacy `shop_customer_*` trio written through
 * `LegacySessionWriter` (the ONE session writer), which is what `shopadmin`
 * reads while it is still served by CI3 — and what keeps a storefront sign-in
 * from ever becoming an operator sign-in.
 *
 * Read-only rules worth knowing:
 *   • the store must be switched on in Business Profile (`ecommerce_enabled`);
 *   • a product's availability is its stock at the ONLINE outlet, against the
 *     storefront low-stock threshold (`out_of_stock` / `only_a_few` / `available`);
 *   • prices are retail unless the site (or this customer) is on wholesale.
 */
final class ShopController extends AbstractController
{
    private const MAX_PROOF_BYTES = 2097152;

    /** Strings these pages (and the Alpine script) print. Anything not here is an i18n bug. */
    private const STRINGS = [
        'login', 'logout', 'notifications', 'mark_all_read', 'please_wait', 'full_name',
        'amount', 'total', 'subtotal', 'qty', 'search', 'all', 'back', 'loading', 'yes', 'no',
        'delivery_fee', 'bank_transfer_details', 'out_of_stock', 'save', 'cancel',
        'shop_benefit_order', 'shop_benefit_stock', 'shop_benefit_nocall',
        'admin', 'powered_by', 'point_of_sales', 'online_store',
        // storefront chrome and screens
        'shop_welcome', 'shop_guest_lead', 'shop_login_request', 'shop_outstanding',
        'shop_my_orders', 'shop_popular', 'shop_search_placeholder', 'shop_add_to_cart',
        'shop_added_to_cart', 'shop_loading', 'shop_no_products', 'shop_your_cart',
        'shop_cart_empty', 'shop_only_x', 'shop_avail_available', 'shop_avail_only_a_few',
        'shop_fulfillment', 'shop_pickup', 'shop_delivery', 'shop_delivery_address',
        'shop_delivery_city', 'shop_payment', 'shop_bank_transfer', 'shop_cod',
        'shop_bank_coming_soon', 'shop_bank_proof_hint', 'shop_place_order', 'shop_placing',
        'shop_login_to_see_orders', 'shop_no_orders', 'shop_login_to_order',
        'shop_blocked_title', 'shop_blocked_hint', 'shop_blocked_line', 'shop_ok_adjust',
        'shop_set_new_pin', 'shop_set_new_pin_hint', 'shop_new_pin', 'shop_confirm_pin',
        'shop_save_pin', 'shop_pin_save_failed', 'shop_order_failed', 'shop_back',
        'shop_continue', 'shop_phone', 'shop_enter_pin_for', 'shop_pin', 'shop_request_lead',
        'shop_request_access', 'shop_start_over', 'shop_login_lead', 'shop_back_to_shop',
        'shop_step_placed', 'shop_step_payment', 'shop_step_processing', 'shop_step_shipped',
        'shop_step_delivered', 'shop_step_ready', 'shop_step_picked_up',
        'shop_order_cancelled', 'shop_status_pending', 'shop_status_confirmed',
        'shop_status_processing', 'shop_status_shipped', 'shop_status_delivered',
        'shop_status_ready_pickup', 'shop_status_picked_up', 'shop_status_cancelled',
        'shop_pay_pending_confirmation', 'shop_pay_unpaid', 'shop_pay_declined',
        'shop_pay_paid', 'shop_ful_pickup', 'shop_ful_delivery', 'shop_mode_bank',
        'shop_mode_cod', 'shop_how_to_pay', 'shop_how_to_pay_hint', 'shop_send_whatsapp',
        'shop_proof_sent_note', 'shop_mark_proof_sent', 'shop_saving', 'shop_or_upload',
        'shop_upload_hint', 'shop_upload_proof', 'shop_uploading', 'shop_payments',
        'shop_bank_name', 'shop_account_name', 'shop_account_number', 'shop_order_id',
        'shop_amount', 'shop_notify_title', 'shop_notify_text', 'shop_notify_enable',
        'shop_notify_not_now', 'shop_notify_unsupported', 'shop_notify_enabled_ack',
        'shop_notify_blocked', 'shop_no_notifications', 'shop_order_update',
        'shop_msg_phone_required', 'shop_msg_pin_required', 'shop_msg_phone_invalid',
        'shop_msg_too_many', 'shop_msg_not_registered', 'shop_msg_not_activated',
        'shop_msg_disabled', 'shop_msg_wrong_pin', 'shop_msg_welcome_back',
        'shop_msg_name_required', 'shop_msg_request_pending', 'shop_msg_request_received',
        'shop_msg_login_first', 'shop_msg_new_pin_required', 'shop_msg_pin_short',
        'shop_msg_pin_mismatch', 'shop_msg_pin_updated', 'shop_msg_store_unavailable',
        'shop_msg_cart_empty', 'shop_msg_delivery_required', 'shop_msg_customer_missing',
        'shop_msg_product_gone', 'shop_msg_items_blocked', 'shop_msg_order_placed',
        'shop_msg_order_missing', 'shop_msg_unauthorized', 'shop_msg_not_available',
        'shop_msg_proof_uploaded', 'shop_msg_proof_ack', 'shop_msg_proof_missing',
        'shop_msg_proof_type', 'shop_msg_proof_size', 'shop_msg_proof_save',
        'shop_msg_not_logged_in', 'shop_msg_invalid_order', 'shop_msg_invalid_notification',
        'shop_msg_ok', 'shop_unavailable_hint',
        // frictionless signup + storefront pricing
        'shop_remember_device', 'shop_create_account', 'shop_signup_note', 'shop_new_customer_lead',
        'shop_joined_title', 'shop_joined_pin', 'shop_promo', 'shop_signin_for_price', 'shop_later',
        'shop_msg_signup_closed', 'shop_msg_phone_taken', 'shop_msg_account_ready',
        // product page + modernised chrome
        'shop_quantity', 'shop_in_stock', 'shop_view_cart', 'shop_clear_cart', 'shop_more_like_this',
        'shop_featured', 'shop_items', 'shop_account', 'shop_signin_to_order',
        // category slider + search results
        'shop_prev', 'shop_next', 'shop_all_categories', 'shop_results_for',
        // cart drawer
        'close', 'shop_keep_shopping',
        // PWA install, offline shell, live order updates
        'shop_install_title', 'shop_install_hint', 'shop_install_hint_ios', 'shop_install_cta',
        'shop_offline_title', 'shop_offline_hint', 'shop_offline_retry', 'shop_order_update',
        'shop_live_now',
        // my account: credit balance + deposits
        'shop_my_account', 'shop_balance', 'shop_balance_owed', 'shop_balance_credit', 'shop_balance_settled',
        'shop_deposit_title', 'shop_deposit_hint', 'shop_deposit_amount',
        'shop_deposit_method', 'shop_deposit_method_bank_transfer', 'shop_deposit_method_cash',
        'shop_deposit_note', 'shop_deposit_note_hint', 'shop_deposit_send', 'shop_deposit_sending',
        'shop_deposit_mine', 'shop_deposit_none', 'shop_deposit_pending', 'shop_deposit_approved',
        'shop_deposit_rejected', 'shop_deposit_bank_hint', 'shop_ledger_title', 'shop_ledger_none',
        'shop_ledger_debit', 'shop_ledger_credit', 'shop_msg_deposit_amount', 'shop_msg_deposit_pending',
        'shop_msg_deposit_failed', 'shop_msg_deposit_sent',
        'shop_tab_pay', 'shop_tab_payments', 'shop_tab_statement',
        // statement of account: date range + download
        'shop_statement_title', 'shop_statement_search', 'shop_statement_download',
        'shop_statement_from', 'shop_statement_to', 'shop_statement_show', 'shop_statement_all',
        'shop_statement_date', 'shop_statement_desc', 'shop_statement_debit',
        'shop_statement_credit', 'shop_statement_balance', 'shop_statement_opening',
        'shop_statement_closing', 'shop_statement_totals', 'shop_statement_none',
        'shop_statement_print', 'shop_statement_hint', 'shop_statement_period',
        'shop_statement_carry',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly LegacySessionWriter $sessions,
        private readonly ShopRepository $shop,
        private readonly ShopDepositRepository $deposits,
        private readonly CustomerStatementRepository $statement,
        private readonly SettingRepository $setting,
        private readonly TenantContext $tenant,
        private readonly Translator $translator,
        private readonly Theme $theme,
        private readonly Csrf $csrf,
        private readonly \App\Media\ProductMedia $media,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        private readonly string $assetDir,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
        #[Autowire('%env(APP_SECRET)%')] private readonly string $appSecret,
    ) {
    }

    /** A session id created by an auto sign-in, so the response can carry the cookie. */
    private ?string $freshShopSession = null;

    private const REMEMBER_COOKIE = 'sp_shop_remember';
    private const PHONE_COOKIE = 'sp_shop_phone';
    private const REMEMBER_DAYS = 30;
    private const PHONE_DAYS = 180;

    /* -------------------------------------------------------------------- screens */

    #[Route('/shop', name: 'shop_index', methods: ['GET'])]
    #[Route('/shop/home', name: 'shop_home', methods: ['GET'])]
    public function home(Request $request): Response
    {
        if (!$this->shop->enabled()) {
            return $this->unavailable($request);
        }

        return $this->homePage($request);
    }

    #[Route('/shop/unavailable', name: 'shop_unavailable', methods: ['GET'])]
    public function unavailable(Request $request): Response
    {
        return $this->page($request, 'shop/unavailable.html.twig', [], 'shop_unavailable');
    }

    #[Route('/shop/login', name: 'shop_login', methods: ['GET'])]
    public function login(Request $request): Response
    {
        if (!$this->shop->enabled()) {
            return $this->unavailable($request);
        }

        if ($this->shopper($request) !== null) {
            $response = $this->redirect('/shop');

            if ($this->freshShopSession !== null) {
                $response->headers->setCookie($this->sessions->cookie($this->freshShopSession, $request));
            }

            return $response;
        }

        $welcome = $this->shop->welcome();

        return $this->page($request, 'shop/login.html.twig', [
            'welcome_title' => $welcome['title'],
            'welcome_message' => $welcome['message'],
            'prefillPhone' => (string) $request->cookies->get(self::PHONE_COOKIE, ''),
            'openSignup' => $this->shop->openSignup(),
        ], 'shop_login');
    }

    #[Route('/shop/product/{id}', name: 'shop_product', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function productPage(Request $request, int $id): Response
    {
        if (!$this->shop->enabled()) {
            return $this->unavailable($request);
        }

        $shopper = $this->shopper($request);
        $customerId = $shopper !== null ? (int) $shopper['id'] : null;
        $row = $this->shop->productDetail($id, $customerId);

        if ($row === null) {
            throw new NotFoundHttpException('Product not found.');
        }

        $locale = $this->session->locale($request);
        $priceVisible = $this->shop->showPrices() || $shopper !== null;
        $item = $this->catalogItem($row, $locale, $priceVisible);

        return $this->page($request, 'shop/product.html.twig', [
            'product' => $item,
            'priceVisible' => $priceVisible,
            'discount' => $this->shop->discountPercent(),
            'related' => array_map(
                fn (array $r): array => $this->catalogItem($r, $locale, $priceVisible),
                $this->shop->related((int) $row['category'], $id, 8, $customerId)
            ),
            'currency' => $this->shop->currency(),
            'showImages' => $this->shop->showImages(),
            'uploadUrl' => '/assets/upload/products/',
        ], 'shop_product');
    }

    #[Route('/shop/order/{id}', name: 'shop_order', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[Route('/shop/order', name: 'shop_order_query', methods: ['GET'])]
    public function order(Request $request, ?int $id = null): Response
    {
        if (!$this->shop->enabled()) {
            return $this->unavailable($request);
        }

        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return $this->redirect('/shop');
        }

        $orderId = (int) ($id ?? $request->query->get('id', 0));
        $order = $orderId > 0 ? $this->shop->getOrder($orderId) : null;

        if ($order === null || (int) $order['customer_id'] !== (int) $shopper['id']) {
            throw new NotFoundHttpException('Order not found.');
        }

        $live = $this->liveState($order);
        $live['labels'] = array_map(
            fn (string $key): string => $this->translator->t($key, $this->session->locale($request)),
            $this->trackSteps($order)
        );

        return $this->page($request, 'shop/order.html.twig', [
            'order' => $order,
            'steps' => $this->trackSteps($order),
            'trackCurrent' => $this->trackCurrent($order),
            'live' => $live,
            'showPay' => (string) ($order['payment_mode'] ?? '') === 'bank_transfer'
                && \in_array((string) ($order['payment_status'] ?? ''), ['pending_confirmation', 'unpaid', 'declined'], true),
            'currency' => $this->shop->currency(),
            'bank' => $this->shop->bank(),
            'hasBank' => $this->shop->hasBank(),
            'whatsapp' => $this->shop->whatsapp(),
            'statusLabel' => $this->statusLabel($order),
            'statusClass' => $this->statusTone((string) ($order['status'] ?? '')),
            'paymentClass' => $this->paymentTone((string) ($order['payment_status'] ?? '')),
            'fulfillmentLabel' => $this->keyLabel('shop_ful_', (string) $order['fulfillment']),
            'modeLabel' => $this->keyLabel('shop_mode_', (string) $order['payment_mode']),
            'paymentStatusLabel' => $this->keyLabel('shop_pay_', (string) $order['payment_status']),
        ], 'shop_order');
    }

    /**
     * My account: what I owe (or the credit the shop holds for me), the recent
     * ledger movements, and the way to pay something off from the phone.
     */
    #[Route('/shop/account', name: 'shop_account', methods: ['GET'])]
    public function account(Request $request): Response
    {
        if (!$this->shop->enabled()) {
            return $this->unavailable($request);
        }

        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return $this->redirect('/shop/login');
        }

        $customerId = (int) $shopper['id'];
        $locale = $this->session->locale($request);
        $balance = $this->shop->outstanding($customerId);

        $deposits = array_map(function (array $row) use ($locale): array {
            $row['status_label'] = $this->depositLabel('shop_deposit_', (string) $row['status'], $locale);
            $row['status_class'] = match ((string) $row['status']) {
                'approved' => 'bg-emerald-100 text-emerald-800',
                'rejected' => 'bg-red-100 text-red-700',
                default => 'bg-amber-100 text-amber-800',
            };
            $row['method_label'] = $this->depositLabel('shop_deposit_method_', (string) $row['method'], $locale);

            return $row;
        }, $this->deposits->forCustomer($customerId, 10));

        return $this->page($request, 'shop/account.html.twig', [
            'balance' => $balance,
            'ledger' => $this->deposits->ledgerEntries($customerId, 12),
            'deposits' => $deposits,
            'currency' => $this->shop->currency(),
            'bank' => $this->shop->bank(),
            'hasBank' => $this->shop->hasBank(),
            'whatsapp' => $this->shop->whatsapp(),
        ], 'shop_account');
    }

    /**
     * Statement of account — the customer's own bank-style journal: every debit
     * (goods taken on credit) and every credit (a payment the shop confirmed),
     * each with the balance left after it, so it is plain how a payment came off
     * what was owed.
     *
     * The journal itself is `CustomerStatementRepository::statementRange()`, the
     * same arithmetic as the back-office statement — the storefront never derives
     * a balance of its own.
     */
    #[Route('/shop/statement', name: 'shop_statement', methods: ['GET'])]
    public function statementPage(Request $request): Response
    {
        if (!$this->shop->enabled()) {
            return $this->unavailable($request);
        }

        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return $this->redirect('/shop/login');
        }

        [$from, $to] = $this->statementRangeInput($request);
        $locale = $this->session->locale($request);
        $describe = fn (array $row): string => $this->describeMovement($row, $locale);

        return $this->page($request, 'shop/statement.html.twig', [
            'customer' => $shopper,
            'from' => $from ?? '',
            'to' => $to ?? '',
            'range' => $this->statement->statementRange((int) $shopper['id'], $from, $to, $describe),
            'downloadUrl' => $this->statementQuery('/shop/statement.csv', $from, $to),
            'currency' => $this->shop->currency(),
        ], 'shop_statement');
    }

    /**
     * The same statement as a spreadsheet file — the copy a customer keeps or
     * forwards to whoever needs it. Same rows, same running balance.
     */
    #[Route('/shop/statement.csv', name: 'shop_statement_csv', methods: ['GET'])]
    public function statementCsv(Request $request): Response
    {
        if (!$this->shop->enabled()) {
            return $this->unavailable($request);
        }

        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return $this->redirect('/shop/login');
        }

        $locale = $this->session->locale($request);
        $describe = fn (array $row): string => $this->describeMovement($row, $locale);
        [$from, $to] = $this->statementRangeInput($request);
        $range = $this->statement->statementRange((int) $shopper['id'], $from, $to, $describe);

        $handle = fopen('php://temp', 'r+');

        // Excel reads a UTF-8 file only when it starts with the byte-order mark.
        fwrite($handle, "\xEF\xBB\xBF");

        fputcsv($handle, [
            $this->translator->t('shop_statement_date', $locale),
            $this->translator->t('shop_statement_desc', $locale),
            $this->translator->t('shop_statement_debit', $locale),
            $this->translator->t('shop_statement_credit', $locale),
            $this->translator->t('shop_statement_balance', $locale),
        ]);

        fputcsv($handle, [
            '',
            $this->translator->t('shop_statement_opening', $locale),
            '',
            '',
            number_format((float) $range['opening'], 2, '.', ''),
        ]);

        foreach ($range['rows'] as $row) {
            $isDebit = (string) $row['type'] === 'debit';

            fputcsv($handle, [
                substr((string) $row['datetime'], 0, 16),
                (string) $row['desc'],
                $isDebit ? number_format((float) $row['amount'], 2, '.', '') : '',
                $isDebit ? '' : number_format((float) $row['amount'], 2, '.', ''),
                number_format((float) $row['balance'], 2, '.', ''),
            ]);
        }

        fputcsv($handle, [
            '',
            $this->translator->t('shop_statement_totals', $locale),
            number_format((float) $range['debit'], 2, '.', ''),
            number_format((float) $range['credit'], 2, '.', ''),
            '',
        ]);

        fputcsv($handle, [
            '',
            $this->translator->t('shop_statement_closing', $locale),
            '',
            '',
            number_format((float) $range['closing'], 2, '.', ''),
        ]);

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        $name = 'statement-' . date('Y-m-d') . '.csv';
        $response = new Response($csv);
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $name . '"');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /* -------------------------------------------------------------- statement helpers */

    /**
     * The date filter the customer typed. Both ends are optional, must be a real
     * `Y-m-d` date, and a reversed pair is put back in order rather than refused.
     *
     * @return array{0:?string,1:?string}
     */
    private function statementRangeInput(Request $request): array
    {
        $from = $this->day((string) $request->query->get('from', ''));
        $to = $this->day((string) $request->query->get('to', ''));

        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    private function day(string $value): ?string
    {
        $value = trim(strip_tags($value));

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    private function statementQuery(string $path, ?string $from, ?string $to): string
    {
        $query = array_filter(['from' => $from, 'to' => $to], static fn (?string $v): bool => $v !== null);

        return $query === [] ? $path : $path . '?' . http_build_query($query);
    }

    /**
     * How one statement line reads on the storefront, in the shopper's language.
     * The back office prints the same rows with its own wording.
     *
     * @param array<string,mixed> $row
     */
    private function describeMovement(array $row, string $locale): string
    {
        $kind = (string) ($row['kind'] ?? '');
        $ref = trim((string) ($row['ref'] ?? ''));
        $method = trim((string) ($row['method'] ?? ''));

        if ($kind === 'sale') {
            return $this->translator->t('shop_ledger_debit', $locale) . ($ref !== '' ? ' #' . $ref : '');
        }

        if ($kind === 'payment') {
            return $this->translator->t('shop_ledger_credit', $locale)
                . ($method !== '' ? ' · ' . $method : '')
                . ($ref !== '' ? ' · ' . $ref : '');
        }

        if ($kind === 'sale' || $kind === 'deposit_used') {
            return $this->translator->t('shop_ledger_debit', $locale)
                . ($ref !== '' ? ' · ' . $ref : '');
        }

        return $this->translator->t('shop_statement_carry', $locale);
    }

    /**
     * Ask to pay something off the balance. Nothing is credited here — the shop
     * confirms the money on the deposits screen and that writes the ledger row.
     */
    #[Route('/shop/deposit', name: 'shop_deposit', methods: ['POST'])]
    #[Route('/api/shop/deposit', name: 'api_shop_deposit', methods: ['POST'])]
    public function deposit(Request $request): JsonResponse
    {
        $locale = $this->session->locale($request);
        $this->csrf->assert($request);

        if (!$this->shop->enabled()) {
            return Json::fail($this->translator->t('shop_msg_store_unavailable', $locale));
        }

        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return Json::fail($this->translator->t('shop_msg_login_first', $locale), [], Json::UNAUTHENTICATED);
        }

        $amount = round((float) $this->input($request, 'amount', 0), 2);

        if ($amount <= 0) {
            return Json::fail($this->translator->t('shop_msg_deposit_amount', $locale));
        }

        if ($amount > 100000000) {
            return Json::fail($this->translator->t('shop_msg_deposit_amount', $locale));
        }

        $method = trim(strip_tags((string) $this->input($request, 'method', 'bank_transfer')));

        if (!\in_array($method, ShopDepositRepository::METHODS, true)) {
            $method = 'bank_transfer';
        }

        $note = trim(strip_tags((string) $this->input($request, 'note', '')));
        $customerId = (int) $shopper['id'];

        if ($this->deposits->pendingCount($customerId) >= 5) {
            return Json::fail($this->translator->t('shop_msg_deposit_pending', $locale));
        }

        try {
            $id = $this->deposits->create($customerId, $amount, $method, $note);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('shop_msg_deposit_failed', $locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            ['id' => $id, 'amount' => $amount, 'method' => $method],
            $this->translator->t('shop_msg_deposit_sent', $locale),
            [],
            '/shop/account'
        );
    }

    /* --------------------------------------------------------------------- pwa */

    /**
     * The shop's own web-app manifest — named after the business, coloured with
     * its accent, scoped to /shop so an installed icon opens the storefront.
     */
    #[Route('/shop/manifest.webmanifest', name: 'shop_manifest', methods: ['GET'])]
    public function manifest(Request $request): Response
    {
        $setting = $this->setting->row();
        $name = (string) ($setting['site_name'] ?? $this->tenant->tenant()->name);
        $accent = $this->theme->tokens((string) ($setting['primary_color'] ?? ''))['accent'];

        $manifest = [
            'id' => '/shop',
            'name' => $name,
            'short_name' => mb_substr($name, 0, 12),
            'description' => $this->translator->t('online_store', $this->session->locale($request)),
            'start_url' => '/shop?source=pwa',
            'scope' => '/shop',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#ffffff',
            'theme_color' => $accent,
            'icons' => [
                ['src' => '/assets/img/logo/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/assets/img/logo/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/assets/img/logo/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ];

        $response = new JsonResponse($manifest);
        $response->headers->set('Content-Type', 'application/manifest+json; charset=utf-8');
        $response->headers->set('Cache-Control', 'public, max-age=3600');

        return $response;
    }

    /**
     * The storefront service worker. Served from /shop so its scope is the shop
     * only — it never sees (or caches) a back-office URL.
     */
    #[Route('/shop/sw.js', name: 'shop_sw', methods: ['GET'])]
    public function serviceWorker(Request $request): Response
    {
        $response = $this->render('shop/sw.js.twig', [
            'sw_version' => $this->version('js/pages/shop.js'),
            'precache' => [
                '/shop/offline',
                '/assets/css/app.css?v=' . $this->version('css/app.css'),
                '/assets/js/pages/shop.js?v=' . $this->version('js/pages/shop.js'),
                '/assets/img/logo/icon-192.png',
            ],
        ]);

        $response->headers->set('Content-Type', 'application/javascript; charset=utf-8');
        $response->headers->set('Cache-Control', 'no-cache');
        $response->headers->set('Service-Worker-Allowed', '/shop');

        return $response;
    }

    /** What the service worker shows when the phone has no connection. */
    #[Route('/shop/offline', name: 'shop_offline', methods: ['GET'])]
    public function offline(Request $request): Response
    {
        $locale = $this->session->locale($request);
        $strings = $this->translator->slice(self::STRINGS, $locale);

        return $this->render('shop/offline.html.twig', [
            'locale' => $locale,
            'dir' => $locale === 'arabic' ? 'rtl' : 'ltr',
            'brand' => $this->brand,
            'site_name' => (string) ($this->setting->row()['site_name'] ?? $this->tenant->tenant()->name),
            'strings' => $strings,
            'themeVars' => $this->theme->cssVars((string) ($this->setting->get('primary_color', '') ?? '')),
            'css_ver' => $this->version('css/app.css'),
        ]);
    }

    /**
     * Live order state: the storefront asks every few seconds (and on screen
     * focus) so a shopper sees the track tick over without reloading.
     */
    #[Route('/shop/order_state_json', name: 'shop_order_state', methods: ['GET'])]
    #[Route('/api/shop/orders/state', name: 'api_shop_order_state', methods: ['GET'])]
    public function orderState(Request $request): JsonResponse
    {
        $locale = $this->session->locale($request);
        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return Json::fail($this->translator->t('shop_msg_not_logged_in', $locale), [], Json::UNAUTHENTICATED);
        }

        $customerId = (int) $shopper['id'];
        $wanted = (int) $request->query->get('id', 0);
        $rows = [];

        if ($wanted > 0) {
            // The order page watches ONE order: one indexed row, nothing else.
            $order = $this->shop->orderState($wanted);

            if ($order === null || (int) $order['customer_id'] !== $customerId) {
                return Json::fail($this->translator->t('shop_msg_invalid_order', $locale), [], Json::NOT_FOUND);
            }

            return Json::ok(['orders' => [$this->liveState($order)], 'unread' => 0], 'ok');
        }

        foreach ($this->shop->customerOrders($customerId, 20) as $order) {
            $rows[] = $this->liveState($order);
        }

        return Json::ok([
            'orders' => $rows,
            'unread' => $this->shop->unreadNotificationCount($customerId),
        ], 'ok');
    }

    /* ----------------------------------------------------------------------- auth */

    #[Route('/shop/check_phone', name: 'shop_check_phone', methods: ['POST'])]
    public function checkPhone(Request $request): JsonResponse
    {
        $locale = $this->session->locale($request);
        $this->csrf->assert($request);

        $mobile = trim(strip_tags((string) $this->input($request, 'mobile')));

        if ($mobile === '') {
            return Json::fail($this->translator->t('shop_msg_phone_required', $locale));
        }

        $customer = $this->shop->customerByMobile($mobile);

        $status = 'request';

        if ($customer !== null
            && (string) ($customer['shop_access_status'] ?? '') === 'active'
            && !empty($customer['shop_password_hash'])) {
            $status = 'pin';
        } elseif ($customer === null && $this->shop->openSignup()) {
            // Nothing to wait for: the customer creates the account on the spot.
            $status = 'new';
        }

        return Json::ok(
            ['status' => $status, 'open_signup' => $this->shop->openSignup()],
            $this->translator->t('shop_msg_ok', $locale)
        );
    }

    /**
     * Frictionless first order: a new customer types their phone and name, the
     * account is created ACTIVE on the spot with a 4-digit PIN (shown once, for
     * signing in on another device), and they land back on the shop signed in.
     */
    #[Route('/shop/quick_signup', name: 'shop_quick_signup', methods: ['POST'])]
    public function quickSignup(Request $request): JsonResponse
    {
        $locale = $this->session->locale($request);
        $this->csrf->assert($request);

        if (!$this->shop->enabled()) {
            return Json::fail($this->translator->t('shop_msg_store_unavailable', $locale));
        }

        if (!$this->shop->openSignup()) {
            return Json::fail($this->translator->t('shop_msg_signup_closed', $locale));
        }

        $fullname = trim(strip_tags((string) $this->input($request, 'fullname')));
        $mobile = trim(strip_tags((string) $this->input($request, 'mobile')));

        if ($fullname === '') {
            return Json::fail($this->translator->t('shop_msg_name_required', $locale));
        }

        if ($mobile === '') {
            return Json::fail($this->translator->t('shop_msg_phone_required', $locale));
        }

        $normalized = ShopAccess::normalizePhone($mobile);

        if ($normalized === '') {
            return Json::fail($this->translator->t('shop_msg_phone_invalid', $locale));
        }

        if ($this->shop->customerByMobile($mobile) !== null) {
            return Json::fail($this->translator->t('shop_msg_phone_taken', $locale));
        }

        $pin = (string) random_int(1000, 9999);
        $customer = $this->shop->registerCustomer($fullname, $mobile, $pin);

        $sessionId = $this->sessions->setShopCustomer($request, [
            'id' => $customer['id'],
            'fullname' => $customer['fullname'],
            'mobile' => $customer['mobile'],
        ]);

        $response = Json::ok(
            ['pin' => $customer['pin'], 'customer_id' => $customer['id']],
            $this->translator->t('shop_msg_account_ready', $locale),
            [],
            '/shop?joined=1&pin=' . rawurlencode((string) $customer['pin'])
        );
        $response->headers->setCookie($this->sessions->cookie($sessionId, $request));
        $this->attachRemember($response, $request, $customer, true);

        return $response;
    }

    #[Route('/shop/attempt_login', name: 'shop_attempt_login', methods: ['POST'])]
    public function attemptLogin(Request $request): JsonResponse
    {
        $locale = $this->session->locale($request);
        $this->csrf->assert($request);

        if (!$this->shop->enabled()) {
            return Json::fail($this->translator->t('shop_msg_store_unavailable', $locale));
        }

        $mobile = trim(strip_tags((string) $this->input($request, 'mobile')));
        $pin = (string) $this->input($request, 'pin');

        if ($mobile === '') {
            return Json::fail($this->translator->t('shop_msg_phone_required', $locale));
        }

        if ($pin === '') {
            return Json::fail($this->translator->t('shop_msg_pin_required', $locale));
        }

        $normalized = ShopAccess::normalizePhone($mobile);

        if ($normalized === '') {
            return Json::fail($this->translator->t('shop_msg_phone_invalid', $locale));
        }

        if ($this->shop->recentFailedAttempts($normalized) >= 5) {
            return Json::fail($this->translator->t('shop_msg_too_many', $locale));
        }

        $customer = $this->shop->customerByMobile($mobile);
        $ip = (string) ($request->getClientIp() ?? '');

        if ($customer === null) {
            $this->shop->recordAttempt($normalized, $ip);

            return Json::fail($this->translator->t('shop_msg_not_registered', $locale));
        }

        $status = (string) ($customer['shop_access_status'] ?? '');

        if ($status === 'none' || $status === '') {
            $this->shop->recordAttempt($normalized, $ip);

            return Json::fail($this->translator->t('shop_msg_not_activated', $locale));
        }

        if ($status === 'disabled') {
            $this->shop->recordAttempt($normalized, $ip);

            return Json::fail($this->translator->t('shop_msg_disabled', $locale));
        }

        $hash = (string) ($customer['shop_password_hash'] ?? '');

        if ($hash === '' || !ShopAccess::verifyPin($pin, $hash)) {
            $this->shop->recordAttempt($normalized, $ip);

            return Json::fail($this->translator->t('shop_msg_wrong_pin', $locale));
        }

        $this->shop->clearAttempts($normalized);

        $sessionId = $this->sessions->setShopCustomer($request, [
            'id' => (int) $customer['id'],
            'fullname' => (string) $customer['fullname'],
            'mobile' => (string) ($customer['mobile'] ?? ''),
        ]);

        $response = Json::ok(
            ['must_change_password' => (string) ($customer['shop_password_is_temp'] ?? '0') === '1'],
            $this->translator->t('shop_msg_welcome_back', $locale),
            [],
            '/shop'
        );
        $response->headers->setCookie($this->sessions->cookie($sessionId, $request));
        $this->attachRemember(
            $response,
            $request,
            [
                'id' => (int) $customer['id'],
                'fullname' => (string) $customer['fullname'],
                'mobile' => (string) ($customer['mobile'] ?? ''),
            ],
            (string) $this->input($request, 'remember', '1') !== '0'
        );

        return $response;
    }

    #[Route('/shop/request_access', name: 'shop_request_access', methods: ['POST'])]
    public function requestAccess(Request $request): JsonResponse
    {
        $locale = $this->session->locale($request);
        $this->csrf->assert($request);

        if (!$this->shop->enabled()) {
            return Json::fail($this->translator->t('shop_msg_store_unavailable', $locale));
        }

        $fullname = trim(strip_tags((string) $this->input($request, 'fullname')));
        $mobile = trim(strip_tags((string) $this->input($request, 'mobile')));

        if ($fullname === '') {
            return Json::fail($this->translator->t('shop_msg_name_required', $locale));
        }

        if ($mobile === '') {
            return Json::fail($this->translator->t('shop_msg_phone_required', $locale));
        }

        $normalized = ShopAccess::normalizePhone($mobile);

        if ($normalized === '') {
            return Json::fail($this->translator->t('shop_msg_phone_invalid', $locale));
        }

        if ($this->shop->pendingRequestExists($normalized)) {
            return Json::fail($this->translator->t('shop_msg_request_pending', $locale));
        }

        $this->shop->createAccessRequest($fullname, $mobile, $normalized);

        return Json::ok(null, $this->translator->t('shop_msg_request_received', $locale));
    }

    #[Route('/shop/change_password', name: 'shop_change_password', methods: ['POST'])]
    public function changePassword(Request $request): JsonResponse
    {
        $locale = $this->session->locale($request);
        $this->csrf->assert($request);

        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return Json::fail($this->translator->t('shop_msg_login_first', $locale), [], Json::UNAUTHENTICATED);
        }

        $pin = (string) $this->input($request, 'pin');
        $pin2 = (string) $this->input($request, 'pin2');

        if ($pin === '') {
            return Json::fail($this->translator->t('shop_msg_new_pin_required', $locale));
        }

        if (\strlen($pin) < 4) {
            return Json::fail($this->translator->t('shop_msg_pin_short', $locale));
        }

        if ($pin !== $pin2) {
            return Json::fail($this->translator->t('shop_msg_pin_mismatch', $locale));
        }

        $this->shop->updatePin((int) $shopper['id'], $pin);

        return Json::ok(null, $this->translator->t('shop_msg_pin_updated', $locale), [], '/shop');
    }

    #[Route('/shop/logout', name: 'shop_logout', methods: ['GET'])]
    public function logout(Request $request): Response
    {
        $this->sessions->clearShopCustomer($request);

        $response = $this->redirect('/shop');

        // Forget the device, keep the phone hint so signing back in is one field.
        $response->headers->clearCookie(self::REMEMBER_COOKIE, '/');

        return $response;
    }

    /* ------------------------------------------------------------------ storefront */

    #[Route('/shop/catalog_json', name: 'shop_catalog_json', methods: ['POST', 'GET'])]
    #[Route('/api/shop/catalog', name: 'api_shop_catalog', methods: ['GET', 'POST'])]
    public function catalog(Request $request): JsonResponse
    {
        $locale = $this->session->locale($request);

        if (!$this->shop->enabled()) {
            return Json::fail($this->translator->t('shop_msg_store_unavailable', $locale));
        }

        $search = trim(strip_tags((string) $this->input($request, 'search')));
        $category = (int) $this->input($request, 'category', 0);
        $offset = max(0, (int) $this->input($request, 'offset', 0));
        $limit = (int) $this->input($request, 'limit', 0);

        if ($limit <= 0) {
            $limit = 60;
        }

        $shopper = $this->shopper($request);
        $customerId = $shopper !== null ? (int) $shopper['id'] : null;

        $rows = $this->shop->catalog($search, $category, $limit, $offset, $customerId);
        $total = $this->shop->catalogCount($search, $category);

        $items = array_map(
            fn (array $row): array => $this->catalogItem($row, $locale, $this->shop->showPrices() || $customerId !== null),
            $rows
        );

        return Json::ok(['items' => $items, 'total' => $total], $this->translator->t('shop_msg_ok', $locale));
    }

    #[Route('/shop/checkout', name: 'shop_checkout', methods: ['POST'])]
    #[Route('/api/shop/checkout', name: 'api_shop_checkout', methods: ['POST'])]
    public function checkout(Request $request): JsonResponse
    {
        $locale = $this->session->locale($request);
        $this->csrf->assert($request);

        if (!$this->shop->enabled()) {
            return Json::fail($this->translator->t('shop_msg_store_unavailable', $locale));
        }

        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return Json::fail($this->translator->t('shop_msg_login_first', $locale), [], Json::UNAUTHENTICATED);
        }

        $items = $this->input($request, 'items', []);
        $fulfillment = (string) $this->input($request, 'fulfillment', '');
        $address = strip_tags((string) $this->input($request, 'delivery_address', ''));
        $city = strip_tags((string) $this->input($request, 'delivery_city', ''));
        $paymentMode = (string) $this->input($request, 'payment_mode', '');

        if (!\is_array($items) || $items === []) {
            return Json::fail($this->translator->t('shop_msg_cart_empty', $locale));
        }

        if ($fulfillment === 'delivery' && (trim($address) === '' || trim($city) === '')) {
            return Json::fail($this->translator->t('shop_msg_delivery_required', $locale));
        }

        $result = $this->shop->createOrder(
            (int) $shopper['id'],
            $items,
            $fulfillment === 'delivery' ? 'delivery' : 'pickup',
            $address,
            $city,
            $paymentMode === 'bank_transfer' ? 'bank_transfer' : 'cod'
        );

        if (!$result['success']) {
            // `blocked` travels in `errors`, which is the part of the envelope the
            // browser can read back off the refusal (ApiError.errors).
            $errors = isset($result['data']['blocked']) ? ['blocked' => (string) json_encode($result['data']['blocked'])] : [];

            return Json::fail(
                $this->translator->t((string) $result['message'], $locale),
                $errors,
                Json::BAD_REQUEST
            );
        }

        return Json::ok(
            ['order_id' => $result['order_id'], 'order_number' => $result['order_number']],
            $this->translator->t((string) $result['message'], $locale),
            [],
            '/shop/order/' . $result['order_id']
        );
    }

    #[Route('/shop/my_orders', name: 'shop_my_orders', methods: ['GET', 'POST'])]
    #[Route('/api/shop/orders', name: 'api_shop_orders', methods: ['GET'])]
    public function myOrders(Request $request): Response
    {
        $locale = $this->session->locale($request);
        $shopper = $this->shopper($request);
        $wantsJson = $request->isXmlHttpRequest()
            || str_contains((string) $request->headers->get('Accept', ''), 'application/json')
            || $request->getPathInfo() === '/api/shop/orders';

        if (!$wantsJson) {
            // A browser visit to the URL gets the list as a page; the shop
            // script (and the legacy AJAX caller) still gets the JSON.
            if (!$this->shop->enabled()) {
                return $this->unavailable($request);
            }

            $orders = $shopper !== null ? $this->shop->customerOrders((int) $shopper['id']) : [];

            foreach ($orders as &$order) {
                $order['status_label'] = $this->statusLabel($order);
                $order['status_class'] = $this->statusTone((string) ($order['status'] ?? ''));
                $order['fulfillment_label'] = $this->keyLabel('shop_ful_', (string) $order['fulfillment']);
                $order['mode_label'] = $this->keyLabel('shop_mode_', (string) $order['payment_mode']);
            }
            unset($order);

            return $this->page($request, 'shop/orders.html.twig', ['orders' => $orders], 'shop_my_orders');
        }

        if ($shopper === null) {
            return Json::fail($this->translator->t('shop_msg_login_first', $locale), [], Json::UNAUTHENTICATED);
        }

        $orders = $this->shop->customerOrders((int) $shopper['id']);

        return Json::ok(['orders' => $orders], $this->translator->t('shop_msg_ok', $locale));
    }

    #[Route('/shop/upload_proof', name: 'shop_upload_proof', methods: ['POST'])]
    #[Route('/api/shop/orders/{id}/proof', name: 'api_shop_order_proof', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function uploadProof(Request $request, ?int $id = null): JsonResponse
    {
        $locale = $this->session->locale($request);
        $this->csrf->assert($request);

        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return Json::fail($this->translator->t('shop_msg_login_first', $locale), [], Json::UNAUTHENTICATED);
        }

        $orderId = (int) ($id ?? $this->input($request, 'order_id', 0));

        if ($orderId <= 0) {
            return Json::fail($this->translator->t('shop_msg_invalid_order', $locale));
        }

        $file = $request->files->get('proof');

        if ($file === null) {
            return Json::fail($this->translator->t('shop_msg_proof_missing', $locale));
        }

        $ext = strtolower((string) $file->getClientOriginalExtension());

        if (!\in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return Json::fail($this->translator->t('shop_msg_proof_type', $locale));
        }

        if ((int) $file->getSize() > self::MAX_PROOF_BYTES) {
            return Json::fail($this->translator->t('shop_msg_proof_size', $locale));
        }

        $order = $this->shop->getOrder($orderId);

        if ($order === null || (int) $order['customer_id'] !== (int) $shopper['id']) {
            return Json::fail($this->translator->t('shop_msg_order_missing', $locale), [], Json::NOT_FOUND);
        }

        $dir = rtrim($this->projectDir, '/') . '/public/assets/upload/shop_payments/' . $this->tenant->key();

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return Json::fail($this->translator->t('shop_msg_proof_save', $locale), [], Json::SERVER_ERROR);
        }

        $fileName = 'proof_' . $orderId . '_' . time() . '.' . $ext;

        try {
            $file->move($dir, $fileName);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('shop_msg_proof_save', $locale), [], Json::SERVER_ERROR);
        }

        $result = $this->shop->saveProof($orderId, (int) $shopper['id'], $fileName);

        if (!$result['success']) {
            return Json::fail($this->translator->t((string) $result['message'], $locale));
        }

        return Json::ok(null, $this->translator->t((string) $result['message'], $locale));
    }

    #[Route('/shop/mark_proof_sent', name: 'shop_mark_proof_sent', methods: ['POST'])]
    #[Route('/api/shop/orders/{id}/proof_sent', name: 'api_shop_order_proof_sent', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function markProofSent(Request $request, ?int $id = null): JsonResponse
    {
        $locale = $this->session->locale($request);
        $this->csrf->assert($request);

        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return Json::fail($this->translator->t('shop_msg_login_first', $locale), [], Json::UNAUTHENTICATED);
        }

        $orderId = (int) ($id ?? $this->input($request, 'order_id', 0));

        if ($orderId <= 0) {
            return Json::fail($this->translator->t('shop_msg_invalid_order', $locale));
        }

        $result = $this->shop->markProofSent($orderId, (int) $shopper['id']);

        if (!$result['success']) {
            return Json::fail($this->translator->t((string) $result['message'], $locale));
        }

        return Json::ok(null, $this->translator->t((string) $result['message'], $locale));
    }

    #[Route('/shop/order_updates_json', name: 'shop_order_updates', methods: ['GET'])]
    #[Route('/api/shop/orders/updates', name: 'api_shop_order_updates', methods: ['GET'])]
    public function orderUpdates(Request $request): JsonResponse
    {
        $locale = $this->session->locale($request);
        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return Json::fail($this->translator->t('shop_msg_not_logged_in', $locale), [], Json::UNAUTHENTICATED);
        }

        $rows = [];

        foreach ($this->shop->customerOrders((int) $shopper['id'], 20) as $order) {
            $rows[] = [
                'id' => (int) $order['id'],
                'order_number' => (string) $order['order_number'],
                'status' => (string) $order['status'],
                'payment_status' => (string) $order['payment_status'],
                'updated_datetime' => (string) ($order['updated_datetime'] ?? $order['created_datetime']),
            ];
        }

        return Json::ok(['orders' => $rows], 'ok');
    }

    #[Route('/shop/notifications_json', name: 'shop_notifications', methods: ['GET'])]
    #[Route('/api/shop/notifications', name: 'api_shop_notifications', methods: ['GET'])]
    public function notifications(Request $request): JsonResponse
    {
        $locale = $this->session->locale($request);
        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return Json::fail($this->translator->t('shop_msg_not_logged_in', $locale), [], Json::UNAUTHENTICATED);
        }

        $unread = 0;
        $list = [];

        foreach ($this->shop->notifications((int) $shopper['id'], 30) as $n) {
            $read = !empty($n['read_at']);

            if (!$read) {
                $unread++;
            }

            $list[] = [
                'id' => (int) $n['id'],
                'order_id' => (int) $n['order_id'],
                'message' => (string) $n['message'],
                'stage' => (string) $n['stage'],
                'created_datetime' => (string) $n['created_datetime'],
                'read' => $read,
            ];
        }

        return Json::ok(['notifications' => $list, 'unread' => $unread], 'ok');
    }

    #[Route('/shop/mark_notifications_read', name: 'shop_notifications_read', methods: ['POST'])]
    #[Route('/api/shop/notifications/read', name: 'api_shop_notifications_read', methods: ['POST'])]
    public function markNotificationsRead(Request $request): JsonResponse
    {
        $locale = $this->session->locale($request);
        $this->csrf->assert($request);

        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return Json::fail($this->translator->t('shop_msg_not_logged_in', $locale), [], Json::UNAUTHENTICATED);
        }

        $this->shop->markNotificationsRead((int) $shopper['id']);

        return Json::ok(null, 'ok');
    }

    #[Route('/shop/mark_notification_read', name: 'shop_notification_read', methods: ['POST'])]
    #[Route('/api/shop/notifications/{id}/read', name: 'api_shop_notification_read', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function markNotificationRead(Request $request, ?int $id = null): JsonResponse
    {
        $locale = $this->session->locale($request);
        $this->csrf->assert($request);

        $shopper = $this->shopper($request);

        if ($shopper === null) {
            return Json::fail($this->translator->t('shop_msg_not_logged_in', $locale), [], Json::UNAUTHENTICATED);
        }

        $notificationId = (int) ($id ?? $this->input($request, 'notification_id', 0));

        if ($notificationId <= 0) {
            return Json::fail($this->translator->t('shop_msg_invalid_notification', $locale));
        }

        $this->shop->markNotificationRead((int) $shopper['id'], $notificationId);

        return Json::ok(null, 'ok');
    }

    /* -------------------------------------------------------------------- helpers */

    private function homePage(Request $request): Response
    {
        $shopper = $this->shopper($request);
        $currency = $this->shop->currency();

        return $this->page($request, 'shop/home.html.twig', [
            'categories' => $this->shop->categories(),
            'outstanding' => $shopper !== null ? $this->shop->outstanding((int) $shopper['id']) : 0.0,
            'recent' => $shopper !== null ? $this->shop->recentPurchases((int) $shopper['id'], 5) : [],
            'currency' => $currency,
            'showImages' => $this->shop->showImages(),
            // A visitor is only shown prices when the owner left them on.
            'priceVisible' => $this->shop->showPrices() || $shopper !== null,
            'discount' => $this->shop->discountPercent(),
            // One-time notice after an instant signup: the PIN for other devices.
            'joined' => (string) $request->query->get('joined', '') === '1',
            'joinedPin' => preg_replace('/\D+/', '', (string) $request->query->get('pin', '')),
            'uploadUrl' => '/assets/upload/products/',
            'bank' => $this->shop->bank(),
            'hasBank' => $this->shop->hasBank(),
            'mustChangePassword' => $shopper !== null && (string) ($shopper['shop_password_is_temp'] ?? '0') === '1',
        ], 'shop_home');
    }

    /**
     * One screen, the shared chrome and the payload the Alpine script reads.
     *
     * @param array<string,mixed> $vars
     */
    private function page(Request $request, string $template, array $vars, string $title): Response
    {
        $locale = $this->session->locale($request);
        $setting = $this->setting->row();
        $token = $this->csrf->token($request);
        $shopper = $this->shopper($request);
        $strings = $this->translator->slice(self::STRINGS, $locale);

        $app = [
            'brand' => $this->brand,
            'locale' => $locale,
            'csrf' => $token,
            'currency' => $this->shop->currency(),
            'strings' => $strings,
            'shop' => [
                'isLoggedIn' => $shopper !== null,
                'customerName' => $shopper !== null ? (string) $shopper['fullname'] : '',
                'customerMobile' => $shopper !== null ? (string) ($shopper['mobile'] ?? '') : '',
                'mustChangePin' => $shopper !== null && (string) ($shopper['shop_password_is_temp'] ?? '0') === '1',
                'showImages' => $this->shop->showImages(),
                'openSignup' => $this->shop->openSignup(),
                // A visitor only sees prices when the owner allows it; a
                // signed-in customer always sees the price of what they order.
                'showPrices' => $this->shop->showPrices() || $shopper !== null,
                'discount' => $this->shop->discountPercent(),
            ],
        ];

        $response = $this->render($template, $vars + [
            'brand' => $this->brand,
            'title' => $title,
            'site_name' => (string) ($setting['site_name'] ?? $this->tenant->tenant()->name),
            'locale' => $locale,
            'dir' => $locale === 'arabic' ? 'rtl' : 'ltr',
            'themeVars' => $this->theme->cssVars((string) ($setting['primary_color'] ?? '')),
            'css_ver' => $this->version('css/app.css'),
            'api_ver' => $this->version('js/api.js'),
            'js_ver' => $this->version('js/pages/shop.js'),
            'alpine_ver' => $this->version('js/alpine.min.js'),
            'csrf' => $token,
            'strings' => $strings,
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'shopper' => $shopper,
            'isLoginPage' => $template === 'shop/login.html.twig',
            // On the home page the cart button sits beside the search field.
            'isHomePage' => $template === 'shop/home.html.twig',
            'currency' => $this->shop->currency(),
        ]);

        // An automatic sign-in (remembered device) created a new session row:
        // the browser needs the cookie for it.
        if ($this->freshShopSession !== null) {
            $response->headers->setCookie($this->sessions->cookie($this->freshShopSession, $request));
        }

        return $this->csrf->attach($response, $token);
    }

    /**
     * The signed-in shopper, or null.
     *
     * A device that ticked “Remember me” is signed back in from its cookie —
     * verified against the customer's CURRENT PIN hash, so changing or resetting
     * the PIN quietly signs every remembered device out.
     */
    private function shopper(Request $request): ?array
    {
        $data = $this->session->data($request);
        $id = (int) ($data['shop_customer_id'] ?? 0);

        if ($id <= 0) {
            $id = $this->rememberedCustomerId($request);

            if ($id <= 0) {
                return null;
            }

            $customer = $this->shop->customer($id);

            if ($customer === null) {
                return null;
            }

            $this->freshShopSession = $this->sessions->setShopCustomer($request, [
                'id' => (int) $customer['id'],
                'fullname' => (string) $customer['fullname'],
                'mobile' => (string) ($customer['mobile'] ?? ''),
            ]);

            return $customer;
        }

        $customer = $this->shop->customer($id);

        if ($customer === null) {
            $this->sessions->clearShopCustomer($request);

            return null;
        }

        return $customer;
    }

    /* ------------------------------------------------------- remember this device */

    /**
     * Set the remembered-device cookie (and the phone hint) after a sign-in.
     *
     * @param array{id:int,fullname:string,mobile:string} $customer
     */
    private function attachRemember(JsonResponse $response, Request $request, array $customer, bool $remember): void
    {
        $phone = (string) ($customer['mobile'] ?? '');
        $phoneCookie = Cookie::create(
            self::PHONE_COOKIE,
            $phone,
            time() + (self::PHONE_DAYS * 86400),
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            Cookie::SAMESITE_LAX
        );
        $response->headers->setCookie($phoneCookie);

        if (!$remember) {
            return;
        }

        $expires = time() + (self::REMEMBER_DAYS * 86400);
        $value = $customer['id'] . '.' . $expires . '.' . $this->rememberSignature((int) $customer['id'], $expires);

        $response->headers->setCookie(Cookie::create(
            self::REMEMBER_COOKIE,
            $value,
            $expires,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            Cookie::SAMESITE_LAX
        ));
    }

    /** The customer id a valid remembered-device cookie names, or 0. */
    private function rememberedCustomerId(Request $request): int
    {
        $raw = (string) $request->cookies->get(self::REMEMBER_COOKIE, '');
        $parts = explode('.', $raw);

        if (\count($parts) !== 3) {
            return 0;
        }

        [$id, $expires, $signature] = $parts;
        $customerId = (int) $id;
        $until = (int) $expires;

        if ($customerId <= 0 || $until < time()) {
            return 0;
        }

        if (!hash_equals($this->rememberSignature($customerId, $until), $signature)) {
            return 0;
        }

        $customer = $this->shop->customer($customerId);

        if ($customer === null || (string) ($customer['shop_access_status'] ?? '') !== 'active') {
            return 0;
        }

        // The PIN hash is part of the signature: a changed or reset PIN makes
        // every remembered device stale in one stroke.
        return $customerId;
    }

    private function rememberSignature(int $customerId, int $expires): string
    {
        $customer = $this->shop->customer($customerId);
        $hash = (string) ($customer['shop_password_hash'] ?? '');

        return hash_hmac('sha256', $customerId . '.' . $expires . '.' . $hash, $this->appSecret);
    }

    /**
     * `api_input()`: JSON body first, then form fields, then the query string.
     */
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

    /**
     * One catalogue row as the browser needs it: the price for THIS shopper, the
     * availability word and its translation, and the thumbnail file name.
     *
     * @param  array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function catalogItem(array $row, string $locale, bool $showPrice = true): array
    {
        $thumbnail = (string) ($row['thumbnail'] ?? '');

        // A product whose picture file is missing reads as a broken tile; the
        // card has a tidy placeholder for exactly that case. The path is the
        // tenant's own copy (`<key>/<file>`) when it exists, else the shared
        // legacy file (M0).
        $thumbnail = $this->media->shopPath($thumbnail);

        return [
            'id' => (int) $row['id'],
            'code' => (string) $row['code'],
            'name' => (string) $row['name'],
            'thumbnail' => $thumbnail,
            'category' => $row['category'] !== null ? (int) $row['category'] : 0,
            'category_name' => (string) ($row['category_name'] ?? ''),
            'selling_price' => $showPrice ? (float) $row['selling_price'] : null,
            'price_hidden' => !$showPrice,
            'stock_qty' => (float) $row['stock_qty'],
            'availability' => (string) $row['availability'],
            'availability_label' => $this->translator->t($this->availabilityKey((string) $row['availability']), $locale),
        ];
    }

    private function availabilityKey(string $availability): string
    {
        return match ($availability) {
            'out_of_stock' => 'out_of_stock',
            'only_a_few' => 'shop_avail_only_a_few',
            default => 'shop_avail_available',
        };
    }

    /** A `shop_ful_*` / `shop_mode_*` / `shop_pay_*` label, falling back to the raw word. */
    /** A label whose key is built from a value (i18n checker sees the whole key at call sites). */
    private function depositLabel(string $prefix, string $value, string $locale): string
    {
        $key = $prefix . $value;
        $label = $this->translator->t($key, $locale);

        return $label === $key ? $value : $label;
    }

    private function keyLabel(string $prefix, string $value): string
    {
        $key = $prefix . $value;
        $label = $this->translator->t($key);

        return $label === $key ? $value : $label;
    }

    /** The order's status in the shopper's language (stored values never change). */
    private function statusLabel(array $order): string
    {
        $status = (string) ($order['status'] ?? 'pending');
        // The key in the packs is `ready_pickup`, the column says `ready_for_pickup`.
        $key = 'shop_status_' . str_replace('ready_for_pickup', 'ready_pickup', $status);
        $label = $this->translator->t($key);

        return $label === $key ? $status : $label;
    }

    /**
     * The tracking steps for the order page: delivery and pickup follow
     * different routes, and a cancelled order shows no steps at all.
     *
     * @return array<int,string> translation keys, in order
     */
    private function trackSteps(array $order): array
    {
        if ((string) ($order['fulfillment'] ?? 'pickup') === 'delivery') {
            return ['shop_step_placed', 'shop_step_payment', 'shop_step_processing', 'shop_step_shipped', 'shop_step_delivered'];
        }

        return ['shop_step_placed', 'shop_step_payment', 'shop_step_ready', 'shop_step_picked_up'];
    }

    /** 1-based position of the order on its track, or -1 when cancelled. */
    private function trackCurrent(array $order): int
    {
        $status = (string) ($order['status'] ?? 'pending');
        $delivery = (string) ($order['fulfillment'] ?? 'pickup') === 'delivery';

        return match (true) {
            $status === 'cancelled' => -1,
            $status === 'confirmed' => 2,
            $delivery && $status === 'processing' => 3,
            // For a delivery, `picked_up` is the courier collecting it — the
            // order is on its way, not finished until it is delivered.
            $delivery && ($status === 'shipped' || $status === 'picked_up') => 4,
            $delivery && $status === 'delivered' => 5,
            !$delivery && $status === 'ready_for_pickup' => 3,
            !$delivery && $status === 'picked_up' => 4,
            default => 1,
        };
    }

    /** mtime is the cache key, exactly as the shell does it. */
    private function version(string $relative): string
    {
        $mtime = @filemtime($this->assetDir . '/' . ltrim($relative, '/'));

        return $mtime === false ? '0' : (string) $mtime;
    }

    /**
     * Status pills are semantic, never decorative (AGENTS.md §3.1): amber =
     * waiting, emerald = settled, red = bad, gray = in flight / neutral.
     */
    private function statusTone(string $status): string
    {
        return match ($status) {
            'pending' => 'bg-amber-100 text-amber-800',
            'delivered', 'picked_up' => 'bg-emerald-100 text-emerald-800',
            'cancelled' => 'bg-red-100 text-red-700',
            default => 'bg-gray-100 text-gray-700',
        };
    }

    /** The same palette for the payment line under the status. */
    private function paymentTone(string $status): string
    {
        return match ($status) {
            'paid' => 'text-emerald-700',
            'declined' => 'text-red-600',
            'unpaid', 'pending_confirmation' => 'text-amber-700',
            default => 'text-gray-500',
        };
    }

    /**
     * One order in the shape the live poller needs to redraw the page.
     *
     * @param  array<string,mixed> $order
     * @return array<string,mixed>
     */
    private function liveState(array $order): array
    {
        return [
            'id' => (int) $order['id'],
            'order_number' => (string) $order['order_number'],
            'fulfillment' => (string) ($order['fulfillment'] ?? 'pickup'),
            'status' => (string) $order['status'],
            'status_label' => $this->statusLabel($order),
            'status_class' => $this->statusTone((string) ($order['status'] ?? '')),
            'payment_status' => (string) $order['payment_status'],
            'payment_label' => $this->keyLabel('shop_pay_', (string) $order['payment_status']),
            'payment_class' => $this->paymentTone((string) ($order['payment_status'] ?? '')),
            'track_current' => $this->trackCurrent($order),
            'updated' => (string) ($order['updated_datetime'] ?? $order['created_datetime']),
        ];
    }
}