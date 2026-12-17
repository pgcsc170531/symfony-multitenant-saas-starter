<?php

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\ProductsRepository;
use App\Repository\PurchaseOrderRepository;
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
 * Purchase orders — P5, first slice: list, create, edit, view, receive, settle,
 * delete.
 *
 * Same URLs as `Purchase_order.php`; the writes are JSON. The order of business is
 * the shop's own: an order is created (status 2), edited while it waits, then
 * received — partly or in full — which is the only moment prices and stock move.
 * Receiving the last line closes the order, writes the totals and posts the
 * supplier payable; paying it posts the matching credit.
 */
final class PurchaseOrderController extends AbstractController
{
    private const STRINGS = [
        'purchase_order', 'create_purchase_order', 'purchase_order_number',
        'suppliers', 'supplier', 'outlets', 'outlet', 'created_date', 'note',
        'choose_outlet', 'choose_supplier', 'status', 'action', 'edit', 'view',
        'receive', 'delete', 'created', 'checked_by_audit', 'received_instock',
        'edited', 'print_purchase_order', 'print', 'back', 'total', 'showing',
        'entries', 'previous', 'next', 'page', 'of', 'no_match_found', 'search',
        'product_name', 'product_code', 'order_qty', 'ordered_quantity',
        'received_quantity', 'each_cost', 'waiting_from_supplier', 'discount_amount',
        'tax', 'totat_payable', 'update_purchase_order', 'edit_po_before_sent',
        'sent_to_supplier', 'purchase_order_status', 'receive_from_supplier',
        'paid_question', 'paid_question_help', 'paid_in_full', 'not_paid_later',
        'payment_method', 'payment_date', 'pay_supplier', 'done', 'submit', 'update',
        'cancel', 'loading', 'quantity', 'price', 'cost', 'exp_date',
        'wholesale_price', 'add', 'remove', 'search_product_by_namecode', 'code',
        'name', 'total_quantity', 'save', 'close', 'purchase_order_report',
        'po_purchase_value', 'po_sales_value', 'gross_margin', 'start_date',
        'end_date', 'get_report', 'reset', 'purchase_product_report',
        'sales_price', 'last_received', 'total_sales_value', 'total_cost',
        'received_quantity', 'unit_cost', 'all', 'supplied_by',

        // return purchase orders
        'return_purchase_order', 'return_po_number', 'return_po_amount',
        'add_return_po', 'enter_po_number', 'return_qty', 'enter_return_qty',
        'success_status', 'delete',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly PurchaseOrderRepository $orders,
        private readonly ProductsRepository $products,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly TenantContext $tenant,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly string $assetDir,
    ) {
    }

    /* ------------------------------------------------------------------- screens */

    #[Route('/purchase_order', name: 'purchase_order_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->redirect('/purchase_order/po_view');
    }

    #[Route('/purchase_order/po_view', name: 'purchase_order_list', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->can($user)) {
            return $this->forbidden();
        }

        // Role 1 sees every outlet; everyone else sees their own.
        $outletId = (int) $user->role === 1 ? null : ($user->outlet > 0 ? $user->outlet : null);

        $search = trim((string) $request->query->get('q', ''));
        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $rows = $this->orders->page($search, $perPage, ($page - 1) * $perPage, $outletId);
        $total = $this->orders->count($search, $outletId);

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'purchase_order', $token);

        $response = $this->render('purchase_order/list.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $rows,
            'search' => $search,
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'page_total' => $this->orders->totalValue($search, $outletId),
            'currency' => $this->setting->currencySymbol(),
            'role' => (int) $user->role,
            'can_create' => $this->can($user),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/purchase_order/create_purchase_order', name: 'purchase_order_create', methods: ['GET'])]
    public function create(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->can($user)) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'create_purchase_order', $token);

        $response = $this->render('purchase_order/form.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'mode' => 'create',
            'order' => null,
            'lines' => [],
            'suppliers' => $this->orders->suppliers(),
            'outlets' => $this->orders->outlets(),
            'po_number' => (string) random_int(100000000, 999999999),
            'today' => date('Y-m-d'),
            'default_outlet' => $user->outlet,
            'show_wholesale' => $this->products->showWholesale(),
            'show_expiry' => $this->products->showExpiry(),
            'can_edit' => true,
            'can_delete' => false,
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/purchase_order/editpo', name: 'purchase_order_edit', methods: ['GET'])]
    public function edit(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->can($user)) {
            return $this->forbidden();
        }

        $order = $this->orders->find((int) $request->query->get('id', 0));

        if ($order === null) {
            return $this->redirect('/purchase_order/po_view');
        }

        // A received order is history: its lines, prices and stock are done.
        $canEdit = (int) $order['status'] !== PurchaseOrderRepository::RECEIVED;

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'update_purchase_order', $token);

        $response = $this->render('purchase_order/form.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'mode' => 'edit',
            'order' => $order,
            'lines' => $this->orders->items((int) $order['id']),
            'suppliers' => $this->orders->suppliers(),
            'outlets' => $this->orders->outlets(),
            'po_number' => (string) $order['po_number'],
            'today' => (string) $order['po_date'],
            'default_outlet' => (int) $order['outlet_id'],
            'show_wholesale' => $this->products->showWholesale(),
            'show_expiry' => $this->products->showExpiry(),
            'can_edit' => $canEdit,
            'can_delete' => $canEdit && $this->mayDelete($user, (int) $order['status']),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/purchase_order/viewpo', name: 'purchase_order_view', methods: ['GET'])]
    public function view(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->can($user)) {
            return $this->forbidden();
        }

        $order = $this->orders->find((int) $request->query->get('id', 0));

        if ($order === null) {
            return $this->redirect('/purchase_order/po_view');
        }

        // The legacy view recomputed the sale value on every GET. That write is a
        // repair, not a feature; it happens once, here, and only for a received
        // order whose stored value is stale.
        $saleValue = (float) $order['sale_value'];

        if ((int) $order['status'] === PurchaseOrderRepository::RECEIVED) {
            $saleValue = $this->orders->refreshSaleValue((int) $order['id']);
        }

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'purchase_order', $token);

        $response = $this->render('purchase_order/detail.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'order' => $order,
            'lines' => $this->orders->items((int) $order['id']),
            'sale_value' => $saleValue,
            'currency' => $this->setting->currencySymbol(),
            'payable' => $this->orders->payable((int) $order['id']),
            'can_receive' => (int) $order['status'] !== PurchaseOrderRepository::RECEIVED,
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/purchase_order/receivepo', name: 'purchase_order_receive', methods: ['GET'])]
    public function receiveScreen(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->can($user)) {
            return $this->forbidden();
        }

        $context = $this->orders->receiveContext((int) $request->query->get('id', 0));

        if ($context === null) {
            return $this->redirect('/purchase_order/po_view');
        }

        if ((int) $context['po']['status'] === PurchaseOrderRepository::RECEIVED) {
            return $this->redirect('/purchase_order/viewpo?id=' . (int) $context['po']['id']);
        }

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'receive_from_supplier', $token);

        $response = $this->render('purchase_order/receive.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'order' => $context['po'],
            'lines' => $context['items'],
            'tax_percent' => $context['tax'],
            'currency' => $this->setting->currencySymbol(),
            'show_wholesale' => $this->products->showWholesale(),
            'show_expiry' => $this->products->showExpiry(),
            'payment_methods' => $this->orders->paymentMethods(),
            'today' => date('Y-m-d'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/purchase_order/report', name: 'purchase_order_report', methods: ['GET'])]
    public function reportScreen(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->can($user)) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'purchase_order_report', $token);

        $response = $this->render('purchase_order/report.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'today' => date('Y-m-d'),
            'month_start' => date('Y-m-01'),
            'currency' => $this->setting->currencySymbol(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/purchase_order/product_report', name: 'purchase_order_product_report', methods: ['GET'])]
    public function productReportScreen(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->can($user)) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'purchase_product_report', $token);

        $response = $this->render('purchase_order/product_report.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'today' => date('Y-m-d'),
            'month_start' => date('Y-m-01'),
            'currency' => $this->setting->currencySymbol(),
            'suppliers' => $this->orders->suppliers(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * The printable purchase order (A4, opened in its own window and printed) — the
     * same document the legacy `po_print.php` draws: shop name and status, the
     * supplier block, the ship-to block, the lines with cost and price, then the
     * money block and the signature lines.
     *
     * A printed order is a promise, so it reads the order's own stored figures.
     */
    #[Route('/purchase_order/exportPurchaseOrder', name: 'purchase_order_print', methods: ['GET'])]
    public function printOrder(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->can($user)) {
            return $this->forbidden();
        }

        $id = (int) $request->query->get('id', '0');
        $order = $id > 0 ? $this->orders->find($id) : null;

        if ($order === null) {
            return $this->redirect('/purchase_order/po_view');
        }

        $items = $this->orders->items($id);
        $dateFormat = (string) $this->setting->get('datetime_format', 'Y-m-d');
        $stamp = strtotime((string) $order['po_date']);
        $shownDate = $stamp === false ? (string) $order['po_date'] : date($dateFormat, $stamp);

        // Sales value is what the goods are worth at the shop's own prices; the
        // margin is that minus what the order costs. Printed, not recomputed later.
        $salesValue = 0.0;

        foreach ($items as $item) {
            $salesValue += (float) $item['received_qty'] * (float) $item['price'];
        }

        $keys = [
            'purchase_order_received', 'suppliers', 'purchase_order_number',
            'created_date', 'ship_to', 'note', 'telephone', 'fax', 'email',
            'product_code', 'product_name', 'ordered_quantity', 'received_quantity',
            'each_cost', 'each_price', 'discount_amount', 'total', 'tax',
            'totat_payable', 'sales_value', 'gross_margin', 'received_by',
            'authorized_by', 'signature', 'print', 'outlets', 'created',
            'sent_to_supplier', 'received_from_supplier',
        ];
        $strings = [];

        foreach ($keys as $key) {
            $strings[$key] = $this->translator->t($key, $user->locale);
        }

        $receivedBy = '';

        if ((int) $order['received_user_id'] > 0) {
            $name = $this->tenant->db()->fetchOne(
                'SELECT fullname FROM users WHERE id = ? LIMIT 1',
                [(int) $order['received_user_id']]
            );
            $receivedBy = $name === false ? '' : (string) $name;
        }

        $supplierTax = $this->tenant->db()->fetchOne(
            'SELECT tax FROM suppliers WHERE id = ? LIMIT 1',
            [(int) $order['supplier_id']]
        );

        return $this->render('purchase_order/print.html.twig', [
            'brand' => 'Salepoint',
            'locale' => $user->locale,
            'dir' => $user->locale === 'arabic' ? 'rtl' : 'ltr',
            'strings' => $strings,
            'order' => $order,
            'items' => $items,
            'shown_date' => $shownDate,
            'received_by' => $receivedBy,
            'supplier_tax' => $supplierTax === false ? 0.0 : (float) $supplierTax,
            'sales_value' => round($salesValue, 2),
            'shop' => [
                'name' => (string) $this->setting->get('site_name', ''),
                'logo' => (string) $this->setting->get('site_logo', ''),
            ],
            'currency' => $this->setting->currencySymbol(),
            'css_ver' => $this->cssVersion(),
        ]);
    }

    /* ------------------------------------------------------ return purchase orders */

    /**
     * Every return already recorded. Same list as the legacy screen: number,
     * supplier, date, value, status, view.
     */
    #[Route('/purchase_order/return_po_view', name: 'purchase_order_return_list', methods: ['GET'])]
    public function returnList(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canReturn($user)) {
            return $this->forbidden();
        }

        $perPage = $this->setting->perPage();
        $page = max(1, (int) $request->query->get('page', 1));
        $rows = $this->orders->returnPage($perPage, ($page - 1) * $perPage);
        $total = $this->orders->returnCount();
        $dateFormat = (string) $this->setting->get('datetime_format', 'Y-m-d');

        $presented = array_map(function (array $row) use ($dateFormat): array {
            $stamp = strtotime((string) $row['po_date']);
            $row['shown_date'] = $stamp === false ? (string) $row['po_date'] : date($dateFormat, $stamp);

            return $row;
        }, $rows);

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'return_purchase_order', $token);

        $response = $this->render('purchase_order/return_list.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $presented,
            'page' => $page,
            'page_count' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
            'grand_total' => $this->orders->returnTotal(),
            'currency' => $this->setting->currencySymbol(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * The return entry screen: type the purchase order number, pick what came back,
     * correct the cost if it was wrong, submit.
     */
    #[Route('/purchase_order/return_purchase_order', name: 'purchase_order_return_create', methods: ['GET'])]
    public function returnCreate(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canReturn($user)) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'return_purchase_order', $token);

        $response = $this->render('purchase_order/return_form.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'currency' => $this->setting->currencySymbol(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/purchase_order/return_viewpo', name: 'purchase_order_return_detail', methods: ['GET'])]
    public function returnDetail(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->canReturn($user)) {
            return $this->forbidden();
        }

        $id = (int) $request->query->get('id', '0');
        $return = $id > 0 ? $this->orders->findReturn($id) : null;

        if ($return === null) {
            return $this->redirect('/purchase_order/return_po_view');
        }

        $dateFormat = (string) $this->setting->get('datetime_format', 'Y-m-d');
        $stamp = strtotime((string) $return['po_date']);
        $shownDate = $stamp === false ? (string) $return['po_date'] : date($dateFormat, $stamp);

        $token = $this->csrf->token($request);
        $data = $this->shell($user, 'return_purchase_order', $token);

        $response = $this->render('purchase_order/return_detail.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'return' => $return,
            'items' => $this->orders->returnItems($id),
            'shown_date' => $shownDate,
            'currency' => $this->setting->currencySymbol(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * The order behind a typed PO number, with its lines — what the return screen
     * loads before it will accept anything.
     */
    #[Route('/api/purchase-orders/lookup', name: 'api_purchase_order_lookup', methods: ['GET'])]
    public function jsonLookup(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->canReturn($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $number = trim((string) $request->query->get('po_number', ''));

        if ($number === '') {
            return Json::fail('Please enter the Purchase Order Number.', ['po_number' => 'Required'], Json::INVALID);
        }

        $order = $this->orders->findByPoNumber($number);

        if ($order === null) {
            return Json::fail('No purchase order has that number.', [], Json::NOT_FOUND);
        }

        $lines = [];

        foreach ($this->orders->items((int) $order['id']) as $item) {
            $lines[] = [
                'id' => (int) $item['id'],
                'product_code' => (string) $item['product_code'],
                'product_name' => (string) ($item['product_name'] ?? ''),
                'ordered_qty' => (float) $item['ordered_qty'],
                'received_qty' => (float) $item['received_qty'],
                'cost' => (float) $item['cost'],
                'available' => $this->orders->availableAt((string) $item['product_code'], (int) $order['outlet_id']),
            ];
        }

        if ($lines === []) {
            return Json::fail('That purchase order has no items to return.', [], Json::CONFLICT);
        }

        return Json::ok([
            'id' => (int) $order['id'],
            'po_number' => (string) $order['po_number'],
            'supplier_id' => (int) $order['supplier_id'],
            'supplier_name' => (string) $order['supplier_name'],
            'outlet_id' => (int) $order['outlet_id'],
            'outlet_name' => (string) $order['outlet_name'],
            'items' => $lines,
        ]);
    }

    /**
     * Record the return. A return states what came back and what it cost; that cost
     * is what the original order line and the product's purchase price are corrected
     * to (the legacy rule), and the goods leave stock.
     */
    #[Route('/api/purchase-orders/returns', name: 'api_purchase_order_returns_create', methods: ['POST'])]
    public function jsonReturn(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->canReturn($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $orderId = (int) ($input['orig_po_id'] ?? 0);
        $order = $orderId > 0 ? $this->orders->find($orderId) : null;

        if ($order === null) {
            return Json::fail('That purchase order no longer exists.', [], Json::NOT_FOUND);
        }

        $note = trim((string) ($input['note'] ?? ''));
        $submitted = $input['items'] ?? [];

        if (!\is_array($submitted) || $submitted === []) {
            return Json::fail('Enter the returned quantity for at least one line.', ['items' => 'Required'], Json::INVALID);
        }

        // What the order actually contains, so a return can never invent a product.
        $known = [];

        foreach ($this->orders->items($orderId) as $item) {
            $known[(string) $item['product_code']] = $item;
        }

        $lines = [];
        $outletId = (int) $order['outlet_id'];

        foreach ($submitted as $row) {
            if (!\is_array($row)) {
                continue;
            }

            $code = (string) ($row['code'] ?? '');
            $qty = (float) ($row['qty'] ?? 0);
            $cost = (float) ($row['cost'] ?? 0);

            if ($qty <= 0) {
                continue;
            }

            if (!isset($known[$code])) {
                return Json::fail('That product is not on this purchase order.', ['code' => $code], Json::CONFLICT);
            }

            if ($qty > (float) $known[$code]['received_qty']) {
                return Json::fail(
                    'You cannot return more of ' . $code . ' than was received on this order.',
                    ['code' => $code],
                    Json::CONFLICT
                );
            }

            $available = $this->orders->availableAt($code, $outletId);

            if ($qty > $available) {
                return Json::fail(
                    'Only ' . rtrim(rtrim(number_format($available, 2, '.', ''), '0'), '.') . ' of '
                        . $code . ' is in stock, so it cannot all be returned.',
                    ['code' => $code],
                    Json::CONFLICT
                );
            }

            $lines[] = ['code' => $code, 'qty' => $qty, 'cost' => $cost > 0 ? $cost : (float) $known[$code]['cost']];
        }

        if ($lines === []) {
            return Json::fail('Enter the returned quantity for at least one line.', ['items' => 'Required'], Json::INVALID);
        }

        $result = $this->orders->createReturn($order, $lines, $note, $user->id);

        return Json::ok(
            $result,
            'Successfully Created Return Purchase Order : ' . $result['po_number'],
            [],
            '/purchase_order/return_po_view',
            Json::CREATED
        );
    }

    /* ---------------------------------------------------------------------- JSON */

    #[Route('/api/purchase-orders/products', name: 'api_purchase_order_products', methods: ['GET'])]
    public function productSearch(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $rows = $this->orders->products(trim((string) $request->query->get('q', '')));

        return Json::ok(['products' => array_map(static fn (array $r): array => [
            'code' => (string) $r['code'],
            'name' => (string) $r['name'],
            'purchase_price' => (float) $r['purchase_price'],
            'retail_price' => (float) $r['retail_price'],
            'wholesale_price' => (float) ($r['wholesale_price'] ?? 0),
            'exp_date' => (string) ($r['exp_date'] ?? ''),
        ], $rows)]);
    }

    #[Route('/api/purchase-orders', name: 'api_purchase_order_create', methods: ['POST'])]
    public function jsonCreate(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->can($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $input = $this->body($request);

        $poNumber = trim((string) ($input['po_number'] ?? ''));
        $outletId = (int) ($input['outlet_id'] ?? 0);
        $supplierId = (int) ($input['supplier_id'] ?? 0);

        if ($poNumber === '') {
            return Json::fail('Please enter Purchase Order Number!', ['po_number' => 'Required'], Json::INVALID);
        }

        if ($outletId <= 0) {
            return Json::fail('Please select Outlet for Purchase Order!', ['outlet_id' => 'Required'], Json::INVALID);
        }

        if ($supplierId <= 0) {
            return Json::fail('Please select Supplier for Purchase Order!', ['supplier_id' => 'Required'], Json::INVALID);
        }

        if ($this->orders->poNumberTaken($poNumber)) {
            return Json::fail(
                "Purchase Order Number : $poNumber is already existing in the system! Please try another one!",
                ['po_number' => 'Taken'],
                Json::CONFLICT
            );
        }

        $lines = $this->lines($input);

        if ($lines === []) {
            return Json::fail('Add at least one product to the purchase order.', [], Json::INVALID);
        }

        $supplier = $this->rowById($this->orders->suppliers(), $supplierId);
        $outlet = $this->rowById($this->orders->outlets(), $outletId);

        if ($supplier === null || $outlet === null) {
            return Json::fail('Choose a supplier and an outlet that still exist.', [], Json::INVALID);
        }

        $id = $this->orders->create($this->header($poNumber, $supplier, $outlet, $input, $user, true), $lines);

        return Json::ok(
            ['id' => $id, 'po_number' => $poNumber],
            "Purchase order $poNumber created.",
            [],
            '/purchase_order/po_view',
            Json::CREATED
        );
    }

    #[Route('/api/purchase-orders/report', name: 'api_purchase_order_report', methods: ['GET'])]
    public function jsonReport(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        [$start, $end] = $this->range($request);

        if ($start === null) {
            return Json::fail('Choose a start date and an end date.', [], Json::INVALID);
        }

        $report = $this->orders->report($start, $end);

        return Json::ok([
            'rows' => array_map(fn (array $row): array => [
                'id' => (int) $row['id'],
                'po_number' => (string) $row['po_number'],
                'supplier' => (string) $row['supplier_name'],
                'created' => (string) $row['po_date'],
                'grandtotal' => number_format((float) $row['grandTotal'], 2, '.', ','),
                'sale_value' => number_format((float) $row['sale_value'], 2, '.', ','),
                'status' => (int) $row['status'],
                'is_edited' => (int) ($row['is_edited'] ?? 0),
            ], $report['rows']),
            'po_total' => number_format($report['po_total'], 2, '.', ','),
            'po_sale' => number_format($report['po_sale'], 2, '.', ','),
            'margin' => number_format($report['margin'], 2, '.', ','),
        ]);
    }

    #[Route('/api/purchase-orders/product-report', name: 'api_purchase_order_product_report', methods: ['GET'])]
    public function jsonProductReport(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        [$start, $end] = $this->range($request);

        if ($start === null) {
            return Json::fail('Choose a start date and an end date.', [], Json::INVALID);
        }

        $supplier = (int) $request->query->get('supplier', 0);
        $report = $this->orders->productReport(
            $start,
            $end,
            $supplier > 0 ? $supplier : null,
            trim((string) $request->query->get('q', ''))
        );

        return Json::ok([
            'rows' => array_map(static fn (array $row): array => [
                'product_code' => (string) $row['product_code'],
                'product_name' => (string) $row['product_name'],
                'suppliers' => (string) ($row['suppliers'] ?? ''),
                'total_qty' => number_format((float) $row['total_qty'], 2, '.', ','),
                'unit_cost' => number_format((float) $row['unit_cost'], 2, '.', ','),
                'total_cost' => number_format((float) $row['total_cost'], 2, '.', ','),
                'unit_price' => number_format((float) $row['unit_price'], 2, '.', ','),
                'total_value' => number_format((float) $row['total_sales_value'], 2, '.', ','),
                'last_received' => (string) $row['last_received'],
            ], $report['rows']),
            'total_qty' => number_format($report['total_qty'], 2, '.', ','),
            'total_cost' => number_format($report['total_cost'], 2, '.', ','),
            'total_value' => number_format($report['total_value'], 2, '.', ','),
        ]);
    }

    #[Route('/api/purchase-orders/{id}', name: 'api_purchase_order_update', methods: ['POST', 'PUT'], requirements: ['id' => '\d+'])]
    public function jsonUpdate(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->can($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $order = $this->orders->find($id);

        if ($order === null) {
            return Json::fail('That purchase order no longer exists.', [], Json::NOT_FOUND);
        }

        if ((int) $order['status'] === PurchaseOrderRepository::RECEIVED) {
            return Json::fail('This order has been received, so its lines can no longer be changed.', [], Json::CONFLICT);
        }

        $input = $this->body($request);
        $poNumber = trim((string) ($input['po_number'] ?? ''));
        $outletId = (int) ($input['outlet_id'] ?? 0);
        $supplierId = (int) ($input['supplier_id'] ?? 0);

        if ($poNumber === '' || $outletId <= 0 || $supplierId <= 0) {
            return Json::fail('Enter the order number, the outlet and the supplier.', [], Json::INVALID);
        }

        if ($this->orders->poNumberTaken($poNumber, $id)) {
            return Json::fail(
                "Purchase Order Number : $poNumber is already existing in the system! Please try another one!",
                ['po_number' => 'Taken'],
                Json::CONFLICT
            );
        }

        $supplier = $this->rowById($this->orders->suppliers(), $supplierId);
        $outlet = $this->rowById($this->orders->outlets(), $outletId);

        if ($supplier === null || $outlet === null) {
            return Json::fail('Choose a supplier and an outlet that still exist.', [], Json::INVALID);
        }

        // Status may move between the two OPEN states only. Never to received —
        // that is what the receive screen is for.
        $status = (int) ($input['status'] ?? $order['status']);
        $status = \in_array($status, [PurchaseOrderRepository::CREATED, PurchaseOrderRepository::SENT], true)
            ? $status
            : (int) $order['status'];

        $header = $this->header($poNumber, $supplier, $outlet, $input, $user, false);
        $header['status'] = $status;

        $this->orders->updateHeader($id, $header);

        // Existing lines: the ordered quantity only (legacy rule).
        foreach ($this->orders->items($id) as $line) {
            $key = 'qty_' . $line['id'];

            if (array_key_exists($key, $input)) {
                $this->orders->updateLineQty((int) $line['id'], (int) $input[$key]);
            }
        }

        foreach ($this->lines($input) as $code => $qty) {
            $this->orders->insertLine($id, (string) $code, $qty);
        }

        return Json::ok(['id' => $id], 'Purchase order updated.', [], '/purchase_order/po_view');
    }

    #[Route('/api/purchase-orders/{id}/receive', name: 'api_purchase_order_receive', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function jsonReceive(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->can($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $input = $this->body($request);
        $lines = [];

        foreach ($this->orders->items($id) as $item) {
            $itemId = (int) $item['id'];
            $qty = (float) ($input['qty_' . $itemId] ?? 0);

            if ($qty <= 0) {
                continue;
            }

            $cost = (float) ($input['cost_' . $itemId] ?? 0);
            $price = (float) ($input['price_' . $itemId] ?? 0);

            if ($cost <= 0) {
                return Json::fail($this->translator->t('enter_cost_price', $user->locale), ['cost' => 'Required'], Json::INVALID);
            }

            if ($price <= 0) {
                return Json::fail($this->translator->t('enter_sales_price', $user->locale), ['price' => 'Required'], Json::INVALID);
            }

            $lines[] = [
                'id' => $itemId,
                'qty' => $qty,
                'cost' => $cost,
                'price' => $price,
                'wholesale' => isset($input['wholesale_' . $itemId]) ? (float) $input['wholesale_' . $itemId] : null,
                'exp_date' => trim((string) ($input['exp_date_' . $itemId] ?? '')) ?: null,
            ];
        }

        if ($lines === []) {
            return Json::fail('Enter the quantity received for at least one line.', [], Json::INVALID);
        }

        $result = $this->orders->receive(
            $id,
            $lines,
            (float) ($input['discount'] ?? 0),
            (float) ($input['tax_percent'] ?? 0),
            (float) ($input['return_change'] ?? 0),
            $user->id
        );

        $order = $this->orders->find($id);

        return Json::ok(
            [
                'completed' => $result['completed'],
                'grand_total' => $result['grand_total'],
                'payable_amount' => $result['payable'],
                'payable_balance' => $result['balance'],
                'po_number' => (string) ($order['po_number'] ?? ''),
                'supplier_name' => (string) ($order['supplier_name'] ?? ''),
            ],
            $result['completed']
                ? 'Successfully Received Item(s) from Supplier.'
                : 'Items saved. The order stays open until every line has been received.'
        );
    }

    #[Route('/api/purchase-orders/{id}/settle', name: 'api_purchase_order_settle', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function jsonSettle(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->can($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        if (!$this->orders->ledgerReady()) {
            return Json::fail('Supplier ledger is not available yet.', [], Json::UNAVAILABLE);
        }

        $input = $this->body($request);
        $paymentDate = trim((string) ($input['payment_date'] ?? ''));
        $paymentDate = $paymentDate === '' ? date('Y-m-d') : $paymentDate;

        $stamp = strtotime($paymentDate);

        if ($stamp === false || $paymentDate > date('Y-m-d')) {
            return Json::fail('Choose a valid payment date.', ['payment_date' => 'Invalid'], Json::INVALID);
        }

        try {
            $result = $this->orders->settle(
                $id,
                isset($input['payment_method_id']) && (int) $input['payment_method_id'] > 0 ? (int) $input['payment_method_id'] : null,
                trim((string) ($input['note'] ?? '')),
                $paymentDate,
                $user->id
            );
        } catch (\RuntimeException $e) {
            return Json::fail($e->getMessage(), [], Json::CONFLICT);
        }

        return Json::ok($result, $this->translator->t('supplier_payment_saved', $user->locale));
    }

    #[Route('/api/purchase-orders/{id}', name: 'api_purchase_order_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function jsonDelete(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        $order = $this->orders->find($id);

        if ($order === null) {
            return Json::fail('Purchase Order not found.', [], Json::NOT_FOUND);
        }

        if (!$this->mayDelete($user, (int) $order['status'])) {
            return Json::fail('You do not have permission to delete this order.', [], Json::FORBIDDEN);
        }

        if ((int) $order['status'] === PurchaseOrderRepository::RECEIVED) {
            // The legacy endpoint would happily delete a received order, leaving its
            // stock on the shelf and its payable in the ledger. Refuse.
            return Json::fail(
                'This order has been received. Its stock and supplier balance are already recorded, so it cannot be deleted.',
                [],
                Json::CONFLICT
            );
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        $this->orders->delete($id);

        return Json::ok(null, 'Successfully Deleted Purchase Order : ' . (string) $order['po_number'], [], '/purchase_order/po_view');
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

    /**
     * Who may work on returns. The legacy gate is `return_purchase_order`; a shop
     * whose role map predates that key still gets in through the purchase-order
     * permission rather than being locked out of its own goods.
     */
    private function canReturn(SessionUser $user): bool
    {
        return $this->permissions->can($user, 'return_purchase_order') || $this->can($user);
    }

    private function can(SessionUser $user): bool
    {
        return $this->permissions->can($user, 'purchase_order')
            || $this->permissions->can($user, 'purchase_order.view');
    }

    /**
     * Who may delete an open order — the legacy role rule, kept because it is the
     * shop's control: a drafted order is the buyer's to cancel, a sent one needs a
     * manager.
     */
    private function mayDelete(SessionUser $user, int $status): bool
    {
        $role = (int) $user->role;

        return match ($status) {
            // A draft is the manager's to cancel, and the owner may always do what
            // a manager may (AGENTS §5: role 1 is full access). A sent order may be
            // cancelled by any manager. Nobody deletes a received order.
            PurchaseOrderRepository::CREATED => $role < 3,
            PurchaseOrderRepository::SENT => $role < 3,
            default => false,
        };
    }

    /**
     * Header row shared by create and update (snapshots included).
     *
     * @param  array<string,mixed> $supplier
     * @param  array<string,mixed> $outlet
     * @param  array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function header(string $poNumber, array $supplier, array $outlet, array $input, SessionUser $user, bool $creating): array
    {
        $note = trim((string) ($input['note'] ?? ''));
        $poDate = trim((string) ($input['po_date'] ?? ''));
        $poDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $poDate) === 1 ? $poDate : date('Y-m-d');

        $header = [
            'po_number' => $poNumber,
            'supplier_id' => (int) $supplier['id'],
            'supplier_name' => (string) $supplier['name'],
            'supplier_email' => (string) ($supplier['email'] ?? ''),
            'supplier_address' => (string) ($supplier['address'] ?? ''),
            'supplier_tel' => (string) ($supplier['tel'] ?? ''),
            'supplier_fax' => (string) ($supplier['fax'] ?? ''),
            'outlet_id' => (int) $outlet['id'],
            'outlet_name' => (string) $outlet['name'],
            'outlet_address' => (string) ($outlet['address'] ?? ''),
            'outlet_contact' => (string) ($outlet['contact_number'] ?? ''),
            'note' => $note,
            'updated_user_id' => $user->id,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ];

        if ($creating) {
            $header += [
                'discount_amount' => 0,
                'discount_percentage' => '',
                'subTotal' => 0,
                'tax' => 0,
                'grandTotal' => 0,
                'supplier_tax' => 0,
                'po_date' => $poDate,
                'attachment_file' => '',
                'created_user_id' => $user->id,
                'created_datetime' => date('Y-m-d H:i:s'),
                'received_user_id' => 0,
                'received_datetime' => '0000-00-00 00:00:00',
                'status' => PurchaseOrderRepository::SENT,
                'sale_value' => 0,
                'return_change' => 0,
            ];
        }

        return $header;
    }

    /**
     * New lines posted by the form: `code_1 …`, `qty_1 …`.
     *
     * @param  array<string,mixed> $input
     * @return array<string,int>
     */
    private function lines(array $input): array
    {
        $out = [];

        foreach ($input as $key => $value) {
            if (!preg_match('/^code_(\d+)$/', (string) $key, $m)) {
                continue;
            }

            $code = trim((string) $value);
            $qty = (int) ($input['qty_' . $m[1]] ?? 0);

            if ($code === '' || $qty <= 0) {
                continue;
            }

            $out[$code] = ($out[$code] ?? 0) + $qty;
        }

        return $out;
    }

    /**
     * @param  list<array<string,mixed>> $rows
     * @return array<string,mixed>|null
     */
    private function rowById(array $rows, int $id): ?array
    {
        foreach ($rows as $row) {
            if ((int) $row['id'] === $id) {
                return $row;
            }
        }

        return null;
    }

    /**
     * The report range as two `Y-m-d` strings, or [null, null] when either is
     * missing or not a date. A report with no dates would silently mean "all time".
     *
     * @return array{0:string|null,1:string|null}
     */
    private function range(Request $request): array
    {
        $start = trim((string) $request->query->get('start_date', ''));
        $end = trim((string) $request->query->get('end_date', ''));

        foreach ([$start, $end] as $value) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
                return [null, null];
            }
        }

        return [$start, $end];
    }

    /** @return array<string,mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }

    /** @return array<string,mixed> */
    private function shell(SessionUser $user, string $titleKey, string $token): array
    {
        $data = $this->payload->shell($user, $this->translator->t($titleKey, $user->locale), 'purchase_order', self::STRINGS);
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/purchase-order.js';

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
