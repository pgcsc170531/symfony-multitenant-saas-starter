<?php

declare(strict_types=1);

namespace App\Controller;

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
 * F4.4 — Product printing and photos.
 *
 * Port of `Products::print_label()`, `Products::printBarcode()`,
 * `Products::print_price_list()` and the product-image upload. Print screens
 * are standalone documents (they open in a new window and print themselves);
 * the photo endpoint is JSON and never touches `site_setting.site_logo`.
 */
final class ProductPrintController extends AbstractController
{
    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly ProductsRepository $products,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly TenantContext $tenant,
        private readonly ProductMedia $media,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly string $assetDir,
    ) {
    }

    #[Route('/products/print_label', name: 'products_print_label', methods: ['GET'])]
    public function label(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'products.view')) {
            return $this->forbidden();
        }

        $perPage = max(1, $this->setting->perPage());
        $page = max(1, (int) $request->query->get('page', 1));
        $total = (int) ($this->tenant->db()->fetchOne('SELECT COUNT(*) FROM products') ?: 0);
        $rows = $this->tenant->db()->fetchAllAssociative(
            'SELECT * FROM products ORDER BY id DESC LIMIT ' . $perPage
            . ' OFFSET ' . (($page - 1) * $perPage)
        );

        foreach ($rows as &$row) {
            $row['barcode_svg'] = $this->media->barcodeSvg((string) $row['code']);
            $row['shown_price'] = number_format((float) ($row['retail_price'] ?? 0), 2, '.', '');
        }
        unset($row);

        $strings = $this->strings($user, [
            'print_product_label', 'print_label_header', 'print', 'back', 'dashboard',
            'product_name', 'product_code', 'retail_price', 'no_records',
        ]);

        return $this->render('products/print_label.html.twig', [
            'brand' => 'Salepoint',
            'locale' => $user->locale,
            'dir' => $user->locale === 'arabic' ? 'rtl' : 'ltr',
            'strings' => $strings,
            'site_name' => (string) $this->setting->get('site_name', ''),
            'currency' => $this->setting->currencySymbol(),
            'rows' => $rows,
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'from' => $total === 0 ? 0 : (($page - 1) * $perPage) + 1,
            'to' => min($total, $page * $perPage),
            'css_ver' => $this->cssVersion(),
        ]);
    }

    #[Route('/products/printBarcode', name: 'products_print_barcode', methods: ['GET'])]
    #[Route('/products/printbarcode', name: 'products_print_barcode_lower', methods: ['GET'])]
    public function barcode(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'products.view')) {
            return $this->forbidden();
        }

        $code = trim((string) $request->query->get('pcode', ''));
        $id = (int) $request->query->get('id', '0');
        $product = null;

        if ($code !== '') {
            $product = $this->products->findByCode($code);
        } elseif ($id > 0) {
            $product = $this->products->find($id);
        }

        if ($product === null) {
            return $this->redirect('/products/list_products');
        }

        $outletName = '';

        if ((int) $user->outlet > 0) {
            try {
                $outletName = (string) ($this->tenant->db()->fetchOne(
                    'SELECT name FROM outlets WHERE id = ? LIMIT 1',
                    [(int) $user->outlet]
                ) ?: '');
            } catch (\Throwable) {
                $outletName = '';
            }
        }

        if ($outletName === '') {
            $outletName = (string) $this->setting->get('site_name', '');
        }

        $strings = $this->strings($user, [
            'print_price_tag', 'print_product_label', 'print', 'close',
            'product_name', 'product_code', 'retail_price',
        ]);

        return $this->render('products/print_barcode.html.twig', [
            'brand' => 'Salepoint',
            'locale' => $user->locale,
            'dir' => $user->locale === 'arabic' ? 'rtl' : 'ltr',
            'strings' => $strings,
            'outlet_name' => $outletName,
            'product' => $product,
            'barcode_svg' => $this->media->barcodeSvg((string) $product['code']),
            'shown_price' => number_format((float) ($product['retail_price'] ?? 0), 2, '.', ','),
            'currency' => $this->setting->currencySymbol(),
            'css_ver' => $this->cssVersion(),
        ]);
    }

    #[Route('/products/print_price_list', name: 'products_print_price_list', methods: ['GET'])]
    public function priceList(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'products.view')) {
            return $this->forbidden();
        }

        $rows = $this->tenant->db()->fetchAllAssociative(
            'SELECT p.id, p.name, p.code, p.category, p.wholesale_price, p.retail_price,
                    c.name AS category_name
               FROM products p
          LEFT JOIN category c ON c.id = p.category
              ORDER BY c.name ASC, p.name ASC'
        );

        $strings = $this->strings($user, [
            'print_price_list', 'print', 'name', 'category', 'wholesale_price',
            'retail_price', 'no_records',
        ]);

        return $this->render('products/print_price_list.html.twig', [
            'brand' => 'Salepoint',
            'locale' => $user->locale,
            'dir' => $user->locale === 'arabic' ? 'rtl' : 'ltr',
            'strings' => $strings,
            'site_name' => (string) $this->setting->get('site_name', ''),
            'currency' => $this->setting->currencySymbol(),
            'date' => date('Y-m-d'),
            'rows' => $rows,
            'show_wholesale' => $this->products->showWholesale(),
            'css_ver' => $this->cssVersion(),
        ]);
    }

    #[Route(
        '/api/products/{id}/image',
        name: 'api_products_image',
        methods: ['POST'],
        requirements: ['id' => '\d+']
    )]
    public function upload(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'products.edit')
            && !$this->permissions->can($user, 'products.add')) {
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

        $file = $request->files->get('uploadFile') ?? $request->files->get('image');

        if ($file === null) {
            return Json::fail('Choose an image to upload.', ['uploadFile' => 'Required'], Json::INVALID);
        }

        try {
            $stored = $this->media->store($file, (string) $product['code']);
        } catch (\RuntimeException $e) {
            return Json::fail($e->getMessage(), ['uploadFile' => 'Invalid'], Json::INVALID);
        }

        $this->products->update($id, ['thumbnail' => $stored['filename']]);

        return Json::ok([
            'product' => [
                'id' => $id,
                'code' => (string) $product['code'],
                'thumbnail' => $stored['filename'],
            ],
            'thumbnail' => $stored['filename'],
            'url' => $stored['url'],
            'xsmall_url' => $stored['xsmall_url'],
            'small_url' => $stored['small_url'],
        ], 'Product image updated.');
    }

    /* ------------------------------------------------------------------ internals */

    /** @param list<string> $keys @return array<string,string> */
    private function strings(SessionUser $user, array $keys): array
    {
        $out = [];

        foreach ($keys as $key) {
            $out[$key] = $this->translator->t($key, $user->locale);
        }

        return $out;
    }

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        return $this->locale->apply($user, $request);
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