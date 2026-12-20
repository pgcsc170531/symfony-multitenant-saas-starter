<?php

namespace App\Controller;

use App\Export\ExcelWriter;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\HoldRepository;
use App\Repository\SaleRepository;
use App\Repository\SettingRepository;
use App\Tenancy\TenantContext;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Security\SessionUser;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Today's Sales — the screen the shop reads all day.
 *
 * Same URLs as `Sales::list_sales()` / `Sales::list_sales_json()`. The shell and
 * the first paint are Twig; the outlet cards, the rows and the money block arrive
 * as JSON so changing outlet or searching never reloads the page.
 *
 * The single most important thing this screen teaches, and the one the legacy
 * screen got wrong before it was fixed there: **"sales of today" and "money
 * received today" are two different questions**. A balance settled today on last
 * month's invoice is money in today and no sale today. Both are on the page, side
 * by side, with a line saying so.
 */
final class SalesController extends AbstractController
{
    private const STRINGS = [
        'today_sales', 'all_outlets', 'orders', 'collected_today', 'total_amount', 'total_sales',
        'discount', 'cash', 'pos_amount', 'transfer_bank', 'deposit_used',
        'debit_unpaid', 'total_return', 'repayments_received', 'total_margin',
        'gross_margin', 'search_sales', 'search', 'reset',
        'export_to_excel', 'loading', 'date', 'sale_id', 'type', 'outlets',
        'customer', 'items', 'sub_total', 'tax', 'grand_total', 'action',
        'no_match_found', 'print', 'receipt', 'edit', 'delete', 'sale', 'return',
        'show_value', 'hide_value', 'sale_edit_audit',

        // opened bills
        'opened_bill', 'ref_number', 'bring_to_pos', 'view', 'total_bill_amount',
        'confirm_to_delete_bill', 'date_from', 'date_to',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly SaleRepository $sales,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly TenantContext $tenant,
        private readonly HoldRepository $holds,
        private readonly ExcelWriter $excel,
    ) {
    }

    /* ------------------------------------------------------------------- screens */

    #[Route('/sales/list_sales', name: 'sales_list', methods: ['GET'])]
    public function listSales(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->can($user)) {
            return $this->forbidden();
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('today_sales', $user->locale), 'sales', self::STRINGS);
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/sales.js';

        $response = $this->render('sales/list.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'currency' => $this->setting->currencySymbol(),
            'today' => date('l, F j, Y'),
            'margin_visible' => $this->permissions->can($user, 'sales.gross_margin'),
            // The legacy role rule, unchanged: a cashier may delete what they rang
            // up, only the owner may edit a completed sale.
            'can_delete' => (int) $user->role < 2,
            'can_edit' => (int) $user->role === 1,
        ]);

        return $this->csrf->attach($response, $token);
    }

    /**
     * Opened bills — the carts the till put aside, waiting to be brought back.
     *
     * Read-only here: a bill is resumed or discarded from the till itself (the
     * `bring_to_pos` link reopens the POS with that cart), so this screen only has to
     * say what is waiting and for how much.
     */
    #[Route('/sales/opened_bill', name: 'sales_opened_bill', methods: ['GET'])]
    public function openedBills(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->permissions->can($user, 'sales.opened_bill')) {
            return $this->forbidden();
        }

        // A branch operator sees their own outlet's bills; head office sees them all.
        $bills = $this->holds->open((int) $user->outlet, (int) $user->role === 1);
        $dateFormat = (string) $this->setting->get('datetime_format', 'Y-m-d');
        $total = 0.0;

        $presented = array_map(function (array $bill) use ($dateFormat, &$total): array {
            $stamp = strtotime((string) $bill['created_datetime']);
            $total += (float) $bill['grandtotal'];

            return $bill + [
                'shown_date' => $stamp === false ? (string) $bill['created_datetime'] : date($dateFormat . ' H:i A', $stamp),
            ];
        }, $bills);

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('opened_bill', $user->locale), 'sales', self::STRINGS);
        $data['csrf'] = $token;
        $data['pageJs'] = '/assets/js/pages/sales.js';

        $response = $this->render('sales/opened_bills.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'bills' => $presented,
            'all_total' => round($total, 2),
            'currency' => $this->setting->currencySymbol(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* ---------------------------------------------------------------------- JSON */

    /**
     * The outlet cards, today's rows and the day's figures, in one answer.
     */
    #[Route('/sales/list_sales_json', name: 'sales_list_json', methods: ['GET'])]
    public function jsonList(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->can($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $outletId = (int) $request->query->get('outlet_id', '0');
        $search = trim((string) $request->query->get('search', ''));

        $start = date('Y-m-d 00:00:00');
        $end = date('Y-m-d 23:59:59');
        $dateFormat = (string) $this->setting->get('datetime_format', 'Y-m-d');
        $marginVisible = $this->permissions->can($user, 'sales.gross_margin');
        // A cashier only ever sees their own tills; AGENTS §5 keeps role < 3 as the
        // manager line, exactly as the legacy screen did.
        $ownOnly = (int) $user->role >= 3;

        $cards = $this->sales->outletCards($start, $end, $user->id, $ownOnly, $marginVisible);
        $grandTotal = 0.0;
        $grandMargin = 0.0;
        $grandMarginSales = 0.0;

        foreach ($cards as $card) {
            $grandTotal += $card['total'];
            $grandMargin += $card['margin'];
            $grandMarginSales += $marginVisible ? $card['total'] - $card['tax'] : 0.0;
        }

        return Json::ok([
            'outlets' => $cards,
            'grand_total_all' => round($grandTotal, 2),
            'grand_margin' => round($grandMargin, 2),
            'grand_margin_percent' => $grandMarginSales > 0 ? round(($grandMargin / $grandMarginSales) * 100, 1) : 0,
            'margin_visible' => $marginVisible ? 1 : 0,
            'rows' => $this->sales->todayRows($start, $end, $outletId, $search, $user->id, $ownOnly, $marginVisible, $dateFormat),
            'totals' => $this->sales->dayTotals($start, $end, $outletId, $user->id, $ownOnly, $marginVisible),
        ]);
    }

    /**
     * F5.7 — today's sales workbook, port of `Sales::exportSales()`.
     *
     * Same period, same filters and same role rules as the screen: a cashier
     * sees what they rang up, everyone else sees the shop (or the outlet they
     * picked), and the search box narrows both. The rows are therefore the
     * sheet, and the bold line sums exactly what was exported.
     */
    #[Route('/api/sales/export', name: 'api_sales_export', methods: ['GET'])]
    public function export(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        if (!$this->can($user)) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        $outletId = (int) $request->query->get('outlet_id', '0');
        $search = trim((string) $request->query->get('search', ''));
        $start = date('Y-m-d 00:00:00');
        $end = date('Y-m-d 23:59:59');
        $dateFormat = (string) $this->setting->get('datetime_format', 'Y-m-d');
        $marginVisible = $this->permissions->can($user, 'sales.gross_margin');
        $ownOnly = (int) $user->role >= 3;

        $records = $this->sales->todayRows($start, $end, $outletId, $search, $user->id, $ownOnly, $marginVisible, $dateFormat);

        $t = fn (string $key): string => $this->translator->t($key, $user->locale);
        $rows = [];
        $subTotal = 0.0;
        $taxTotal = 0.0;
        $grandTotal = 0.0;

        foreach ($records as $row) {
            $subTotal += (float) $row['subtotal'];
            $taxTotal += (float) $row['tax'];
            $grandTotal += (float) $row['grandtotal'];
            $rows[] = [
                (string) $row['datetime'],
                (int) $row['id'],
                (string) $row['type_code'] === '2' ? $t('return') : $t('sale'),
                (string) $row['outlet_name'],
                (string) $row['customer_name'],
                (int) $row['total_items'],
                (float) $row['subtotal'],
                (float) $row['tax'],
                (float) $row['grandtotal'],
            ];
        }

        $options = [
            'title' => trim((string) ($this->setting->row()['site_name'] ?? '')),
            'sheet' => $t('sales_report'),
            'subtitle' => $t('export') . ' ' . date('Y-m-d H:i'),
            'money' => [6, 7, 8],
            'quantity' => [5],
            'widths' => [22, 10, 12, 22, 26, 12, 14, 12, 16],
        ];

        if ($rows !== []) {
            $options['total'] = [
                $t('total'), null, null, null, null, null,
                round($subTotal, 2), round($taxTotal, 2), round($grandTotal, 2),
            ];
        }

        return $this->excel->download(
            'sales-report-' . date('Y-m-d') . '.xlsx',
            [$t('date'), $t('sale_id'), $t('type'), $t('outlet'), $t('customer'),
                $t('total_items'), $t('sub_total'), $t('tax'), $t('grand_total')],
            $rows,
            $options
        );
    }

    /**
     * F5.7 — discard a held bill, port of `Sales::deleteSuspended()`.
     *
     * A held bill never touched stock (HoldRepository freezes only the cart),
     * so closing it must leave every shelf count exactly as it was. The rows
     * stay behind with `status = 1` so a reference can never be re-used.
     */
    #[Route('/api/sales/{id}/suspended', name: 'api_sales_delete_suspended', methods: ['DELETE'], requirements: ['id' => '\\d+'])]
    public function deleteSuspended(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->permissions->can($user, 'sales.opened_bill')) {
            return Json::fail('You do not have permission to do that.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        if (!$this->holds->discard($id, $user->id)) {
            return Json::fail('That bill is no longer open.', [], Json::NOT_FOUND);
        }

        return Json::ok(
            ['id' => $id],
            'Successfully Deleted Opened Bill.',
            [],
            '/sales/opened_bill'
        );
    }

    /**
     * Delete one sale (or one return) — the button on the list.
     *
     * Super admin only, exactly as before: deleting a sale reverses its stock and
     * wipes its payment records. The legacy URL is kept as a GET for the links that
     * already point at it (and any bookmark); the screen itself calls the JSON
     * endpoint with a CSRF header.
     */
    #[Route('/sales/deleteSale', name: 'sales_delete_legacy', methods: ['GET'])]
    public function deleteLegacy(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        if ((int) $user->role !== 1) {
            return $this->forbidden();
        }

        $id = (int) $request->query->get('id', '0');
        $result = $id > 0 ? $this->sales->deleteSale($id) : null;

        if ($result === null) {
            return $this->redirect('/sales/list_sales');
        }

        return $this->redirect('/sales/list_sales');
    }

    #[Route('/api/sales/{id}', name: 'api_sales_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function jsonDelete(Request $request, int $id): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail('Your session has ended. Sign in again to continue.', [], Json::UNAUTHENTICATED);
        }

        if ((int) $user->role !== 1) {
            return Json::fail('Only the owner may delete a sale.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);

        try {
            $result = $this->sales->deleteSale($id);
        } catch (\Throwable $e) {
            return Json::fail('The sale could not be deleted. Please try again.', [], Json::SERVER_ERROR);
        }

        if ($result === null) {
            return Json::fail('That sale no longer exists.', [], Json::NOT_FOUND);
        }

        return Json::ok(
            ['id' => $id] + $result,
            $result['type'] === '2' ? 'Return order deleted.' : 'Sale deleted.',
            [],
            '/sales/list_sales'
        );
    }

    /* ------------------------------------------------------------------ internals */

    private function can(SessionUser $user): bool
    {
        return $this->permissions->can($user, 'sales.view') || $this->permissions->can($user, 'sales');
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
}
