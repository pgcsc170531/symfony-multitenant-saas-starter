<?php

declare(strict_types=1);

namespace App\Controller;

use App\Branch\StockTransferRepository;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * B3 — stock transfers between linked tenants (docs/online/BRANCH_NETWORK.md).
 *
 * The screen lists both directions: outbound transfers this business dispatched
 * (waiting for the receiver to confirm) and inbound documents pulled from a
 * partner (waiting for this business to confirm receipt).
 *
 * The only stock writes are dispatch (out) and receive/cancel (in); none of them
 * touch sales, purchase orders, supplier ledgers or customer ledgers.
 *
 * Access: `stock.transfer.view` to open the list; `stock.transfer.send` to build,
 * dispatch and cancel; `stock.transfer.receive` to confirm an incoming transfer.
 * Role 1 bypasses (Permissions). Writes are AJAX + JSON with CSRF.
 */
final class StockTransferController extends AbstractController
{
    private const STRINGS = [
        'stock_transfers', 'stock', 'inventory', 'transfer', 'stock_transfer_create',
        'stock_transfer_partner', 'stock_transfer_outlet', 'stock_transfer_note', 'stock_transfer_add_line',
        'stock_transfer_product', 'stock_transfer_qty', 'stock_transfer_unit_cost', 'stock_transfer_amount',
        'stock_transfer_total', 'stock_transfer_value', 'stock_transfer_save', 'stock_transfer_dispatch',
        'stock_transfer_cancel', 'stock_transfer_confirm_receive', 'stock_transfer_qty_received',
        'stock_transfer_qty_sent', 'stock_transfer_shortage', 'stock_transfer_status', 'stock_transfer_draft',
        'stock_transfer_dispatched', 'stock_transfer_received', 'stock_transfer_cancelled',
        'stock_transfer_direction', 'stock_transfer_out', 'stock_transfer_in', 'stock_transfer_counterparty',
        'stock_transfer_created', 'stock_transfer_dispatched_ok', 'stock_transfer_cancelled_ok',
        'stock_transfer_received_ok', 'stock_transfer_none', 'stock_transfer_no_partner',
        'stock_transfer_no_items', 'stock_transfer_qty_positive', 'stock_transfer_insufficient_stock',
        'stock_transfer_not_draft', 'stock_transfer_not_dispatched', 'stock_transfer_cannot_cancel',
        'stock_transfer_received_too_many', 'stock_transfer_not_found', 'stock_transfer_choose_outlet',
        'stock_transfer_items', 'stock_transfer_no', 'stock_transfer_open', 'stock_transfer_close',
        'stock_transfer_detail', 'loading', 'save', 'cancel', 'close', 'no_match_found',
        'outlets', 'outlet', 'product', 'product_name', 'product_code', 'quantity',
        'date', 'status', 'action', 'note', 'total', 'amount', 'back', 'delete',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly StockTransferRepository $transfers,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly TenantContext $tenant,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    /* ------------------------------------------------------------------ screen */

    #[Route('/stock_transfers', name: 'stock_transfers', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canView($user)) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $outlets = $this->outletsFor($user);
        $canSend = $this->permissions->can($user, 'stock.transfer.send');
        $canReceive = $this->permissions->can($user, 'stock.transfer.receive');

        $data = $this->payload->shell(
            $user,
            $this->translator->t('stock_transfers', $user->locale),
            'stock_transfers',
            self::STRINGS
        );
        $data += [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/stock-transfers.js',
        ];

        $response = $this->render('stock_transfer/index.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'transfers' => $this->transfers->all(),
            'partners' => $this->transfers->partners(),
            'outlets' => $outlets,
            'products' => $this->transfers->products(),
            'can_send' => $canSend,
            'can_receive' => $canReceive,
            'currency' => $this->setting->currencySymbol(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* -------------------------------------------------------------------- JSON */

    #[Route('/api/stock-transfers', name: 'api_stock_transfers', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->canView($user)) {
            return Json::fail($this->translator->t('perm_denied', $user->locale), [], Json::FORBIDDEN);
        }

        return Json::ok(['transfers' => $this->transfers->all()]);
    }

    #[Route('/api/stock-transfers/{id}', name: 'api_stock_transfer', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function detail(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->canView($user)) {
            return Json::fail($this->translator->t('perm_denied', $user->locale), [], Json::FORBIDDEN);
        }

        $transfer = $this->transfers->find($id);

        if ($transfer === null) {
            return Json::fail($this->translator->t('stock_transfer_not_found', $user->locale), [], Json::NOT_FOUND);
        }

        return Json::ok($transfer);
    }

    #[Route('/api/stock-transfers', name: 'api_stock_transfers_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'stock.transfer.send')) {
            return Json::fail($this->translator->t('perm_denied', $user->locale), [], Json::FORBIDDEN);
        }

        $refusal = $this->writeGuard($request, $user);

        if ($refusal !== null) {
            return $refusal;
        }

        try {
            $created = $this->transfers->create($this->body($request), (int) $user->id);
        } catch (\InvalidArgumentException $e) {
            return Json::fail($e->getMessage(), [], Json::INVALID);
        }

        return Json::ok($created, $this->translator->t('stock_transfer_created', $user->locale), [], null, Json::CREATED);
    }

    #[Route('/api/stock-transfers/{id}/dispatch', name: 'api_stock_transfer_dispatch', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function dispatch(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'stock.transfer.send')) {
            return Json::fail($this->translator->t('perm_denied', $user->locale), [], Json::FORBIDDEN);
        }

        $refusal = $this->writeGuard($request, $user);

        if ($refusal !== null) {
            return $refusal;
        }

        try {
            $result = $this->transfers->dispatch($id, (int) $user->id);
        } catch (\InvalidArgumentException $e) {
            return Json::fail($e->getMessage(), [], Json::INVALID);
        }

        return Json::ok($result, $this->translator->t('stock_transfer_dispatched_ok', $user->locale));
    }

    #[Route('/api/stock-transfers/{id}/cancel', name: 'api_stock_transfer_cancel', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function cancel(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'stock.transfer.send')) {
            return Json::fail($this->translator->t('perm_denied', $user->locale), [], Json::FORBIDDEN);
        }

        $refusal = $this->writeGuard($request, $user);

        if ($refusal !== null) {
            return $refusal;
        }

        try {
            $result = $this->transfers->cancel($id, (int) $user->id);
        } catch (\InvalidArgumentException $e) {
            return Json::fail($e->getMessage(), [], Json::INVALID);
        }

        return Json::ok($result, $this->translator->t('stock_transfer_cancelled_ok', $user->locale));
    }

    #[Route('/api/stock-transfers/{id}/receive', name: 'api_stock_transfer_receive', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function receive(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'stock.transfer.receive')) {
            return Json::fail($this->translator->t('perm_denied', $user->locale), [], Json::FORBIDDEN);
        }

        $refusal = $this->writeGuard($request, $user);

        if ($refusal !== null) {
            return $refusal;
        }

        try {
            $result = $this->transfers->receive($id, (int) $user->id, $this->body($request));
        } catch (\InvalidArgumentException $e) {
            return Json::fail($e->getMessage(), [], Json::INVALID);
        }

        return Json::ok($result, $this->translator->t('stock_transfer_received_ok', $user->locale));
    }

    /* ------------------------------------------------------------------ internals */

    private function canView(SessionUser $user): bool
    {
        return $this->permissions->can($user, 'stock.transfer.view')
            || $this->permissions->can($user, 'stock.transfer.send')
            || $this->permissions->can($user, 'stock.transfer.receive');
    }

    /** @return list<array{id:int,name:string}> */
    private function outletsFor(SessionUser $user): array
    {
        $outlets = $this->transfers->outlets();

        if ((int) $user->role !== 1 && (int) $user->outlet > 0) {
            $own = array_values(array_filter(
                $outlets,
                static fn (array $o): bool => (int) $o['id'] === (int) $user->outlet
            ));

            if ($own !== []) {
                return $own;
            }
        }

        return $outlets;
    }

    private function writeGuard(Request $request, SessionUser $user): ?Response
    {
        if ($this->tenant->isReadOnly()) {
            return Json::fail($this->translator->t('read_only_reason', $user->locale), [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        return null;
    }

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
}
