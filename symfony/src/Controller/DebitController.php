<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\LedgerRepository;
use App\Repository\PaymentMethodRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\LogoStore;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F2.1 — the customer ledger: receive a payment, and the lists of what was
 * received.
 *
 * Port of `Debit::receive_payment / search_customer_ajax / customer_balance_ajax /
 * submit_ledger_payment / print_receipt / update_ledger_payment /
 * soft_delete_ledger_payment / deposit_today / repayment_today / repayment_list`.
 *
 * The arithmetic is NOT here: `LedgerRepository` owns the one balance rule
 * (carry + unpaid orders + debits − credits) and the row that records the balance
 * it produced. This controller validates, authorises, and shapes the answer.
 *
 * Three deliberate differences, all on the feature page:
 *   • `/debit` opens the deposit list instead of a blank screen;
 *   • `/debit/make_payment` (the invoice-shaped old flow) sends the operator to the
 *     ledger form with the customer already chosen — AGENTS.md §7.1 asks for the
 *     running ledger, not per-invoice payments;
 *   • a reversed receipt can be restored (`POST /api/ledger/payments/{id}/restore`),
 *     with both the reversal and the restoration kept in the audit columns.
 */
final class DebitController extends AbstractController
{
    private const STRINGS = [
        'receive_payment', 'select_customer', 'customer', 'amount',
        'payment_method', 'note', 'submit_payment', 'receipt', 'amount_paid',
        'outstanding_balance', 'received_by', 'date_time', 'no_match_found',
        'balance_owes', 'balance_in_credit', 'account_settled', 'account_balance',
        'deposit_credit_note', 'outstanding_amount_due', 'deposit_list',
        'repayment_list', 'customer_name', 'description', 'payment_amount',
        'date', 'date_from', 'date_to', 'search', 'print', 'back', 'total',
        'please_wait', 'showing', 'entries', 'previous', 'next', 'page', 'of',
        // the legacy unpaid-sales list (/debit/view)
        'debit', 'sale_id', 'outlets', 'grand_total', 'unpaid_amount',
        'edit', 'delete', 'action', 'loading', 'save', 'cancel', 'reference',
        'reversed',
        // messages
        'lg_enter_customer', 'lg_enter_amount', 'lg_received', 'lg_updated',
        'lg_deleted', 'lg_restored', 'lg_payment_not_found', 'lg_receive_failed',
        'lg_update_failed', 'lg_delete_failed', 'lg_restore_failed',
        'lg_customer_not_found', 'lg_already_reversed', 'lg_debit_not_allowed',
        'walk_in_no_payment', 'proceed_to_complete_sale',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly LedgerRepository $ledger,
        private readonly PaymentMethodRepository $methods,
        private readonly SettingRepository $setting,
        private readonly TenantContext $tenant,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly LogoStore $logo,
        private readonly string $assetDir = '',
    ) {
    }

    /* ------------------------------------------------------------------ screens */

    /** The legacy `index()` loaded the dashboard; this opens the deposit list. */
    #[Route('/debit', name: 'debit_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        return $this->redirect('/debit/deposit_today');
    }

    /**
     * The legacy unpaid-sales list — CI3 `Debit::view()` (`views/debit.php`).
     *
     * Every sale that still carries a balance, one row per sale (a customer with
     * three unpaid invoices appears three times). Per AGENTS.md §7.1 the money is
     * paid against the CUSTOMER — the row's button opens Receive Payment with
     * that customer already chosen.
     */
    #[Route('/debit/view', name: 'debit_view', methods: ['GET'])]
    public function view(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'debit.view')) {
            return $this->redirect('/dashboard');
        }

        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $total = $this->ledger->unpaidOrdersCount();

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, 'debit', 'debit_transaction', self::STRINGS);
        $app = $data + [
            'csrf' => $token,
        ];

        $response = $this->render('debit/view.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $this->ledger->unpaidOrdersPage($perPage, ($page - 1) * $perPage),
            'currency' => $this->setting->currencySymbol(),
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'per_page' => $perPage,
            'can_pay' => $this->permissions->can($user, 'debit.receive_payment'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/debit/receive_payment', name: 'debit_receive_payment', methods: ['GET'])]
    public function receivePayment(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'debit.receive_payment')) {
            return $this->redirect('/dashboard');
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, 'receive_payment', 'receive_payment', self::STRINGS);
        $app = $data + [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/debit.js',
        ];

        // A customer chosen elsewhere (the old make_payment link) arrives here.
        $customerId = (int) $request->query->get('customer_id', 0);
        $customer = $customerId > 0 ? $this->customer($customerId) : null;

        $response = $this->render('debit/receive_payment.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'payment_methods' => $this->depositMethods(),
            'currency' => $this->setting->currencySymbol(),
            'preselect' => $customer !== null
                ? [
                    'id' => $customerId,
                    'name' => (string) $customer['fullname'],
                    'balance' => $this->ledger->balance($customerId),
                ]
                : null,
            // Arriving from the till's "Take a deposit first": the suggested amount
            // is the credit part of that sale, and the receipt offers the way back.
            'preselect_amount' => round((float) $request->query->get('amount', 0), 2),
            'return_to_pos' => $request->query->get('return', '') === 'pos',
            'today' => date('Y-m-d'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /** The rail's "Repayment List": everything taken on account today. */
    #[Route('/debit/deposit_today', name: 'debit_deposit_today', methods: ['GET'])]
    #[Route('/debit/repayment_today', name: 'debit_repayment_today', methods: ['GET'])]
    public function depositToday(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'debit.deposit_list')) {
            return $this->redirect('/dashboard');
        }

        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $today = date('Y-m-d');

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, 'deposit_list', 'deposit_list', self::STRINGS);
        $app = $data + [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/debit.js',
        ];

        $total = $this->ledger->creditsOnCount($today);
        $response = $this->render('debit/deposit_today.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $this->ledger->creditsOn($today, $perPage, ($page - 1) * $perPage),
            'day' => $today,
            'day_total' => $this->ledger->creditsOnTotal($today),
            'currency' => $this->setting->currencySymbol(),
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'per_page' => $perPage,
            'can_reverse' => $user->role === 1,
        ]);

        return $this->csrf->attach($response, $token);
    }

    /** The searchable deposit history (legacy `repayment_list` → payment_search.php). */
    #[Route('/debit/repayment_list', name: 'debit_repayment_list', methods: ['GET'])]
    public function repaymentList(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'debit.deposit_list')) {
            return $this->redirect('/dashboard');
        }

        $term = trim((string) $request->query->get('q', ''));
        $from = trim((string) $request->query->get('from', ''));
        $to = trim((string) $request->query->get('to', ''));

        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $total = $this->ledger->creditsCount($term, $from, $to);

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, 'repayment_list', 'repayment_list', self::STRINGS);
        $app = $data + [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/debit.js',
        ];

        $response = $this->render('debit/repayment_list.html.twig', $app + [
            'app_json' => json_encode($app, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $this->ledger->creditsPage($term, $from, $to, $perPage, ($page - 1) * $perPage),
            'term' => $term,
            'from' => $from,
            'to' => $to,
            'sum' => $this->ledger->creditsSum($term, $from, $to),
            'currency' => $this->setting->currencySymbol(),
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'per_page' => $perPage,
            'can_reverse' => $user->role === 1,
        ]);

        return $this->csrf->attach($response, $token);
    }

    /** The printable receipt. Shows the balance the entry recorded, never today's. */
    #[Route('/debit/print_receipt', name: 'debit_print_receipt', methods: ['GET'])]
    public function printReceipt(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'debit.receive_payment')
            && !$this->permissions->can($user, 'debit.deposit_list')) {
            return $this->forbidden();
        }

        $entry = $this->ledger->find((int) $request->query->get('id', 0));

        if ($entry === null || (string) $entry['entry_type'] !== 'credit') {
            return $this->redirect('/debit/deposit_today');
        }

        $keys = [
            'payment_receipt', 'receipt_no', 'date', 'received_from',
            'payment_method', 'received_by', 'amount_paid', 'account_balance',
            'outstanding_amount_due', 'deposit_credit_note', 'account_settled', 'note',
            'thank_you_payment', 'print', 'back', 'share', 'close', 'reversed',
        ];
        $strings = [];

        foreach ($keys as $key) {
            $strings[$key] = $this->translator->t($key, $user->locale);
        }

        $balance = $entry['balance_after'] !== null && $entry['balance_after'] !== ''
            ? (float) $entry['balance_after']
            : $this->ledger->balance((int) $entry['customer_id']);

        // print_ledger_receipt.php names the method from the row; fall back to the
        // payment_method table by id (the legacy join used the stored name).
        $methodName = trim((string) ($entry['payment_method_name'] ?? ''));

        if ($methodName === '' && !empty($entry['payment_method_id'])) {
            $method = $this->methods->find((int) $entry['payment_method_id']);
            $methodName = $method !== null ? (string) $method['name'] : '';
        }

        $site = $this->setting->row();
        $created = strtotime((string) ($entry['created_datetime'] ?? ''));

        return $this->render('debit/receipt.html.twig', [
            'brand' => 'Salepoint',
            'locale' => $user->locale,
            'dir' => $user->locale === 'arabic' ? 'rtl' : 'ltr',
            'strings' => $strings,
            'entry' => $entry,
            'balance' => $balance,
            'site' => $site,
            'logo_url' => $this->logo->url((string) ($site['site_logo'] ?? '')),
            'payment_method_name' => $methodName,
            'created_display' => $created === false ? (string) ($entry['created_datetime'] ?? '') : date('d M Y, h:i A', $created),
            'currency' => $this->setting->currencySymbol(),
            'css_ver' => $this->cssVersion(),
        ]);
    }

    /**
     * The legacy per-invoice payment screen. AGENTS.md §7.1 replaces it with the
     * running ledger, and the URL keeps working by landing on the ledger form with
     * the customer of that order already selected.
     */
    #[Route('/debit/make_payment', name: 'debit_make_payment', methods: ['GET'])]
    public function makePayment(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $orderId = (int) $request->query->get('id', 0);
        $customerId = $orderId > 0 ? $this->customerOfOrder($orderId) : 0;

        return $this->redirect(
            $customerId > 0 ? '/debit/receive_payment?customer_id=' . $customerId : '/debit/receive_payment'
        );
    }

    /* -------------------------------------------------------------------- writes */

    #[Route('/api/ledger/payments', name: 'api_ledger_payments_create', methods: ['POST'])]
    public function receive(Request $request): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'debit.receive_payment')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $locale = $user->locale;
        $input = $this->body($request);

        // The old invoice form posted `order_id`; the ledger wants a customer, so
        // an order is resolved to its customer instead of being refused.
        $customerId = (int) ($input['customer_id'] ?? 0);
        $orderId = (int) ($input['order_id'] ?? 0);

        if ($customerId <= 0 && $orderId > 0) {
            $customerId = $this->customerOfOrder($orderId);
        }

        if ($customerId <= 0) {
            return Json::fail($this->translator->t('lg_enter_customer', $locale), [], Json::BAD_REQUEST);
        }

        $customer = $this->customer($customerId);

        if ($customer === null) {
            return Json::fail($this->translator->t('lg_customer_not_found', $locale), [], Json::NOT_FOUND);
        }

        // The walk-in account carries no balance: it is a counter name, not a
        // person, so there is nothing it can owe and nothing to pay off. Money
        // was handed over by SOMEONE — record it against that customer.
        if ($this->setting->isWalkIn($customerId)) {
            return Json::fail($this->translator->t('walk_in_no_payment', $locale), [], Json::BAD_REQUEST);
        }

        $amount = round((float) ($input['amount'] ?? 0), 2);

        if ($amount <= 0) {
            return Json::fail($this->translator->t('lg_enter_amount', $locale), [], Json::BAD_REQUEST);
        }

        $methodId = (int) ($input['payment_method_id'] ?? 0);
        $method = $methodId > 0 ? $this->methods->find($methodId) : null;

        if ($methodId > 0 && !$this->isDepositMethod($methodId)) {
            return Json::fail($this->translator->t('lg_debit_not_allowed', $locale), [], Json::BAD_REQUEST);
        }

        $note = trim(strip_tags((string) ($input['note'] ?? '')));
        $before = $this->ledger->balance($customerId);

        try {
            $id = $this->ledger->post([
                'customer_id' => $customerId,
                'entry_type' => 'credit',
                'amount' => $amount,
                'payment_method_id' => $methodId > 0 ? $methodId : null,
                'payment_method_name' => $method !== null ? (string) $method['name'] : null,
                'reference_id' => null,
                'note' => $note !== '' ? $note : null,
                'created_user_id' => $user->id,
                'created_datetime' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('lg_receive_failed', $locale), [], Json::SERVER_ERROR);
        }

        // The receipt number is derived from the row, exactly as the legacy did.
        $reference = 'RCP' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);

        try {
            $this->ledger->updatePayment($id, ['reference_id' => $reference]);
        } catch (\Throwable) {
            // A reference is a nicety; the money is already recorded.
        }

        $after = $this->ledger->balance($customerId);

        return Json::ok([
            'receipt' => [
                'id' => $id,
                'reference' => $reference,
                'receipt_url' => '/debit/print_receipt?id=' . $id,
                'customer_name' => (string) $customer['fullname'],
                'amount_paid' => $amount,
                'balance_before' => $before,
                'outstanding' => $after,
                'payment_method' => $method !== null ? (string) $method['name'] : '',
                'received_by' => $user->name,
                'datetime' => date('Y-m-d H:i:s'),
                'note' => $note,
            ],
            'currency' => $this->setting->currencySymbol(),
        ], str_replace(':name', (string) $customer['fullname'], $this->translator->t('lg_received', $locale)));
    }

    #[Route('/api/ledger/payments/{id}', name: 'api_ledger_payments_update', methods: ['PUT', 'POST'], requirements: ['id' => '\d+'])]
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $this->session->user($request);
        $refusal = $this->refuseUnlessSuperAdmin($user);

        if ($refusal !== null) {
            return $refusal;
        }

        $this->csrf->assert($request);

        $locale = $user->locale;
        $entry = $this->ledger->find($id);

        if (!$this->isLiveCredit($entry)) {
            return Json::fail($this->translator->t('lg_payment_not_found', $locale), [], Json::NOT_FOUND);
        }

        $input = $this->body($request);
        $amount = round((float) ($input['amount'] ?? 0), 2);

        if ($amount <= 0) {
            return Json::fail($this->translator->t('lg_enter_amount', $locale), [], Json::BAD_REQUEST);
        }

        $methodId = (int) ($input['payment_method_id'] ?? 0);
        $method = $methodId > 0 ? $this->methods->find($methodId) : null;

        if ($methodId > 0 && !$this->isDepositMethod($methodId)) {
            return Json::fail($this->translator->t('lg_debit_not_allowed', $locale), [], Json::BAD_REQUEST);
        }

        try {
            $this->ledger->updatePayment($id, [
                'amount' => $amount,
                'payment_method_id' => $methodId > 0 ? $methodId : null,
                'payment_method_name' => $method !== null ? (string) $method['name'] : null,
                'note' => trim(strip_tags((string) ($input['note'] ?? ''))) ?: null,
                'updated_user_id' => $user->id,
                'updated_datetime' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('lg_update_failed', $locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            ['id' => $id, 'outstanding' => $this->ledger->balance((int) $entry['customer_id'])],
            $this->translator->t('lg_updated', $locale)
        );
    }

    #[Route('/api/ledger/payments/{id}', name: 'api_ledger_payments_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function softDelete(Request $request, int $id): JsonResponse
    {
        $user = $this->session->user($request);
        $refusal = $this->refuseUnlessSuperAdmin($user);

        if ($refusal !== null) {
            return $refusal;
        }

        $this->csrf->assert($request);

        $locale = $user->locale;
        $entry = $this->ledger->find($id);

        if (!$this->isLiveCredit($entry)) {
            return Json::fail($this->translator->t('lg_payment_not_found', $locale), [], Json::NOT_FOUND);
        }

        try {
            $this->ledger->softDelete($id, $user->id);
        } catch (\Throwable) {
            return Json::fail($this->translator->t('lg_delete_failed', $locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            ['id' => $id, 'outstanding' => $this->ledger->balance((int) $entry['customer_id'])],
            $this->translator->t('lg_deleted', $locale)
        );
    }

    /** Put a reversed receipt back — additive to the legacy, which could only delete. */
    #[Route('/api/ledger/payments/{id}/restore', name: 'api_ledger_payments_restore', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function restore(Request $request, int $id): JsonResponse
    {
        $user = $this->session->user($request);
        $refusal = $this->refuseUnlessSuperAdmin($user);

        if ($refusal !== null) {
            return $refusal;
        }

        $this->csrf->assert($request);

        $locale = $user->locale;
        $entry = $this->ledger->find($id);

        if ($entry === null || (string) $entry['entry_type'] !== 'credit') {
            return Json::fail($this->translator->t('lg_payment_not_found', $locale), [], Json::NOT_FOUND);
        }

        if (empty($entry['deleted_at'])) {
            return Json::fail($this->translator->t('lg_already_reversed', $locale), [], Json::CONFLICT);
        }

        try {
            $this->ledger->restore($id, $user->id, $this->restoreNote($entry, $user));
        } catch (\Throwable) {
            return Json::fail($this->translator->t('lg_restore_failed', $locale), [], Json::SERVER_ERROR);
        }

        return Json::ok(
            ['id' => $id, 'outstanding' => $this->ledger->balance((int) $entry['customer_id'])],
            $this->translator->t('lg_restore_ok', $locale)
        );
    }

    /* ------------------------------------------------------------- picker JSON */

    #[Route('/api/debit/customers', name: 'api_debit_customers', methods: ['GET'])]
    public function search(Request $request): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'debit.receive_payment')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        return Json::ok([
            'customers' => $this->ledger->searchCustomers((string) $request->query->get('q', '')),
            'currency' => $this->setting->currencySymbol(),
        ]);
    }

    #[Route('/api/customers/{id}/balance', name: 'api_customer_balance', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function balance(int $id, Request $request): JsonResponse
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'debit.receive_payment')) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        $customer = $this->customer($id);

        if ($customer === null) {
            return Json::fail($this->translator->t('lg_customer_not_found', $user->locale), [], Json::NOT_FOUND);
        }

        $balance = $this->ledger->balance($id);

        return Json::ok([
            'customer_id' => $id,
            'customer_name' => (string) $customer['fullname'],
            'balance' => $balance,
            // Positive = the customer owes the shop; negative = the shop holds
            // their money. The form colours the pill from this word.
            'state' => $balance > 0 ? 'owes' : ($balance < 0 ? 'credit' : 'settled'),
            'currency' => $this->setting->currencySymbol(),
        ]);
    }

    /* ------------------------------------------------------------------ helpers */

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        return $this->locale->apply($user, $request);
    }

    private function forbidden(): Response
    {
        return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    private function refuseUnlessSuperAdmin(?SessionUser $user): ?JsonResponse
    {
        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        // The legacy let only role 1 change or reverse a receipt.
        if ($user->role !== 1) {
            return Json::fail($this->translator->t('err_forbidden', $user->locale), [], Json::FORBIDDEN);
        }

        return null;
    }

    /** @return array<string,mixed>|null */
    private function customer(int $id): ?array
    {
        try {
            $row = $this->tenant->db()->fetchAssociative(
                'SELECT id, fullname, mobile FROM customers WHERE id = ?',
                [$id]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    private function customerOfOrder(int $orderId): int
    {
        try {
            return (int) $this->tenant->db()->fetchOne(
                'SELECT customer_id FROM orders WHERE id = ? LIMIT 1',
                [$orderId]
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    /** A credit that still stands (not reversed) — the only kind you may edit/delete. */
    private function isLiveCredit(?array $entry): bool
    {
        if ($entry === null || (string) $entry['entry_type'] !== 'credit') {
            return false;
        }

        return empty($entry['deleted_at']);
    }

    /**
     * The methods a counter may take a deposit with: the credit-sale pseudo-tender
     * ("Debit", legacy id 6) is not money and may never be chosen when a customer
     * is paying their account.
     *
     * @return array<int,array<string,mixed>>
     */
    private function depositMethods(): array
    {
        return array_values(array_filter(
            $this->methods->all(),
            fn (array $method): bool => $this->isDepositMethodRow($method)
        ));
    }

    private function isDepositMethod(int $id): bool
    {
        $method = $this->methods->find($id);

        return $method !== null && $this->isDepositMethodRow($method);
    }

    /** @param array<string,mixed> $method */
    private function isDepositMethodRow(array $method): bool
    {
        $id = (int) ($method['id'] ?? 0);
        $name = strtolower(trim((string) ($method['name'] ?? '')));

        return $id !== 6 && $name !== 'debit';
    }

    /**
     * Restoring keeps the money's story: the reversal and the restoration are both
     * written down, never erased.
     *
     * @param array<string,mixed> $entry
     */
    private function restoreNote(array $entry, SessionUser $user): string
    {
        $previous = trim((string) ($entry['note'] ?? ''));
        $stamp = $this->translator->t('lg_restored', $user->locale);

        return trim($previous . ' · ' . $stamp . ' ' . date('Y-m-d H:i') . ' (' . $user->name . ')', ' ·');
    }

    private function cssVersion(): string
    {
        $path = rtrim($this->assetDir, '/') . '/css/app.css';
        $mtime = @filemtime($path);

        return $mtime === false ? '0' : (string) $mtime;
    }
}
