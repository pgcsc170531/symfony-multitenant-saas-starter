<?php

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\ProductsRepository;
use App\Repository\StockTakeRepository;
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
 * Stock take — P4. The list, the counting screen, the write and the report.
 *
 * Same URLs as `Stock_take.php`; the two writes are JSON
 * (`/api/stock-take/count`, `/api/stock-take/apply`).
 *
 * WHICH OUTLET: the legacy app kept the admin's choice in the session
 * (`stock_take_outlet`), which meant a count could be written before the screen
 * had set it — and then landed on outlet 0, invisible to every stock screen. Here
 * the outlet is part of the request (`?outlet=`), so the counting screen always
 * sends the outlet it is showing and a stale count cannot be misfiled.
 */
final class StockTakeController extends AbstractController
{
    private const STRINGS = [
        'stock_take', 'stock_take_management', 'start_new_stock_take', 'date_started',
        'reference_no', 'status', 'date_closed', 'action', 'in_progress', 'completed',
        'resume_count', 'view_report', 'no_stock_takes', 'physical_stock_count',
        'apply_confirm', 'finish_apply', 'choose_outlet', 'stock_take_instructions',
        'scan_barcode', 'current_qty', 'counted_qty', 'variance', 'stock_taken',
        'pending', 'confirm', 'saved', 'no_match_found', 'enter_counted_qty',
        'inventory_updated', 'expected_qty', 'unit_cost', 'variance_value',
        'no_items_counted', 'net_total_loss_gain', 'back_to_list', 'stock_take_report',
        'stock_take_not_found', 'product_code', 'product_name', 'code', 'name',
        'outlets', 'loading', 'outlet',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly StockTakeRepository $takes,
        private readonly ProductsRepository $products,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly TenantContext $tenant,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    /* ------------------------------------------------------------------- screens */

    #[Route('/stock_take', name: 'stock_take_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canUse($user)) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'stock_take_management', $token);

        $response = $this->render('stock_take/index.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'takes' => $this->takes->takes($user->outlet > 0 ? $user->outlet : null),
            'can_start' => $this->canCount($user),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/stock_take/start_new', name: 'stock_take_start', methods: ['GET', 'POST'])]
    public function start(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canCount($user)) {
            return $this->forbidden();
        }

        if ($this->tenant->isReadOnly()) {
            return $this->redirect('/stock_take');
        }

        $outletId = $this->resolveOutlet($request, $user);
        $id = $this->takes->start($outletId, $user->id);

        return $this->redirect('/stock_take/count_interface?id=' . $id . '&outlet=' . $outletId);
    }

    #[Route('/stock_take/count_interface', name: 'stock_take_count', methods: ['GET'])]
    public function count(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canCount($user)) {
            return $this->forbidden();
        }

        $take = $this->takes->find((int) $request->query->get('id', 0));

        if ($take === null) {
            return $this->redirect('/stock_take');
        }

        $outletId = $this->resolveOutlet($request, $user);
        $counted = $this->takes->counted((int) $take['id']);

        $products = array_map(static function (array $p) use ($counted): array {
            $code = (string) $p['code'];
            $hit = $counted[$code] ?? null;

            return [
                'code' => $code,
                'name' => (string) $p['name'],
                // A counted row shows the quantity the shelf held WHEN IT WAS
                // COUNTED, not what it holds now — the count is the record.
                'current_qty' => $hit !== null ? (float) $hit['system_qty'] : (float) $p['current_qty'],
                'counted_qty' => $hit !== null ? (float) $hit['counted_qty'] : null,
                'variance' => $hit !== null ? (float) $hit['variance'] : null,
                'status' => $hit !== null ? 'taken' : 'pending',
            ];
        }, $this->takes->productsForCount($outletId));

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'physical_stock_count', $token);

        $response = $this->render('stock_take/count.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'take' => $take,
            'outlet_id' => $outletId,
            'outlets' => $this->products->outlets(),
            'is_admin' => $user->outlet <= 0,
            'products' => $products,
            'can_count' => $this->canCount($user),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/stock_take/view_report', name: 'stock_take_report', methods: ['GET'])]
    public function report(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canUse($user)) {
            return $this->forbidden();
        }

        $take = $this->takes->find((int) $request->query->get('id', 0));

        if ($take === null) {
            return $this->redirect('/stock_take');
        }

        $items = $this->takes->reportItems((int) $take['id']);
        $net = 0.0;

        foreach ($items as $item) {
            $net += (float) $item['variance_value'];
        }

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'stock_take_report', $token);

        $response = $this->render('stock_take/report.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'take' => $take,
            'items' => $items,
            'net' => $net,
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* ---------------------------------------------------------------------- JSON */

    #[Route('/api/stock-take/count', name: 'api_stock_take_count', methods: ['POST'])]
    public function saveCount(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'inventory.stock_take')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $input = json_decode((string) $request->getContent(), true);
        $input = \is_array($input) ? $input : $request->request->all();

        $takeId = (int) ($input['stock_take_id'] ?? 0);
        $code = trim((string) ($input['product_code'] ?? ''));
        $take = $this->takes->find($takeId);

        if ($take === null) {
            return Json::fail('That stock take no longer exists.', [], Json::NOT_FOUND);
        }

        $product = $code === '' ? null : $this->products->findByCode($code);

        if ($product === null) {
            return Json::fail('That product no longer exists.', [], Json::NOT_FOUND);
        }

        // The outlet comes from the request the counting screen sent, never from a
        // remembered session value — a count must land where it was counted.
        $outletId = $this->resolveOutlet($request, $user, (int) ($input['outlet_id'] ?? 0));

        if ($outletId <= 0) {
            return Json::fail('Choose the outlet you are counting before saving a count.', [], Json::INVALID);
        }

        if (!isset($input['counted_qty']) || !is_numeric($input['counted_qty'])) {
            return Json::fail('Enter the counted quantity.', ['counted_qty' => 'Required'], Json::INVALID);
        }

        $result = $this->takes->saveCount(
            $takeId,
            $code,
            $outletId,
            (float) $input['counted_qty'],
            (float) $product['purchase_price'],
            $user->id
        );

        return Json::ok(
            ['outlet_id' => $outletId, 'variance' => $result['variance'], 'system_qty' => $result['system_qty']],
            'Saved'
        );
    }

    #[Route('/api/stock-take/apply', name: 'api_stock_take_apply', methods: ['POST'])]
    public function apply(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->canCount($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $input = json_decode((string) $request->getContent(), true);
        $input = \is_array($input) ? $input : $request->request->all();

        $takeId = (int) ($input['stock_take_id'] ?? 0);
        $take = $this->takes->find($takeId);

        if ($take === null) {
            return Json::fail('That stock take no longer exists.', [], Json::NOT_FOUND);
        }

        $fallback = (int) $take['outlet_id'] > 0 ? (int) $take['outlet_id'] : $this->resolveOutlet($request, $user);
        $result = $this->takes->apply($takeId, $fallback);

        return Json::ok(
            $result,
            $this->translator->t('inventory_updated', $user->locale),
            [],
            '/stock_take'
        );
    }

    /* ------------------------------------------------------------------ internals */

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        return $this->locale->apply($user, $request);
    }

    private function canUse(SessionUser $user): bool
    {
        return $this->permissions->can($user, 'inventory.stock_take') || $this->permissions->can($user, 'stock_take');
    }

    /** Counting writes the shelf, so it needs the stock-take permission. */
    private function canCount(SessionUser $user): bool
    {
        return $this->permissions->can($user, 'inventory.stock_take') || $this->permissions->can($user, 'stock_take');
    }

    /**
     * Which outlet this count is for: the request's, else the user's own, else the
     * first active one. Never 0 while an outlet exists.
     */
    private function resolveOutlet(Request $request, SessionUser $user, ?int $explicit = null): int
    {
        $wanted = $explicit ?? (int) $request->query->get('outlet', 0);

        if ($wanted > 0) {
            return $wanted;
        }

        if ($user->outlet > 0) {
            return $user->outlet;
        }

        $outlets = $this->products->outlets();

        return $outlets === [] ? 0 : (int) $outlets[0]['id'];
    }

    /**
     * @return array<string,mixed>
     */
    private function shell(SessionUser $user, string $titleKey, string $token): array
    {
        $data = $this->payload->shell($user, $this->translator->t($titleKey, $user->locale), 'stock_take', self::STRINGS);
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/stock-take.js';

        return $data;
    }

    private function forbidden(): Response
    {
        return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
    }
}
