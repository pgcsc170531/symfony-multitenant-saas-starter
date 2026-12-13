<?php

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\InventoryRepository;
use App\Repository\ProductsRepository;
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
 * Inventory — P4 (stock level, per-product stock, and the adjustment form).
 *
 * Ported from `Inventory::view()`, `view_detail()`, `searchInventory()`,
 * `ajax_search()` and `updateInventoryQty()`.
 *
 * The three rules this screen lives by, all carried over unchanged:
 *
 *   • a quantity is the SUM of every `inventory` row, because the table is not
 *     unique on (product_code, outlet_id);
 *   • the adjustment boxes are ADDITIONS ("add this many"), never an absolute
 *     count, and they land on the oldest row for that outlet;
 *   • the headline values are quantity × the product's own price — never
 *     recomputed from a margin, because the shop's prices are the truth.
 */
final class InventoryController extends AbstractController
{
    private const STRINGS = [
        'inventory', 'stock_level', 'search_product', 'total_quantity',
        'total_stock_qty', 'total_stock_value', 'total_stock_sales_value',
        'total_margin', 'retail_price', 'retail_price_value', 'wholesale_price',
        'wholesale_price_value', 'cost_price', 'last_update', 'search_by_name',
        'choose_outlet', 'all_outlets', 'outlets', 'action', 'view', 'back',
        'name', 'code', 'update', 'please_wait', 'quantity',
        'inventory_for_product', 'current_inventory_qty',
        'update_inventory_by_outlet', 'inventory_by_outlet', 'no_match_found',
        'search', 'loading', 'showing', 'entries', 'previous', 'next', 'page',
        'of', 'adjust_qty', 'export',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly InventoryRepository $inventory,
        private readonly ProductsRepository $products,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly TenantContext $tenant,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    /* ------------------------------------------------------------------- screens */

    #[Route('/inventory', name: 'inventory_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->redirect('/dashboard');
    }

    #[Route('/inventory/view', name: 'inventory_view', methods: ['GET'])]
    public function view(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        if (!$this->canView($user)) {
            return $this->forbidden();
        }

        $search = trim((string) $request->query->get('q', ''));
        $outletId = $this->outletFilter($request->query->get('outlet'));

        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $rows = $this->inventory->page($search, $perPage, ($page - 1) * $perPage, $outletId);
        $total = $this->inventory->count($search);

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('inventory', $user->locale), 'inventory', self::STRINGS);
        $data += [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/inventory.js',
        ];

        $showWholesale = $this->products->showWholesale();

        $response = $this->render('inventory/list.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $rows,
            'search' => $search,
            'outlets' => $this->products->outlets(false),
            'outlet_id' => $outletId,
            // The headline cards are the owner's view of the shop (legacy: role 1).
            'show_summary' => (int) $user->role === 1,
            'summary' => $this->inventory->summary($outletId),
            'show_wholesale' => $showWholesale,
            'can_view_detail' => (int) $user->role < 2,
            'currency' => $this->setting->currencySymbol(),
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/inventory/view_detail', name: 'inventory_detail', methods: ['GET'])]
    public function detail(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        if (!$this->canView($user)) {
            return $this->forbidden();
        }

        $code = trim((string) $request->query->get('pcode', ''));
        $product = $code === '' ? null : $this->products->findByCode($code);

        if ($product === null) {
            return $this->redirect('/inventory/view');
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('inventory_for_product', $user->locale), 'inventory', self::STRINGS);
        $data += [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/inventory.js',
        ];

        $stock = $this->inventory->stockByOutlet($code);

        $response = $this->render('inventory/detail.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'product' => $product,
            'outlets' => $this->mapOutlets($stock, (int) $user->role, $user->outlet),
            // Legacy let role 1 and 2 adjust; managers only see their own outlet.
            'can_adjust' => (int) $user->role < 3 && $this->permissions->can($user, 'inventory.adjust'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * The "Search Product" screen the rail links to.
     *
     * It is the legacy screen with its legacy filters (`code` is a PREFIX match,
     * `name` is a contains match). The two inputs are now on the page: the rail
     * link carries no parameters, so without them the screen could only ever show
     * every product with no way to narrow it.
     */
    #[Route('/inventory/searchInventory', name: 'inventory_search', methods: ['GET'])]
    public function searchInventory(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        if (!$this->canView($user)) {
            return $this->forbidden();
        }

        $code = trim((string) $request->query->get('code', ''));
        $name = trim((string) $request->query->get('name', ''));
        $token = $this->csrf->token($request);

        $data = $this->payload->shell($user, $this->translator->t('search_product', $user->locale), 'inventory', self::STRINGS);
        $data += ['csrf' => $token, 'pageJs' => ''];

        $response = $this->render('inventory/search.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $this->inventory->searchByCodeName($code, $name),
            'code' => $code,
            'name' => $name,
            'can_view_detail' => (int) $user->role === 1,
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* ---------------------------------------------------------------------- JSON */

    #[Route('/api/inventory', name: 'api_inventory_list', methods: ['GET'])]
    public function jsonList(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->canView($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $term = trim((string) $request->query->get('q', ''));
        $outletId = $this->outletFilter($request->query->get('outlet'));

        if ($term !== '') {
            $rows = $this->inventory->search($term, $outletId);
            $total = \count($rows);
            $page = 1;
            $perPage = max(1, $total);
        } else {
            $perPage = $this->setting->perPage();
            $page = max(1, (int) $request->query->get('page', 1));
            $rows = $this->inventory->page('', $perPage, ($page - 1) * $perPage, $outletId);
            $total = $this->inventory->count('');
        }

        return Json::ok(
            ['products' => array_map(static fn (array $r): array => [
                'code' => (string) $r['code'],
                'name' => (string) $r['name'],
                'qty' => (float) $r['qty'],
                'purchase_price' => (float) $r['purchase_price'],
                'retail_price' => (float) $r['retail_price'],
                'wholesale_price' => (float) ($r['wholesale_price'] ?? 0),
                'last_update' => (string) ($r['last_update'] ?? ''),
            ], $rows)],
            '',
            ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'pages' => max(1, (int) ceil($total / $perPage))]
        );
    }

    /**
     * Add stock for a product, per outlet (legacy `updateInventoryQty`).
     *
     * `qty_<outletId>` values are ADDITIONS. A zero or missing box changes nothing;
     * the write itself goes through `ProductsRepository::addStock()`, which adjusts
     * the oldest row and creates a COMPLETE row when there is none (the legacy
     * insert left out `new_qty`, `new_qty_date` and `updatetime`, so MySQL refused
     * it and the stock row never appeared).
     */
    #[Route('/api/inventory/adjust', name: 'api_inventory_adjust', methods: ['POST'])]
    public function adjust(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'inventory.adjust')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $input = json_decode((string) $request->getContent(), true);
        $input = \is_array($input) ? $input : $request->request->all();

        $code = trim((string) ($input['pcode'] ?? ''));

        if ($code === '' || $this->products->findByCode($code) === null) {
            return Json::fail('That product no longer exists.', [], Json::NOT_FOUND);
        }

        $applied = 0;

        foreach ($this->products->outlets() as $outlet) {
            $key = 'qty_' . $outlet['id'];

            if (!isset($input[$key])) {
                continue;
            }

            $raw = trim((string) $input[$key]);

            if ($raw === '' || !is_numeric($raw) || (float) $raw === 0.0) {
                continue;
            }

            $this->products->addStock($code, (int) $outlet['id'], (float) $raw);
            $applied++;
        }

        if ($applied === 0) {
            return Json::fail('Enter a quantity for at least one outlet.', [], Json::INVALID);
        }

        return Json::ok(
            ['pcode' => $code, 'outlets' => $applied],
            "Stock updated for product $code.",
            [],
            '/inventory/view_detail?pcode=' . rawurlencode($code)
        );
    }

    /* ------------------------------------------------------------------ internals */

    private function canView(SessionUser $user): bool
    {
        return $this->permissions->can($user, 'inventory.view') || $this->permissions->can($user, 'inventory');
    }

    /** `outlet=all` (or nothing) means every outlet; anything else must be a number. */
    private function outletFilter(mixed $raw): ?int
    {
        $raw = trim((string) $raw);

        return ($raw === '' || $raw === 'all' || !ctype_digit($raw)) ? null : (int) $raw;
    }

    /**
     * @param  array<int,float> $stock outlet_id => qty
     * @return list<array<string,mixed>>
     */
    private function mapOutlets(array $stock, int $role, int $userOutlet): array
    {
        // A manager (role >= 3) only adjusts their own outlet; the owner sees all.
        $outlets = $this->products->outlets();

        if ($role !== 1 && $userOutlet > 0) {
            $outlets = array_values(array_filter(
                $outlets,
                static fn (array $o): bool => (int) $o['id'] === $userOutlet
            ) ?: $outlets);
        }

        return array_map(static fn (array $o): array => [
            'id' => (int) $o['id'],
            'name' => (string) $o['name'],
            'qty' => $stock[(int) $o['id']] ?? 0.0,
        ], $outlets);
    }

    private function forbidden(): Response
    {
        return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
    }
}
