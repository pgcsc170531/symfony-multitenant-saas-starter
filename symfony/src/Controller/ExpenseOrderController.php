<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\ExpenseOrderRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\LogoStore;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F5.4 — Expense orders.
 *
 * Port of `application/controllers/Expenseorder.php`: a quick voucher flow that
 * writes an `orders` row with `status = 2` and negative money, then shows a
 * confirmation and prints an "EXPENSE RECEIPT" slip. The legacy rules are kept:
 * outlet scoping, the permission keys (`expense_order.view` / `.add`) and the
 * legacy URLs `/expenseorder/create_expense`, `/expenseorder/confirmation` and
 * `/expenseorder/printReturn`.
 */
final class ExpenseOrderController extends AbstractController
{
    private const STRINGS = [
        'expense_order', 'add_expense_order', 'expense_order_created', 'date',
        'outlets', 'remark', 'amount', 'action', 'view', 'print', 'no_records',
        'back', 'submit', 'search_outlet', 'expenses_description',
        'are_you_confirm_return', 'return_order_confirmation',
        'print_return_order_receipt', 'address', 'telephone', 'total',
        'loading', 'expense_order_created', 'enter_valid_amount',
        'expenses_need_outlet', 'close',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly ExpenseOrderRepository $orders,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly TenantContext $tenant,
        private readonly LogoStore $logo,
        private readonly string $assetDir,
    ) {
    }

    /* ------------------------------------------------------------------ screens */

    #[Route('/expenseorder', name: 'expenseorder_index', methods: ['GET'])]
    #[Route('/expenseorder/index', name: 'expenseorder_index_alias', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canView($user)) {
            return $this->forbidden();
        }

        $rows = $this->orders->recent(50);
        $dateFormat = (string) $this->setting->get('datetime_format', 'Y-m-d') ?: 'Y-m-d';

        foreach ($rows as &$row) {
            $stamp = strtotime((string) $row['ordered_datetime']);
            $row['shown_date'] = $stamp === false ? '' : date($dateFormat . ' H:i A', $stamp);
            $row['abs_amount'] = abs((float) $row['paid_amt']);
        }
        unset($row);

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'expense_order', $token, '');

        $response = $this->render('expenseorder/index.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $rows,
            'currency' => $this->setting->currencySymbol(),
            'can_add' => $this->canAdd($user),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/expenseorder/create_expense', name: 'expenseorder_create', methods: ['GET'])]
    public function createExpense(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canAdd($user)) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'expense_order', $token, '/assets/js/pages/expense-orders.js');

        $response = $this->render('expenseorder/create.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'currency' => $this->setting->currencySymbol(),
            'outlets_list' => $this->outlets($user),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/expenseorder/confirmation', name: 'expenseorder_confirmation', methods: ['GET'])]
    public function confirmation(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canView($user)) {
            return $this->forbidden();
        }

        $id = (int) $request->query->get('return_id', $request->query->get('id', '0'));
        $order = $id > 0 ? $this->orders->find($id) : null;

        if ($order === null) {
            return $this->redirect('/expenseorder');
        }

        $dateFormat = (string) $this->setting->get('datetime_format', 'Y-m-d') ?: 'Y-m-d';
        $stamp = strtotime((string) $order['ordered_datetime']);
        $shown = $stamp === false ? '' : date($dateFormat . ' H:i A', $stamp);

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'return_order_confirmation', $token, '');

        $response = $this->render('expenseorder/confirmation.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'order' => $order,
            'shown_date' => $shown,
            'currency' => $this->setting->currencySymbol(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/expenseorder/printReturn', name: 'expenseorder_print', methods: ['GET'])]
    public function printReturn(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canView($user)) {
            return $this->forbidden();
        }

        $id = (int) $request->query->get('return_id', $request->query->get('id', '0'));
        $order = $id > 0 ? $this->orders->find($id) : null;

        if ($order === null) {
            return $this->redirect('/expenseorder');
        }

        $dateFormat = (string) $this->setting->get('datetime_format', 'Y-m-d') ?: 'Y-m-d';
        $stamp = strtotime((string) $order['ordered_datetime']);
        $shown = $stamp === false ? '' : date($dateFormat . ' H:i A', $stamp);

        $keys = [
            'expense_order', 'address', 'telephone', 'date', 'remark', 'total',
            'back', 'print',
        ];
        $strings = [];

        foreach ($keys as $key) {
            $strings[$key] = $this->translator->t($key, $user->locale);
        }

        return $this->render('expenseorder/print.html.twig', [
            'brand' => 'Salepoint',
            'locale' => $user->locale,
            'dir' => $user->locale === 'arabic' ? 'rtl' : 'ltr',
            'strings' => $strings,
            'order' => $order,
            'shown_date' => $shown,
            'currency' => $this->setting->currencySymbol(),
            'logo_url' => $this->logo->url((string) $this->setting->get('site_logo', '')),
            'css_ver' => $this->cssVersion(),
        ]);
    }

    /* --------------------------------------------------------------------- JSON */

    #[Route('/api/expense-orders', name: 'api_expense_orders_create', methods: ['POST'])]
    public function jsonCreate(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->canAdd($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $outletId = (int) ($input['outlet'] ?? $input['outlet_id'] ?? 0);

        if ((int) $user->role !== 1 && (int) $user->outlet > 0) {
            $outletId = (int) $user->outlet;
        }

        if ($outletId <= 0 || !$this->outletExists($outletId)) {
            return Json::fail(
                $this->t($user, 'expenses_need_outlet', 'Select the outlet.'),
                ['outlet' => 'Required'],
                Json::INVALID
            );
        }

        $amountRaw = trim((string) ($input['refund_amt'] ?? $input['amount'] ?? ''));

        if ($amountRaw === '' || !is_numeric($amountRaw) || (float) $amountRaw <= 0) {
            return Json::fail(
                $this->t($user, 'enter_valid_amount', 'Enter a valid amount.'),
                ['refund_amt' => 'Required'],
                Json::INVALID
            );
        }

        $remark = trim((string) ($input['remark'] ?? ''));
        $result = $this->orders->create($outletId, round((float) $amountRaw, 2), $remark, (int) $user->id);
        $url = '/expenseorder/confirmation?return_id=' . $result['id'];

        return Json::ok(
            $result + [
                'confirmation_url' => $url,
                'print_url' => '/expenseorder/printReturn?return_id=' . $result['id'],
            ],
            $this->t($user, 'expense_order_created', 'Successfully Created Expense Order.'),
            [],
            $url,
            Json::CREATED
        );
    }

    /**
     * Legacy target alias: returns the saved voucher's URLs for printing. The
     * expense order is already recorded at creation, so this is a read action.
     */
    #[Route(
        '/api/expense-orders/{id}/return',
        name: 'api_expense_orders_return',
        methods: ['POST'],
        requirements: ['id' => '\d+']
    )]
    public function returnOrder(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->canView($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $order = $this->orders->find($id);

        if ($order === null) {
            return Json::fail('Expense order not found.', [], Json::NOT_FOUND);
        }

        return Json::ok([
            'id' => (int) $order['id'],
            'total' => abs((float) $order['paid_amt']),
            'confirmation_url' => '/expenseorder/confirmation?return_id=' . $id,
            'print_url' => '/expenseorder/printReturn?return_id=' . $id,
        ]);
    }

    /* ------------------------------------------------------------------ internals */

    private function canView(SessionUser $user): bool
    {
        return $this->permissions->can($user, 'expense_order.view')
            || $this->permissions->can($user, 'expense_order')
            || $this->permissions->can($user, 'expenses.view');
    }

    private function canAdd(SessionUser $user): bool
    {
        return $this->permissions->can($user, 'expense_order.add')
            || $this->permissions->can($user, 'expense_order')
            || $this->permissions->can($user, 'expenses.add');
    }

    private function outletExists(int $outletId): bool
    {
        try {
            return $this->tenant->db()->fetchOne(
                'SELECT id FROM outlets WHERE id = ? LIMIT 1',
                [$outletId]
            ) !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return list<array<string,mixed>> */
    private function outlets(SessionUser $user): array
    {
        try {
            if ((int) $user->role === 1) {
                return $this->tenant->db()->fetchAllAssociative(
                    "SELECT id, name FROM outlets WHERE status = '1' ORDER BY name ASC"
                );
            }

            return $this->tenant->db()->fetchAllAssociative(
                'SELECT id, name FROM outlets WHERE id = ? ORDER BY name ASC',
                [(int) $user->outlet]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    private function t(SessionUser $user, string $key, string $fallback): string
    {
        return $this->translator->t($key, $user->locale, $fallback);
    }

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        return $this->locale->apply($user, $request);
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    /** @return array<string,mixed> */
    private function shell(SessionUser $user, string $titleKey, string $token, string $pageJs): array
    {
        $data = $this->payload->shell(
            $user,
            $this->translator->t($titleKey, $user->locale),
            'expense_order',
            self::STRINGS
        );
        $data['csrf'] = $token;
        $data['pageJs'] = $pageJs;

        return $data;
    }

    private function cssVersion(): string
    {
        $mtime = @filemtime($this->assetDir . '/css/app.css');

        return $mtime === false ? '0' : (string) $mtime;
    }

    private function forbidden(): Response
    {
        return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
    }
}