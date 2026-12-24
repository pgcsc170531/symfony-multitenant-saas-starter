<?php

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Media\ProductMedia;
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
 * Products — P4.
 *
 * Same URLs as `Products.php` (`/products/list_products`, `/products/addproduct`,
 * `/products/editproduct?id=`, the three category screens) so every existing
 * bookmark, menu entry and help page keeps working. The writes are JSON; the
 * screens paint their first page server-side and Alpine takes over.
 *
 * Two rules that came from real breakage and must survive any refactor:
 *
 *   • a blank expiry date is NULL, and a blank optional price is 0 — sending `''`
 *     to a DATE/DECIMAL column makes MySQL (strict mode) refuse the whole save;
 *   • a product's code is never taken from the request when deleting: the stock
 *     rows key on the code, so a posted code could point at another product.
 */
final class ProductsController extends AbstractController
{
    /**
     * Every label the three product screens can print, listed in one place.
     *
     * A screen asks for exactly the keys it uses. A key that is missing from the
     * pack must fail here, in development, instead of printing `adjust_qty` on a
     * shop's screen (that is the 500 this list prevents).
     */
    private const PRODUCT_STRINGS = [
        'list_products', 'print_price_list', 'add_product', 'edit_product',
        'delete_product', 'search', 'reset', 'expiry_filter', 'all',
        'within_1_month', 'within_2_months', 'within_3_months', 'within_4_months',
        'clear', 'code', 'name', 'category', 'cost', 'wholesale_price',
        'retail_price', 'qty', 'exp_date', 'last_update', 'action', 'edit',
        'print_price_tag', 'no_match_found', 'showing', 'entries', 'previous',
        'next', 'page', 'of', 'loading', 'product_name', 'product_code',
        'product_image', 'product_category', 'select_product_category',
        'purchase_price', 'percentage', 'price', 'auto_code_hint',
        'product_code_hint', 'quantity', 'add', 'back', 'update', 'please_wait',
        'status', 'active', 'inactive', 'adjust_qty', 'current', 'image',
        'inventory_by_outlet', 'inventory_count', 'outlets', 'cancel',
        'expiring_soon',
    ];

    private const CATEGORY_STRINGS = [
        'product_category', 'add_product_category', 'edit_product_category',
        'delete_product_category', 'name', 'status', 'action', 'edit', 'active',
        'inactive', 'no_match_found', 'showing', 'entries', 'previous', 'next',
        'page', 'of', 'add', 'update', 'back', 'please_wait', 'required_field',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly ProductsRepository $products,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly TenantContext $tenant,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly \App\Media\ProductMedia $media,
    ) {
    }

    /* ------------------------------------------------------------------- screens */

    #[Route('/products', name: 'products_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->redirect('/dashboard');
    }

    #[Route('/products/list_products', name: 'products_list', methods: ['GET'])]
    public function listProducts(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        if (!$this->permissions->can($user, 'products.view')) {
            return $this->forbidden();
        }

        $expiry = (int) $request->query->get('expiry', 0);
        $expiry = \in_array($expiry, [1, 2, 3, 4], true) ? $expiry : 0;

        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $rows = $this->products->page($perPage, ($page - 1) * $perPage, $expiry);
        $total = $this->products->count($expiry);

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('list_products', $user->locale), 'products', self::PRODUCT_STRINGS);
        $data += [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/products.js',
            'currency' => $this->setting->currencySymbol(),
        ];

        $response = $this->render('products/list.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => array_map(fn (array $r): array => $this->present($r), $rows),
            'expiry' => $expiry,
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'show_purchase' => true,
            'show_wholesale' => $this->products->showWholesale(),
            'show_expiry' => $this->products->showExpiry(),
            'can_add' => $this->permissions->can($user, 'products.add'),
            'can_edit' => $this->permissions->can($user, 'products.edit'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/products/addproduct', name: 'products_add', methods: ['GET'])]
    public function addProduct(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        if (!$this->permissions->can($user, 'products.add')) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('add_product', $user->locale), 'products', self::PRODUCT_STRINGS);
        $data += [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/products.js',
        ];

        $response = $this->render('products/form.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'mode' => 'add',
            'product' => null,
            'categories' => $this->products->categoriesActive(),
            'outlets' => $this->mapOutlets([]),
            'show_purchase' => true,
            'show_wholesale' => $this->products->showWholesale(),
            'show_expiry' => $this->products->showExpiry(),
            'show_percentage' => $this->products->showPercentage(),
            'round_to_ten' => $this->products->roundRetailToTen(),
            'auto_code' => $this->products->autoProductCode(),
            'can_delete' => false,
            // M0 — product photos are per tenant now: the base URL carries the
            // business's key (`/assets/upload/products/<key>/xsmall/`).
            'thumb_base' => $this->media->baseUrl('xsmall'),
            'thumb_url' => '',
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/products/editproduct', name: 'products_edit', methods: ['GET'])]
    public function editProduct(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        if (!$this->permissions->can($user, 'products.edit')) {
            return $this->forbidden();
        }

        $product = $this->products->find((int) $request->query->get('id', 0));

        if ($product === null) {
            return $this->redirect('/products/list_products');
        }

        $code = (string) $product['code'];
        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('edit_product', $user->locale), 'products', self::PRODUCT_STRINGS);
        $data += [
            'csrf' => $token,
            'pageJs' => '/assets/js/pages/products.js',
        ];

        $response = $this->render('products/form.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'mode' => 'edit',
            'product' => $product,
            'categories' => $this->products->categoriesActive(),
            'outlets' => $this->mapOutlets($this->products->quantitiesByOutlet($code)),
            'show_purchase' => true,
            'show_wholesale' => $this->products->showWholesale(),
            'show_expiry' => $this->products->showExpiry(),
            'show_percentage' => $this->products->showPercentage(),
            'round_to_ten' => $this->products->roundRetailToTen(),
            'auto_code' => false,
            'can_delete' => $this->permissions->can($user, 'products.delete'),
            'thumb_base' => $this->media->baseUrl('xsmall'),
            'thumb_url' => $this->media->url((string) ($product['thumbnail'] ?? ''), $code, 'xsmall'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/products/product_category', name: 'products_categories', methods: ['GET'])]
    public function categories(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        if (!$this->permissions->can($user, 'products.category')) {
            return $this->forbidden();
        }

        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $rows = $this->products->categoryPage($perPage, ($page - 1) * $perPage);
        $total = $this->products->categoryCount();

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('product_category', $user->locale), 'products', self::CATEGORY_STRINGS);
        $data += ['csrf' => $token, 'pageJs' => '/assets/js/pages/products.js'];

        $response = $this->render('products/category_list.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $rows,
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'can_add' => $this->permissions->can($user, 'products.category'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/products/addproductcategory', name: 'products_category_add', methods: ['GET'])]
    public function addCategory(Request $request): Response
    {
        return $this->categoryForm($request, null);
    }

    #[Route('/products/editproductcategory', name: 'products_category_edit', methods: ['GET'])]
    public function editCategory(Request $request): Response
    {
        $id = (int) $request->query->get('id', 0);
        $category = $this->products->categoryFind($id);

        if ($category === null) {
            return $this->redirect('/products/product_category');
        }

        return $this->categoryForm($request, $category);
    }

    /** @param array<string,mixed>|null $category */
    private function categoryForm(Request $request, ?array $category): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        if (!$this->permissions->can($user, 'products.category')) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $title = $this->translator->t($category === null ? 'add_product_category' : 'edit_product_category', $user->locale);
        $data = $this->payload->shell($user, $title, 'products', self::CATEGORY_STRINGS);
        $data += ['csrf' => $token, 'pageJs' => '/assets/js/pages/products.js'];

        $response = $this->render('products/category_form.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'mode' => $category === null ? 'add' : 'edit',
            'category' => $category,
            'can_delete' => (int) $user->role === 1,
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* ---------------------------------------------------------------------- JSON */

    #[Route('/api/products', name: 'api_products_list', methods: ['GET'])]
    public function jsonList(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'products.view')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $term = trim((string) $request->query->get('q', ''));
        $expiry = (int) $request->query->get('expiry', 0);
        $expiry = \in_array($expiry, [1, 2, 3, 4], true) ? $expiry : 0;

        if ($term !== '') {
            // A search is not paginated: the operator typing "milk" wants every
            // match, and the legacy screen behaved the same way.
            $rows = $this->products->search($term);
            $total = \count($rows);
            $page = 1;
            $perPage = max(1, $total);
        } else {
            $perPage = $this->setting->perPage();
            $page = max(1, (int) $request->query->get('page', 1));
            $rows = $this->products->page($perPage, ($page - 1) * $perPage, $expiry);
            $total = $this->products->count($expiry);
        }

        return Json::ok(
            ['products' => array_map(fn (array $r): array => $this->present($r), $rows)],
            '',
            ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'pages' => max(1, (int) ceil($total / $perPage))]
        );
    }

    /** One product with everything the inline edit modal needs. */
    #[Route('/api/products/lookup', name: 'api_products_lookup', methods: ['GET'])]
    public function jsonLookup(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $id = (int) $request->query->get('id', 0);
        $code = trim((string) $request->query->get('code', ''));
        $product = $id > 0 ? $this->products->find($id) : ($code !== '' ? $this->products->findByCode($code) : null);

        if ($product === null) {
            return Json::fail('That product no longer exists.', [], Json::NOT_FOUND);
        }

        return Json::ok([
            'product' => $this->present($product, detailed: true),
            'categories' => $this->products->categoriesActive(),
            'outlets' => $this->mapOutlets($this->products->quantitiesByOutlet((string) $product['code'])),
            'flags' => $this->flags(),
        ]);
    }

    #[Route('/api/products', name: 'api_products_create', methods: ['POST'])]
    public function jsonCreate(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'products.add')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $code = trim((string) ($input['code'] ?? ''));
        $name = trim((string) ($input['name'] ?? ''));
        $category = trim((string) ($input['category'] ?? ''));
        $purchase = trim((string) ($input['purchase'] ?? ''));
        $retail = trim((string) ($input['retail'] ?? ''));

        // Auto-coding only fills an EMPTY box: a scanned barcode is never replaced.
        if ($code === '' && $this->products->autoProductCode()) {
            $code = $this->products->nextProductCode();
        }

        if ($code === '') {
            return Json::fail('Enter the product code printed on the packet.', ['code' => 'Required'], Json::INVALID);
        }

        if (!preg_match('#^[a-zA-Z0-9._-]+$#', $code)) {
            return Json::fail('A product code can only contain letters, numbers, dots, dashes and underscores.', ['code' => 'Invalid'], Json::INVALID);
        }

        $error = $this->validate($name, $category, $purchase, $retail);

        if ($error !== null) {
            return $error;
        }

        if ($this->products->findByCode($code) !== null) {
            return Json::fail("Product code $code is already used by another product.", ['code' => 'Taken'], Json::CONFLICT);
        }

        $id = $this->products->insert([
            'code' => $code,
            'name' => $name,
            'category' => $category,
            'purchase_price' => $this->decimal($purchase),
            'retail_price' => $this->decimal($retail),
            'wholesale_price' => $this->decimal($input['wholesale'] ?? ''),
            'percentage' => $this->decimal($input['percentage'] ?? ''),
            'exp_date' => $this->expiry($input['exp_date'] ?? ''),
            'thumbnail' => 'no_image.jpg',
            'created_user_id' => $user->id,
            'created_datetime' => date('Y-m-d H:i:s'),
            'updated_user_id' => '0',
            'updated_datetime' => '0000-00-00 00:00:00',
            'status' => '1',
            'required_qty' => 0,
            'suppliers' => '',
        ]);

        foreach ($this->products->outlets() as $outlet) {
            $this->products->insertStockRow($code, (int) $outlet['id'], $this->quantityFor($input, (int) $outlet['id']));
        }

        return Json::ok(
            ['product' => $this->present($this->products->find($id) ?? [], detailed: true)],
            "Product $name ($code) added.",
            [],
            '/products/addproduct',
            Json::CREATED
        );
    }

    #[Route('/api/products/{id}', name: 'api_products_update', methods: ['PUT', 'POST'], requirements: ['id' => '\d+'])]
    public function jsonUpdate(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'products.edit')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $existing = $this->products->find($id);

        if ($existing === null) {
            return Json::fail('That product no longer exists.', [], Json::NOT_FOUND);
        }

        $input = $this->body($request);
        $code = trim((string) ($input['code'] ?? $existing['code']));
        $name = trim((string) ($input['name'] ?? ''));
        $category = trim((string) ($input['category'] ?? ''));
        $purchase = trim((string) ($input['purchase'] ?? ''));
        $retail = trim((string) ($input['retail'] ?? ''));

        $error = $this->validate($name, $category, $purchase, $retail);

        if ($error !== null) {
            return $error;
        }

        $update = [
            'name' => $name,
            'category' => $category,
            'purchase_price' => $this->decimal($purchase),
            'retail_price' => $this->decimal($retail),
            'wholesale_price' => $this->decimal($input['wholesale'] ?? ''),
            'exp_date' => $this->expiry($input['exp_date'] ?? ''),
            'updated_user_id' => $user->id,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ];

        if (isset($input['percentage'])) {
            $update['percentage'] = $this->decimal($input['percentage']);
        }

        if (isset($input['status'])) {
            $update['status'] = (string) $input['status'] === '0' ? '0' : '1';
        }

        $this->products->update($id, $update);

        // The qty boxes are ADJUSTMENTS ("add this many"), exactly as before.
        foreach ($this->products->outlets() as $outlet) {
            $add = $this->quantityFor($input, (int) $outlet['id']);

            if ($add !== 0.0) {
                $this->products->addStock((string) $existing['code'], (int) $outlet['id'], $add);
            }
        }

        return Json::ok(
            ['product' => $this->present($this->products->find($id) ?? [], detailed: true)],
            "Product $name ($code) updated."
        );
    }

    #[Route('/api/products/{id}', name: 'api_products_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function jsonDelete(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'products.delete')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $product = $this->products->find($id);

        if ($product === null) {
            return Json::fail('That product no longer exists.', [], Json::NOT_FOUND);
        }

        // The code comes from the ROW, never from the request.
        $this->products->deleteWithStock($id, (string) $product['code']);

        return Json::ok(null, 'Deleted product: ' . (string) $product['name'] . '.');
    }

    /* ---------------------------------------------------------------- categories */

    #[Route('/api/product-categories', name: 'api_product_categories', methods: ['GET'])]
    public function jsonCategories(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $rows = $this->products->categoryPage($perPage, ($page - 1) * $perPage);
        $total = $this->products->categoryCount();

        return Json::ok(
            ['categories' => $rows],
            '',
            ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'pages' => max(1, (int) ceil($total / $perPage))]
        );
    }

    #[Route('/api/product-categories', name: 'api_product_categories_create', methods: ['POST'])]
    public function jsonCategoryCreate(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'products.category')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $name = trim((string) ($this->body($request)['name'] ?? ''));

        if ($name === '') {
            return Json::fail('Enter the category name.', ['name' => 'Required'], Json::INVALID);
        }

        $id = $this->products->categoryInsert($name, $user->id);

        return Json::ok(
            ['category' => $this->products->categoryFind($id)],
            "Category $name added.",
            [],
            '/products/addproductcategory',
            Json::CREATED
        );
    }

    #[Route('/api/product-categories/{id}', name: 'api_product_categories_update', methods: ['PUT', 'POST'], requirements: ['id' => '\d+'])]
    public function jsonCategoryUpdate(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'products.category')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        if ($this->products->categoryFind($id) === null) {
            return Json::fail('That category no longer exists.', [], Json::NOT_FOUND);
        }

        $input = $this->body($request);
        $name = trim((string) ($input['name'] ?? ''));

        if ($name === '') {
            return Json::fail('Enter the category name.', ['name' => 'Required'], Json::INVALID);
        }

        $this->products->categoryUpdate($id, [
            'name' => $name,
            'status' => (string) ($input['status'] ?? '1') === '0' ? '0' : '1',
            'updated_user_id' => $user->id,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ]);

        return Json::ok(['category' => $this->products->categoryFind($id)], "Category $name updated.");
    }

    #[Route('/api/product-categories/{id}', name: 'api_product_categories_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function jsonCategoryDelete(Request $request, int $id): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'products.category')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $category = $this->products->categoryFind($id);

        if ($category === null) {
            return Json::fail('That category no longer exists.', [], Json::NOT_FOUND);
        }

        // Told, not blocked: a shop that wants the category gone gets it gone, and
        // its products simply show no category until they are re-filed.
        $affected = $this->products->categoryProductCount($id);
        $this->products->categoryDelete($id);

        $message = 'Deleted category: ' . (string) $category['name'] . '.';

        if ($affected > 0) {
            $message .= ' ' . $affected . ' product(s) no longer belong to a category.';
        }

        return Json::ok(['affected_products' => $affected], $message);
    }

    /* ------------------------------------------------------------------ internals */

    /**
     * The row the table and the JSON both want, so a row can never look different
     * after a search than it did on first paint.
     *
     * @param  array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function present(array $row, bool $detailed = false): array
    {
        $out = [
            'id' => (int) ($row['id'] ?? 0),
            'code' => (string) ($row['code'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'category' => (string) ($row['category'] ?? ''),
            'category_name' => (string) ($row['category_name'] ?? '') !== '' ? (string) $row['category_name'] : '-',
            'purchase_price' => (float) ($row['purchase_price'] ?? 0),
            'retail_price' => (float) ($row['retail_price'] ?? 0),
            'wholesale_price' => (float) ($row['wholesale_price'] ?? 0),
            'exp_date' => (string) ($row['exp_date'] ?? ''),
            'status' => (string) ($row['status'] ?? ''),
            'qty' => (float) ($row['qty'] ?? 0),
            'last_update' => (string) ($row['last_update'] ?? ''),
        ];

        if ($detailed) {
            $out['percentage'] = (string) ($row['percentage'] ?? '');
            $out['thumbnail'] = (string) ($row['thumbnail'] ?? '');
        }

        return $out;
    }

    /**
     * @param  array<int,float> $quantities outlet_id => qty
     * @return list<array<string,mixed>>
     */
    private function mapOutlets(array $quantities): array
    {
        $out = [];

        foreach ($this->products->outlets() as $outlet) {
            $id = (int) $outlet['id'];
            $out[] = [
                'id' => $id,
                'name' => (string) $outlet['name'],
                'qty' => $quantities[$id] ?? 0.0,
            ];
        }

        return $out;
    }

    /** @return array<string,bool> */
    private function flags(): array
    {
        return [
            'show_wholesale' => $this->products->showWholesale(),
            'show_expiry' => $this->products->showExpiry(),
            'show_percentage' => $this->products->showPercentage(),
            'update_ten' => $this->products->roundRetailToTen(),
        ];
    }

    private function validate(string $name, string $category, string $purchase, string $retail): ?Response
    {
        if ($name === '') {
            return Json::fail('Enter the product name.', ['name' => 'Required'], Json::INVALID);
        }

        if ($category === '') {
            return Json::fail('Choose a product category.', ['category' => 'Required'], Json::INVALID);
        }

        if ($purchase === '' || !is_numeric($purchase)) {
            return Json::fail('Enter the purchase price.', ['purchase' => 'Required'], Json::INVALID);
        }

        if ($retail === '' || !is_numeric($retail)) {
            return Json::fail('Enter the retail price.', ['retail' => 'Required'], Json::INVALID);
        }

        return null;
    }

    /** A blank optional money box means 0, never `''` (strict mode refuses it). */
    private function decimal(mixed $value): string
    {
        $raw = trim((string) $value);

        return ($raw === '' || !is_numeric($raw)) ? '0' : $raw;
    }

    /** A blank expiry date means NULL, never `''` (a DATE column refuses it). */
    private function expiry(mixed $value): ?string
    {
        $raw = trim((string) $value);

        return ($raw === '' || $raw === '0000-00-00') ? null : $raw;
    }

    /** `qty[outletId]` as posted, or `qty` as a map in JSON. */
    private function quantityFor(array $input, int $outletId): float
    {
        $map = $input['qty'] ?? [];

        if (!\is_array($map) || !isset($map[$outletId])) {
            return 0.0;
        }

        $value = trim((string) $map[$outletId]);

        return is_numeric($value) ? (float) $value : 0.0;
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        if (\is_array($data)) {
            return $data;
        }

        return $request->request->all();
    }

    private function forbidden(): Response
    {
        return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
    }
}
