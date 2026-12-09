<?php

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\ReturnRepository;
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
 * Customer returns — P6.
 *
 * A return starts from the sale receipt: the cashier types the receipt id, and the
 * screen shows what that receipt contained so they can pick ONLY the goods coming
 * back. A customer bringing one item back must never turn into a refund of the whole
 * invoice, which is exactly what the legacy screen was rewritten to prevent.
 *
 * The return is an `orders` row with `status = 2` and negative money, plus one
 * `return_items` row per unit. Goods in a sellable condition go back on the shelf;
 * goods that do not are recorded and dropped (see `ReturnRepository`).
 */
final class ReturnorderController extends AbstractController
{
    private const STRINGS = [
        'return_order', 'create_return_order', 'enter_receipt_id', 'search',
        'loading', 'customer', 'outlets', 'grand_total', 'pick_return_items',
        'pick_return_items_help', 'search_sold_items', 'sold', 'already_on_return',
        'pick_at_least_one', 'return_qty_exceeds_sold', 'return_quantity',
        'condition', 'good', 'not_good', 'price', 'amount', 'remove', 'remark',
        'refund_amount', 'total_items', 'submit', 'are_you_confirm_return', 'back',
        'return_order_confirmation', 'print_return_order_receipt', 'product_code',
        'product_name', 'date', 'quantity', 'no_match_found', 'print', 'address',
        'telephone', 'total', 'sale_id',

        // the report
        'return_order_report', 'refund_by', 'refund_method', 'full_refund',
        'partial_refund', 'defective', 'start_date', 'end_date', 'get_report',
        'reset', 'all', 'items', 'export_to_excel', 'sub_total', 'tax_total', 'action', 'tax', 'view',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly ReturnRepository $returns,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly TenantContext $tenant,
        private readonly string $assetDir,
    ) {
    }

    /* ------------------------------------------------------------------- screens */

    /**
     * `/returnorder` is the entry screen, exactly as `Returnorder::index()` was — no
     * redirect, because the menu and every bookmark point at this URL.
     */
    #[Route('/returnorder', name: 'returnorder_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->create($request);
    }

    #[Route('/returnorder/create_return', name: 'returnorder_create', methods: ['GET'])]
    public function create(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canCreate($user)) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('create_return_order', $user->locale), 'return_order', self::STRINGS);
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/return-order.js';

        $response = $this->render('returnorder/create.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'currency' => $this->setting->currencySymbol(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * The receipt a return is being taken against.
     */
    #[Route('/returnorder/get_invoice_json', name: 'returnorder_invoice_json', methods: ['GET'])]
    public function invoiceJson(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->canCreate($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $id = (int) $request->query->get('id', '0');
        $invoice = $id > 0 ? $this->returns->invoice($id) : null;

        if ($invoice === null) {
            return Json::fail('Invoice not found.', [], Json::NOT_FOUND);
        }

        return Json::ok($invoice);
    }

    /**
     * What was just returned, and the slip to print for it.
     */
    #[Route('/returnorder/confirmation', name: 'returnorder_confirmation', methods: ['GET'])]
    public function confirmation(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canCreate($user)) {
            return $this->forbidden();
        }

        $id = (int) $request->query->get('return_id', '0');
        $found = $id > 0 ? $this->returns->find($id) : null;

        if ($found === null) {
            return $this->redirect('/returnorder/create_return');
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('return_order_confirmation', $user->locale), 'return_order', self::STRINGS);

        $response = $this->render('returnorder/confirmation.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'return_row' => $found['order'],
            'items' => $found['items'],
            'currency' => $this->setting->currencySymbol(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * The 80 mm return slip.
     */
    #[Route('/returnorder/printReturn', name: 'returnorder_print', methods: ['GET'])]
    public function printReturn(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canCreate($user)) {
            return $this->forbidden();
        }

        $id = (int) $request->query->get('return_id', '0');
        $found = $id > 0 ? $this->returns->find($id) : null;

        if ($found === null) {
            return $this->redirect('/returnorder/create_return');
        }

        $keys = [
            'return_order', 'address', 'telephone', 'date', 'customer', 'product_code',
            'product_name', 'quantity', 'condition', 'good', 'not_good', 'total_items',
            'sub_total', 'grand_total', 'back', 'print', 'remark',
        ];
        $strings = [];

        foreach ($keys as $key) {
            $strings[$key] = $this->translator->t($key, $user->locale);
        }

        return $this->render('returnorder/print.html.twig', [
            'brand' => 'Salepoint',
            'locale' => $user->locale,
            'dir' => $user->locale === 'arabic' ? 'rtl' : 'ltr',
            'strings' => $strings,
            'return_row' => $found['order'],
            'items' => $found['items'],
            'currency' => $this->setting->currencySymbol(),
            'css_ver' => $this->cssVersion(),
        ]);
    }

    /**
     * Returns inside a date range — what came back, what it was worth, and how much
     * of it the shop could not put back on the shelf.
     */
    #[Route('/returnorder/return_report', name: 'returnorder_report', methods: ['GET'])]
    public function report(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canCreate($user)) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('return_order_report', $user->locale), 'return_order', self::STRINGS);
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/return-order.js';

        $response = $this->render('returnorder/report.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'currency' => $this->setting->currencySymbol(),
            'outlets_list' => $this->outlets((int) $user->role === 1 ? null : (int) $user->outlet),
            'payment_methods' => $this->paymentMethods(),
            'today' => date('Y-m-d'),
            'is_owner' => (int) $user->role === 1,
            'own_outlet' => (int) $user->outlet,
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* ---------------------------------------------------------------------- JSON */

    /**
     * Record the return. The money comes from the receipt's own prices, never from
     * the browser; the quantity can never exceed what that receipt sold.
     */
    #[Route('/api/return-orders', name: 'api_return_orders_create', methods: ['POST'])]
    public function jsonCreate(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->canCreate($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $saleId = (int) ($input['sale_id'] ?? 0);
        $invoice = $saleId > 0 ? $this->returns->invoice($saleId) : null;

        if ($invoice === null) {
            return Json::fail('Invoice not found.', [], Json::NOT_FOUND);
        }

        $posted = $input['items'] ?? [];

        if (!\is_array($posted) || $posted === []) {
            return Json::fail('Pick at least one item to return.', ['items' => 'Required'], Json::INVALID);
        }

        $ceiling = $this->returns->soldCeiling($invoice['items']);
        $lines = [];

        foreach ($posted as $row) {
            if (!\is_array($row)) {
                continue;
            }

            $code = (string) ($row['code'] ?? '');
            $qty = (float) ($row['qty'] ?? 0);
            $condition = (string) ($row['condition'] ?? '2');

            if ($qty <= 0) {
                continue;
            }

            if (!isset($ceiling[$code])) {
                return Json::fail('That product is not on this receipt.', ['code' => $code], Json::CONFLICT);
            }

            if ($qty > $ceiling[$code]) {
                return Json::fail(
                    'You cannot return more than the receipt sold.',
                    ['qty' => $code],
                    Json::CONFLICT
                );
            }

            $lines[] = ['code' => $code, 'qty' => $qty, 'condition' => $condition === '1' ? '1' : '2'];
        }

        if ($lines === []) {
            return Json::fail('Pick at least one item to return.', ['items' => 'Required'], Json::INVALID);
        }

        // The goods came out of the outlet the sale was taken in; if the operator has
        // no outlet of their own, that is where they must go back.
        $outletId = (int) $user->outlet > 0 ? (int) $user->outlet : (int) $invoice['outlet_id'];

        $result = $this->returns->create(
            $invoice,
            $lines,
            trim((string) ($input['remark'] ?? '')),
            $outletId,
            $user->id
        );

        return Json::ok(
            $result + ['confirmation_url' => '/returnorder/confirmation?return_id=' . $result['id']],
            'Successfully Created Return Order.',
            [],
            '/returnorder/confirmation?return_id=' . $result['id'],
            Json::CREATED
        );
    }

    #[Route('/returnorder/return_report_json', name: 'returnorder_report_json', methods: ['GET'])]
    public function reportJson(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->canCreate($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $start = trim((string) $request->query->get('start_date', ''));
        $end = trim((string) $request->query->get('end_date', ''));

        if ($this->day($start) === null || $this->day($end) === null) {
            return Json::fail('Please select a date range!', ['start_date' => 'Required'], Json::INVALID);
        }

        $outlet = (string) $request->query->get('outlet', '');
        $paid = (string) $request->query->get('paid', '');

        // A branch operator may only report on their own outlet, whatever the URL says.
        $outletId = (int) $user->role === 1 ? (int) $outlet : (int) $user->outlet;
        $paidId = (int) $paid;

        $dateFormat = (string) $this->setting->get('datetime_format', 'Y-m-d');

        return Json::ok($this->returns->report(
            $start,
            $end,
            $outletId > 0 ? $outletId : 0,
            $paidId > 0 ? $paidId : 0,
            $dateFormat
        ));
    }

    /* ------------------------------------------------------------------ internals */

    private function canCreate(SessionUser $user): bool
    {
        return $this->permissions->can($user, 'return_order.create')
            || $this->permissions->can($user, 'return_order.view')
            || $this->permissions->can($user, 'return_order');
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

    /** A posted date as Y-m-d, or null when it is missing or not a real date. */
    private function day(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        $stamp = strtotime($value);

        return $stamp === false ? null : date('Y-m-d', $stamp);
    }

    /** @return list<array<string,mixed>> */
    private function outlets(?int $only): array
    {
        if ($only !== null && $only > 0) {
            return $this->tenant->db()->fetchAllAssociative(
                'SELECT id, name FROM outlets WHERE id = ? ORDER BY name ASC',
                [$only]
            );
        }

        return $this->tenant->db()->fetchAllAssociative('SELECT id, name FROM outlets ORDER BY name ASC');
    }

    /** @return list<array<string,mixed>> */
    private function paymentMethods(): array
    {
        try {
            return $this->tenant->db()->fetchAllAssociative('SELECT id, name FROM payment_method ORDER BY name ASC');
        } catch (\Throwable) {
            return [];
        }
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
