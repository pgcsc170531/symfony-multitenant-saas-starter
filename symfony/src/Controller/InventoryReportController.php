<?php

declare(strict_types=1);

namespace App\Controller;

use App\Export\ExcelWriter;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\InventoryRepository;
use App\Repository\ProductMovementRepository;
use App\Repository\SettingRepository;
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
 * F3.3 — Product movement: out through the till, in through a purchase, and
 * what that leaves on the shelf.
 *
 * Port of `Reports::product_movement()` + `product_movement_json()` at the SAME
 * URL, with the layout reworked so the whole answer fits on one screen:
 *
 *   1. one title line that states the period, filters in one row;
 *   2. four figures (sale out, stock in, sales value, margin) instead of six
 *      cramped cards — the two quantities are no longer printed with a currency
 *      prefix, which the legacy did;
 *   3. a "by product" table (what moved, not what was sold at 13:37);
 *   4. the two transaction tables SIDE BY SIDE, each scrolling in its own card
 *      with its own totals, instead of stacked full-width where you could only
 *      ever see one.
 *
 * On a phone the three panes become tabs, the same pattern the customer
 * statement uses.
 *
 * Access: the legacy screen had no permission check — any signed-in operator
 * could open it — and the port keeps that rule rather than inventing a gate that
 * would lock out the managers who read this report every morning. The JSON and
 * the export take the same door.
 */
final class InventoryReportController extends AbstractController
{
    /** Labels the screen needs; `AppPayload::shell()` throws on a missing key. */
    private const STRINGS = [
        'product_movement', 'reports', 'product', 'product_name', 'product_code',
        'customer', 'start_date', 'end_date', 'get_report', 'custom_range', 'today',
        'last_7_days', 'last_30_days', 'this_month', 'last_month', 'all', 'all_customers',
        'sale_out', 'stock_in', 'gross_profit', 'margin', 'margin_percent', 'cost',
        'cost_price', 'sale_price', 'cost_amount', 'sale_amount', 'current_qty',
        'ordered_date', 'product_description', 'qty', 'quantity', 'total', 'units',
        'by_product', 'net', 'no_match_found', 'no_records', 'loading', 'print',
        'export', 'walk_in_customer_name', 'entries', 'showing', 'page', 'of',
        'previous', 'next', 'sale', 'return_order', 'delete',
        // F3.3 expiry screen.
        'expiring_soon', 'expiry_window', 'expiry_not_tracked', 'products',
        'days_left', 'expired', 'exp_date', 'total_cost', 'total_quantity',
        'quantity', 'reset', 'search', 'within_1_month',
        'within_3_months', 'within_6_months', 'within_12_months',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly ProductMovementRepository $movement,
        private readonly InventoryRepository $inventory,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly ExcelWriter $excel,
    ) {
    }

    /* ------------------------------------------------------------------ screen */

    #[Route('/reports/product_movement', name: 'reports_product_movement', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);
        [$from, $to] = $this->range($request);
        $code = $this->code($request);
        $customerId = $this->customer($request);

        // The first paint carries the four figures, so nothing is blank while the
        // tables load.
        $report = $this->movement->report($this->dayStart($from), $this->dayEnd($to), $code, $customerId);

        $data = $this->payload->shell($user, $this->translator->t('product_movement', $user->locale), 'product_movement', self::STRINGS);
        $data += [
            'csrf' => $token,
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '/assets/js/pages/inventory-reports.js',
        ];

        $response = $this->render('reports/product_movement.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'from' => $from,
            'to' => $to,
            'code' => $code,
            'customer_id' => $customerId,
            'summary' => $report['summary'],
            'products' => $this->movement->products(),
            'customers' => $this->movement->customers(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* -------------------------------------------------------------------- JSON */

    #[Route('/api/reports/product-movement', name: 'api_reports_product_movement', methods: ['GET'])]
    public function movement(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        [$from, $to] = $this->range($request);
        $code = $this->code($request);
        $customerId = $this->customer($request);

        $report = $this->movement->report($this->dayStart($from), $this->dayEnd($to), $code, $customerId);

        return Json::ok([
            'sale_rows' => $this->present($report['sale'], $user),
            'stock_rows' => $this->stamp($report['stock']),
            'by_product' => $report['by_product'],
            'summary' => $report['summary'],
            'range' => ['from' => $from, 'to' => $to],
            'printed_on' => date('Y-m-d H:i'),
        ]);
    }

    /**
     * The visible pane as a workbook. `sheet` is `sale` (default), `stock` or
     * `product`, so "export" always means "export what I am looking at".
     */
    #[Route('/api/reports/product-movement/export', name: 'api_reports_product_movement_export', methods: ['GET'])]
    public function export(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        $sheet = (string) $request->query->get('sheet', 'sale');
        [$from, $to] = $this->range($request);
        $code = $this->code($request);
        $customerId = $this->customer($request);

        $report = $this->movement->report($this->dayStart($from), $this->dayEnd($to), $code, $customerId);

        // A spreadsheet is read next to the screen it came from, so it shows the
        // same timestamps — the shop's format, not the raw column.
        $report['sale'] = $this->stamp($report['sale']);
        $report['stock'] = $this->stamp($report['stock']);

        $t = fn (string $key): string => $this->translator->t($key, $user->locale);
        $business = trim((string) ($this->setting->row()['site_name'] ?? ''));
        $stamp = $t('export') . ' ' . date('Y-m-d H:i') . ' · ' . $from . ' → ' . $to;
        $report_name = $t('product_movement');

        if ($sheet === 'stock') {
            $rows = array_map(static fn (array $row): array => [
                $row['datetime'],
                $row['product'] . ' [' . $row['code'] . ']',
                $row['qty'],
                $row['cost_price'],
                $row['sale_price'],
                $row['cost_amount'],
            ], $report['stock']);

            return $this->excel->download(
                'stock-in-' . $from . '_' . $to . '.xlsx',
                [$t('ordered_date'), $t('product_description'), $t('qty'), $t('cost_price'), $t('sale_price'), $t('cost_amount')],
                $rows,
                [
                    'title' => $business,
                    'sheet' => $t('stock_in'),
                    'subtitle' => $report_name . ' · ' . $stamp,
                    'money' => [3, 4, 5],
                    'quantity' => [2],
                    'widths' => [20, 44, 10, 14, 14, 16],
                    'total' => [$t('total'), null, $report['summary']['stock_in'], null, null, array_sum(array_column($report['stock'], 'cost_amount'))],
                ]
            );
        }

        if ($sheet === 'product') {
            $rows = array_map(static fn (array $row): array => [
                $row['product'] . ' [' . $row['code'] . ']',
                $row['in_qty'],
                $row['out_qty'],
                $row['net_qty'],
                $row['cost_amount'],
                $row['sale_amount'],
                $row['margin'],
                $row['margin_percent'],
            ], $report['by_product']);

            return $this->excel->download(
                'movement-by-product-' . $from . '_' . $to . '.xlsx',
                [$t('product_description'), $t('stock_in'), $t('sale_out'), $t('net'), $t('cost_amount'), $t('sale_amount'), $t('margin'), $t('margin_percent')],
                $rows,
                [
                    'title' => $business,
                    'sheet' => $t('by_product'),
                    'subtitle' => $report_name . ' · ' . $stamp,
                    'money' => [4, 5, 6],
                    'quantity' => [1, 2, 3, 7],
                    'widths' => [44, 10, 10, 10, 16, 16, 16, 12],
                    'total' => [
                        $t('total'),
                        array_sum(array_column($report['by_product'], 'in_qty')),
                        array_sum(array_column($report['by_product'], 'out_qty')),
                        null,
                        $report['summary']['cost_amount'],
                        $report['summary']['sale_amount'],
                        $report['summary']['margin'],
                        $report['summary']['margin_percent'],
                    ],
                ]
            );
        }

        $rows = array_map(static fn (array $row): array => [
            $row['datetime'],
            (string) $row['customer'] !== '' ? (string) $row['customer'] : $t('walk_in_customer_name'),
            $row['product'] . ' [' . $row['code'] . ']',
            $row['qty'],
            $row['cost_price'],
            $row['sale_price'],
            $row['cost_amount'],
            $row['sale_amount'],
            $row['margin'],
        ], $report['sale']);

        return $this->excel->download(
            'sale-out-' . $from . '_' . $to . '.xlsx',
            [$t('ordered_date'), $t('customer'), $t('product_description'), $t('qty'), $t('cost_price'), $t('sale_price'), $t('cost_amount'), $t('sale_amount'), $t('margin')],
            $rows,
            [
                'title' => $business,
                'sheet' => $t('sale_out'),
                'subtitle' => $report_name . ' · ' . $stamp,
                'money' => [4, 5, 6, 7, 8],
                'quantity' => [3],
                'widths' => [20, 26, 44, 10, 14, 14, 16, 16, 16],
                'total' => [
                    $t('total'), null, null,
                    $report['summary']['sale_out'],
                    null, null,
                    $report['summary']['cost_amount'],
                    $report['summary']['sale_amount'],
                    $report['summary']['margin'],
                ],
            ]
        );
    }

    /* ------------------------------------------------------------- expiry (F3.3) */

    /**
     * Expiring stock — port of `Inventory::exp_date()` at the SAME URL.
     *
     * The legacy screen ran its query inside the view, concatenated the two
     * filters into the SQL, issued an inventory query and a price query per
     * product, showed no totals and had no filter fields (only URL parameters).
     * It also 500'd on an install whose `products` table has no `exp_date`.
     *
     * Kept: the six-month window by default, already-expired stock included, the
     * quantity summed across every outlet, and value at the product's own purchase
     * price. Added: real filters, a window selector, four figures, and a countdown
     * computed from the date so it cannot go stale.
     *
     * Access: like the movement screen, the legacy had no permission check and the
     * port keeps that door — but the rail only offers it to operators who can see
     * the stock section.
     */
    #[Route('/inventory/exp_date', name: 'inventory_expiry', methods: ['GET'])]
    public function expiryScreen(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        $token = $this->csrf->token($request);
        $code = $this->codeLike($request);
        $name = $this->nameLike($request);
        $months = $this->months($request);

        $hasColumn = $this->inventory->hasExpiryColumn();
        $rows = $hasColumn ? $this->inventory->expiring($code, $name, $months) : [];

        $data = $this->payload->shell($user, $this->translator->t('expiring_soon', $user->locale), 'inventory', self::STRINGS);
        $data += [
            'csrf' => $token,
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '/assets/js/pages/inventory-reports.js',
        ];

        $response = $this->render('inventory/expiry.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'code' => $code,
            'name' => $name,
            'months' => $months,
            'months_options' => InventoryRepository::EXPIRY_WINDOWS,
            'has_expiry_column' => $hasColumn,
            'rows' => $rows,
            'summary' => $this->inventory->expirySummary($rows),
            'today' => date('Y-m-d'),
        ]);

        return $this->csrf->attach($response, $token);
    }

    /** The expiry table after a filter change, in the §3.3 JSON shape. */
    #[Route('/api/inventory/expiry', name: 'api_inventory_expiry', methods: ['GET'])]
    public function expiry(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        $code = $this->codeLike($request);
        $name = $this->nameLike($request);
        $months = $this->months($request);

        $hasColumn = $this->inventory->hasExpiryColumn();
        $rows = $hasColumn ? $this->inventory->expiring($code, $name, $months) : [];

        return Json::ok([
            'has_expiry_column' => $hasColumn,
            'rows' => $rows,
            'summary' => $this->inventory->expirySummary($rows),
            'filters' => ['code' => $code, 'name' => $name, 'months' => $months],
            'today' => date('Y-m-d'),
            'printed_on' => date('Y-m-d H:i'),
        ]);
    }

    /**
     * The inventory workbook — port of `Inventory::exportInventory()`.
     *
     * One row per product per outlet; the totals line is the sum of every
     * quantity, exactly the figure the legacy printed. The business name — never
     * the software brand — is the workbook title (AGENTS.md §7.6).
     */
    #[Route('/api/inventory/export', name: 'api_inventory_export', methods: ['GET'])]
    public function inventoryExport(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        $matrix = $this->inventory->exportMatrix();
        $t = fn (string $key): string => $this->translator->t($key, $user->locale);

        $rows = [];
        $total = 0.0;

        foreach ($matrix['products'] as $product) {
            foreach ($matrix['outlets'] as $outlet) {
                $qty = $matrix['qty'][$product['code']][$outlet['id']] ?? 0.0;
                $rows[] = [$product['code'], $product['name'], $outlet['name'], $qty];
                $total += $qty;
            }
        }

        $business = trim((string) ($this->setting->row()['site_name'] ?? ''));
        $stamp = $t('export') . ' ' . date('Y-m-d H:i');

        return $this->excel->download(
            'inventory-' . date('Y-m-d') . '.xlsx',
            [$t('product_code'), $t('product_name'), $t('outlet_name'), $t('quantity')],
            $rows,
            [
                'title' => $business,
                'sheet' => $t('inventory_report'),
                'subtitle' => $t('inventory_report') . ' · ' . $stamp,
                'quantity' => [3],
                'widths' => [22, 44, 30, 12],
                'total' => [$t('total'), null, null, $total],
            ]
        );
    }

    /* ----------------------------------------------------------------- filters */

    /** The expiry screen's code filter: prefix match, as the legacy `code LIKE '$code%'`. */
    private function codeLike(Request $request): string
    {
        return trim((string) ($request->query->get('code') ?? ''));
    }

    /** The expiry screen's name filter: contains match, as the legacy did. */
    private function nameLike(Request $request): string
    {
        return trim((string) ($request->query->get('name') ?? ''));
    }

    /** The expiry window in months; anything unrecognised falls back to the legacy six. */
    private function months(Request $request): int
    {
        $raw = (int) ($request->query->get('within') ?? $request->query->get('months') ?? 6);

        return \in_array($raw, InventoryRepository::EXPIRY_WINDOWS, true) ? $raw : 6;
    }

    /**
     * The window, in the shop's own calendar days: `to` includes the whole day,
     * exactly as the legacy's `23:59:59` did.
     *
     * Accepts both spellings of each parameter — `from`/`to` (this screen) and
     * `start_date`/`end_date` (the legacy JSON), because old links exist.
     *
     * @return array{0:string,1:string}
     */
    private function range(Request $request): array
    {
        $from = (string) ($request->query->get('from') ?? $request->query->get('start_date') ?? '');
        $to = (string) ($request->query->get('to') ?? $request->query->get('end_date') ?? '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $from = date('Y-m-d', strtotime('-6 days'));
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $to = date('Y-m-d');
        }

        // A backwards range is a typo, not an empty report.
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    private function code(Request $request): ?string
    {
        $code = trim((string) ($request->query->get('code') ?? $request->query->get('product') ?? $request->query->get('paid') ?? ''));

        // The legacy's "all" value; anything else is a real code now that the
        // string-vs-number comparison is gone.
        return \in_array($code, ['', '-', '0'], true) ? null : $code;
    }

    private function customer(Request $request): int
    {
        $raw = (string) ($request->query->get('customer') ?? '');

        return \in_array($raw, ['', '-'], true) ? 0 : max(0, (int) $raw);
    }

    private function dayStart(string $date): string
    {
        return $date . ' 00:00:00';
    }

    private function dayEnd(string $date): string
    {
        return $date . ' 23:59:59';
    }

    /**
     * A sale row as the table wants it: the till's blank customer becomes the
     * walk-in account's name, in the operator's language.
     *
     * @param  list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function present(array $rows, SessionUser $user): array
    {
        $walkIn = $this->translator->t('walk_in_customer_name', $user->locale);

        return array_map(static function (array $row) use ($walkIn): array {
            if ((string) $row['customer'] === '') {
                $row['customer'] = $walkIn;
            }

            return $row;
        }, $this->stamp($rows));
    }

    /**
     * Timestamps in the shop's own format, with the time — the legacy printed
     * "$dateformat H:i A", which showed "13:37 PM".
     *
     * @param  list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function stamp(array $rows): array
    {
        $format = (string) $this->setting->get('datetime_format', 'Y-m-d');

        return array_map(static function (array $row) use ($format): array {
            $at = strtotime((string) ($row['datetime'] ?? ''));

            if ($at !== false) {
                $row['datetime'] = date($format . ' H:i', $at);
            }

            return $row;
        }, $rows);
    }
}
