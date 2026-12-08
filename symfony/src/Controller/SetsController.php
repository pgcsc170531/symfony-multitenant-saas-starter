<?php

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\ProductsRepository;
use App\Repository\SetRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Collection sets — the office view (P4).
 *
 * A set owns no stock and no price: it is a membership list of real products, it
 * sells at the sum of their prices, and the members' own inventory is what moves.
 * Availability comes from `SetRepository::forOutlet()`, the same call the till
 * tiles use, so the office and the counter can never disagree.
 *
 * Ported from `Products::sets()` + `set_json()` + `set_product_search()` +
 * `set_save()` + `set_toggle()` + `set_delete()`.
 */
final class SetsController extends AbstractController
{
    private const STRINGS = [
        'collection_sets', 'products', 'set_name', 'set_code', 'set_members',
        'sets_available', 'sellable', 'not_sellable', 'inactive', 'active',
        'why_not_sellable', 'required_per_set', 'in_stock', 'sets_supported',
        'shortfall', 'fix_set', 'disable', 'delete', 'add_set', 'edit', 'action',
        'status', 'name', 'qty', 'total', 'submit', 'cancel', 'product_category',
        'description', 'optional', 'add_member', 'search_product', 'no_match_found',
        'set_not_a_product_hint', 'set_code_hint', 'outlet', 'sets_sellable',
        'sets_need_attention', 'sets_disabled_count', 'no_sets_yet', 'loading',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly SetRepository $sets,
        private readonly ProductsRepository $products,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly TenantContext $tenant,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    /* ------------------------------------------------------------------- screen */

    #[Route('/products/sets', name: 'products_sets', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        if (!$this->setsEnabled()) {
            return $this->redirect('/products/list_products');
        }

        $outletId = $this->outletFor((int) $request->query->get('outlet', 0));
        $sets = array_values($this->sets->forOutlet($outletId));

        $sellable = 0;
        $attention = 0;
        $disabled = 0;

        foreach ($sets as $set) {
            if ((int) $set['status'] !== 1) {
                $disabled++;
            } elseif ($set['sellable']) {
                $sellable++;
            } else {
                $attention++;
            }
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('collection_sets', $user->locale), 'products', self::STRINGS);
        $data += [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/products.js',
        ];

        $response = $this->render('products/sets.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'sets' => $sets,
            'counts' => ['sellable' => $sellable, 'attention' => $attention, 'disabled' => $disabled],
            'outlets' => $this->products->outlets(),
            'outlet_id' => $outletId,
            'categories' => $this->products->categoriesActive(),
            'currency' => $this->setting->currencySymbol(),
            'can_manage' => $this->canManage($user),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* --------------------------------------------------------------------- JSON */

    #[Route('/api/sets/lookup', name: 'api_sets_lookup', methods: ['GET'])]
    public function lookup(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->setsEnabled()) {
            return Json::fail('Collection sale is not enabled in the business profile.', [], Json::FORBIDDEN);
        }

        $id = (int) $request->query->get('id', 0);
        $outletId = $this->outletFor((int) $request->query->get('outlet_id', 0));

        $set = [
            'id' => 0,
            'code' => '',
            'name' => '',
            'description' => '',
            'category' => '',
            'status' => 1,
            'members' => [],
        ];

        if ($id > 0) {
            $row = $this->sets->find($id);

            if ($row === null) {
                return Json::fail('That set no longer exists.', [], Json::NOT_FOUND);
            }

            $detail = $this->sets->detail($id, $outletId);

            $set = [
                'id' => (int) $row['id'],
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'description' => (string) ($row['description'] ?? ''),
                'category' => (string) ($row['category'] ?? ''),
                'status' => (int) $row['status'],
                'members' => [],
            ];

            if ($detail !== null) {
                $set['sets_available'] = $detail['sets_available'];
                $set['sellable'] = $detail['sellable'];
                $set['reason'] = $detail['reason'];

                foreach ($detail['members'] as $m) {
                    $set['members'][] = [
                        'pcode' => $m['pcode'],
                        'name' => $m['name'],
                        'qty' => $m['required_qty'],
                        'retail' => $m['retail'],
                        'in_stock' => $m['in_stock'],
                        'sets_supported' => $m['sets_supported'],
                        'short' => $m['short'],
                        'active' => $m['active'],
                    ];
                }
            }
        }

        return Json::ok([
            'set' => $set,
            'can_manage' => $this->canManage($user),
        ]);
    }

    #[Route('/api/sets/products', name: 'api_sets_products', methods: ['GET'])]
    public function productSearch(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->setsEnabled()) {
            return Json::fail('Collection sale is not enabled in the business profile.', [], Json::FORBIDDEN);
        }

        $rows = $this->sets->productChoices(
            (string) $request->query->get('term', ''),
            $this->outletFor((int) $request->query->get('outlet_id', 0))
        );

        return Json::ok([
            'products' => array_map(static fn (array $r): array => [
                'code' => (string) $r['code'],
                'name' => (string) $r['product_name'],
                'price' => (float) $r['retail_price'],
                'in_stock' => (float) $r['in_stock'],
            ], $rows),
        ]);
    }

    #[Route('/api/sets', name: 'api_sets_save', methods: ['POST'])]
    public function save(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->canManage($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $id = (int) ($input['id'] ?? 0);
        $name = trim((string) ($input['name'] ?? ''));
        $code = trim((string) ($input['code'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $category = trim((string) ($input['category'] ?? ''));
        $status = (string) ($input['status'] ?? '1') === '0' ? 0 : 1;

        if ($name === '') {
            return Json::fail('Please give the set a name.', ['name' => 'Required'], Json::INVALID);
        }

        if ($code === '') {
            $code = $this->sets->nextCode($name);
        }

        if ($this->sets->codeTaken($code, $id)) {
            return Json::fail('That code is already used by a product or another set. Please choose another.', ['code' => 'Taken'], Json::CONFLICT);
        }

        // Members: duplicates collapse into added quantities, and every code is
        // re-checked against the products table — the browser is never trusted.
        $members = [];
        $codes = $input['member_code'] ?? [];
        $qtys = $input['member_qty'] ?? [];

        if (\is_array($codes)) {
            foreach ($codes as $i => $rawCode) {
                $memberCode = trim(strip_tags((string) $rawCode));

                if ($memberCode === '') {
                    continue;
                }

                $qty = isset($qtys[$i]) ? (int) $qtys[$i] : 1;
                $members[$memberCode] = ($members[$memberCode] ?? 0) + max(1, $qty);
            }
        }

        if ($members === []) {
            return Json::fail('A set needs at least one item. Search and add the products that make up the set.', [], Json::INVALID);
        }

        foreach (array_keys($members) as $memberCode) {
            if ($this->products->findByCode($memberCode) === null) {
                return Json::fail('This item is not in your products any more: ' . $memberCode . '. Remove it from the set.', [], Json::INVALID);
            }
        }

        if ($id > 0 && $this->sets->find($id) === null) {
            return Json::fail('That set no longer exists.', [], Json::NOT_FOUND);
        }

        $savedId = $this->sets->save($id, [
            'code' => $code,
            'name' => $name,
            'description' => $description === '' ? null : $description,
            'category' => $category === '' ? null : (int) $category,
            'status' => $status,
        ], $members, $user->id);

        return Json::ok(['id' => $savedId, 'code' => $code], 'Set saved.');
    }

    #[Route('/api/sets/{id}/toggle', name: 'api_sets_toggle', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function toggle(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->canManage($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $status = (string) ($this->body($request)['status'] ?? '1') === '0' ? 0 : 1;

        if (!$this->sets->toggle($id, $status, $user->id)) {
            return Json::fail('That set no longer exists.', [], Json::NOT_FOUND);
        }

        return Json::ok(['id' => $id, 'status' => $status], $status === 1 ? 'Set enabled.' : 'Set disabled.');
    }

    #[Route('/api/sets/{id}', name: 'api_sets_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->canManage($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        if (!$this->sets->remove($id)) {
            return Json::fail('That set no longer exists.', [], Json::NOT_FOUND);
        }

        return Json::ok(['id' => $id], 'Set deleted.');
    }

    /* ------------------------------------------------------------------ internals */

    private function setsEnabled(): bool
    {
        return $this->sets->enabled();
    }

    /** Who may define/edit/delete a set (selling one is a till permission). */
    private function canManage(\App\Security\SessionUser $user): bool
    {
        return $this->permissions->can($user, 'collection_sale_manage');
    }

    /** The outlet this screen reports on: the asked one, else the user's, else the first. */
    private function outletFor(int $requested): int
    {
        if ($requested > 0) {
            return $requested;
        }

        $outlets = $this->products->outlets();

        return $outlets === [] ? 0 : (int) $outlets[0]['id'];
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }
}
