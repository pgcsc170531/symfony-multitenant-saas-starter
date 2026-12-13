<?php

declare(strict_types=1);

namespace App\Controller;

use App\Export\ExcelWriter;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\PosRepository;
use App\Repository\SalesReportRepository;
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
 * F3.2 — the three sales reports, at the legacy URLs:
 *
 *   /reports/sales_report       every sale and return in the window
 *   /reports/retail_sales       what sold, by product, at its retail price
 *   /reports/sold_by_products   opening / sold / returned / closing per product
 *
 * Each screen paints its figures server-side from the same repository call that
 * fills its table, and each has its own endpoint and workbook. The queries behind
 * them keep the legacy's arithmetic (see `SalesReportRepository`) but ask for it
 * in a handful of grouped statements instead of four per product.
 *
 * Access: `reports.view`, the key the rail already uses for the Reports group. A
 * branch operator is pinned to their own outlet in SQL, not in the template.
 */
final class SalesReportController extends AbstractController
{
    private const STRINGS = [
        'sales_report', 'reports', 'sold_by_products', 'retail_sales', 'product',
        'product_name', 'product_code', 'category', 'outlet', 'outlets',
        'all_outlets', 'start_date', 'end_date', 'get_report', 'export', 'print',
        'date_time', 'sale_id', 'customer', 'payment_method', 'sub_total',
        'discount_amount', 'grand_total', 'paid_amt', 'unpaid_amount', 'type',
        'sale', 'return_order', 'paid_by', 'user', 'all', 'all_users', 'qty',
        'quantity', 'unit_price', 'price', 'total_amount', 'total', 'no_records',
        'include_unsold', 'products', 'entries', 'showing', 'page', 'of',
        'previous', 'next', 'invoice', 'opening', 'closing', 'balance',
        'sold', 'not_sold', 'status', 'this_month', 'last_month', 'last_7_days',
        'last_30_days', 'today', 'walk_in_customer_name', 'and', 'showing_entries',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly SalesReportRepository $reports,
        private readonly PosRepository $pos,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly ExcelWriter $excel,
    ) {
    }

    /* ---------------------------------------------------------------- screens */

    #[Route('/reports/sales_report', name: 'reports_sales_report', methods: ['GET'])]
    public function salesScreen(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        [$from, $to] = $this->range($request);
        $filters = $this->filters($request, $user);
        $report = $this->reports->sales($this->dayStart($from), $this->dayEnd($to), $filters['outlet'], $filters['user'], $filters['payment']);

        return $this->screen('reports/sales_report.html.twig', $user, $request, 'sales_report', [
            'from' => $from,
            'to' => $to,
            'outlet_id' => $filters['outlet'],
            'user_id' => $filters['user'],
            'payment_id' => $filters['payment'],
            'outlets' => $this->pos->outlets(),
            'staff' => $this->reports->staff(),
            'payment_methods' => $this->reports->paymentMethods(),
            'can_see_all_outlets' => $user->role === 1,
            'totals' => $report['totals'],
        ]);
    }

    #[Route('/reports/retail_sales', name: 'reports_retail_sales', methods: ['GET'])]
    public function retailScreen(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        [$from, $to] = $this->range($request);
        $report = $this->reports->retailSales($this->dayStart($from), $this->dayEnd($to));

        return $this->screen('reports/retail_sales.html.twig', $user, $request, 'retail_sales', [
            'from' => $from,
            'to' => $to,
            'total' => $report['total'],
            'qty' => $report['qty'],
            'product_count' => \count($report['rows']),
        ]);
    }

    #[Route('/reports/sold_by_products', name: 'reports_sold_by_products', methods: ['GET'])]
    public function soldScreen(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        [$from, $to] = $this->range($request);
        $filters = $this->filters($request, $user);
        $includeUnsold = (string) $request->query->get('include_unsold', '0') === '1';

        $report = $this->reports->soldByProducts(
            $this->dayStart($from),
            $this->dayEnd($to),
            $filters['outlet'],
            $filters['user'],
            $includeUnsold
        );

        return $this->screen('reports/sold_by_products.html.twig', $user, $request, 'sold_by_products', [
            'from' => $from,
            'to' => $to,
            'outlet_id' => $filters['outlet'],
            'user_id' => $filters['user'],
            'include_unsold' => $includeUnsold,
            'outlets' => $this->pos->outlets(),
            'staff' => $this->reports->staff(),
            'can_see_all_outlets' => $user->role === 1,
            'summary' => $report['summary'],
        ]);
    }

    /* ------------------------------------------------------------------- JSON */

    #[Route('/api/reports/sales', name: 'api_reports_sales', methods: ['GET'])]
    public function salesJson(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        [$from, $to] = $this->range($request);
        $filters = $this->filters($request, $user);
        $report = $this->reports->sales($this->dayStart($from), $this->dayEnd($to), $filters['outlet'], $filters['user'], $filters['payment']);

        return Json::ok([
            'rows' => array_map(fn (array $row): array => $this->present($row), $report['rows']),
            'totals' => $report['totals'],
            'range' => ['from' => $from, 'to' => $to],
        ]);
    }

    #[Route('/api/reports/retail-sales', name: 'api_reports_retail_sales', methods: ['GET'])]
    public function retailJson(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        [$from, $to] = $this->range($request);
        $report = $this->reports->retailSales($this->dayStart($from), $this->dayEnd($to));

        return Json::ok([
            'rows' => $report['rows'],
            'total' => $report['total'],
            'qty' => $report['qty'],
            'range' => ['from' => $from, 'to' => $to],
        ]);
    }

    #[Route('/api/reports/sold-by-products', name: 'api_reports_sold_by_products', methods: ['GET'])]
    public function soldJson(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        [$from, $to] = $this->range($request);
        $filters = $this->filters($request, $user);
        $includeUnsold = (string) $request->query->get('include_unsold', '0') === '1';

        $report = $this->reports->soldByProducts(
            $this->dayStart($from),
            $this->dayEnd($to),
            $filters['outlet'],
            $filters['user'],
            $includeUnsold
        );

        return Json::ok([
            'rows' => $report['rows'],
            'summary' => $report['summary'],
            'range' => ['from' => $from, 'to' => $to],
        ]);
    }

    /* ----------------------------------------------------------------- export */

    #[Route('/api/reports/sales/export', name: 'api_reports_sales_export', methods: ['GET'])]
    public function salesExport(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        [$from, $to] = $this->range($request);
        $filters = $this->filters($request, $user);
        $report = $this->reports->sales($this->dayStart($from), $this->dayEnd($to), $filters['outlet'], $filters['user'], $filters['payment']);
        $t = fn (string $key): string => $this->translator->t($key, $user->locale);

        $rows = array_map(fn (array $row): array => [
            $this->display((string) $row['datetime']),
            $row['type'] === 'return' ? $t('return_order') : $t('sale'),
            $row['id'],
            (string) $row['outlet'],
            (string) $row['customer'],
            (string) $row['staff'],
            (string) $row['payment'],
            (float) $row['subtotal'],
            (float) $row['discount'],
            (float) $row['grandtotal'],
            (float) $row['paid'],
            (float) $row['due'],
        ], $report['rows']);

        return $this->excel->download(
            'sales-report-' . $from . '_' . $to . '.xlsx',
            [$t('date_time'), $t('type'), $t('sale_id'), $t('outlet'), $t('customer'),
                $t('paid_by'), $t('payment_method'), $t('sub_total'), $t('discount_amount'),
                $t('grand_total'), $t('paid_amt'), $t('unpaid_amount')],
            $rows,
            [
                'title' => $this->businessName(),
                'sheet' => $t('sales_report'),
                'subtitle' => $t('export') . ' ' . date('Y-m-d H:i') . ' · ' . $from . ' → ' . $to,
                'money' => [7, 8, 9, 10, 11],
                'widths' => [20, 12, 9, 22, 26, 20, 20, 14, 14, 16, 14, 14],
                'total' => [
                    $t('total'), null, null, null, null, null, null,
                    $report['totals']['subtotal'], $report['totals']['discount'],
                    $report['totals']['grand'], $report['totals']['paid'], $report['totals']['due'],
                ],
            ]
        );
    }

    #[Route('/api/reports/retail-sales/export', name: 'api_reports_retail_sales_export', methods: ['GET'])]
    public function retailExport(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        [$from, $to] = $this->range($request);
        $report = $this->reports->retailSales($this->dayStart($from), $this->dayEnd($to));
        $t = fn (string $key): string => $this->translator->t($key, $user->locale);

        $rows = array_map(static fn (array $row): array => [
            $row['name'] . ' [' . $row['code'] . ']',
            (string) $row['category'],
            (float) $row['sold_qty'],
            (float) $row['unit_price'],
            (float) $row['total_amount'],
        ], $report['rows']);

        return $this->excel->download(
            'retail-sales-' . $from . '_' . $to . '.xlsx',
            [$t('product_name'), $t('category'), $t('qty'), $t('price'), $t('total_amount')],
            $rows,
            [
                'title' => $this->businessName(),
                'sheet' => $t('retail_sales'),
                'subtitle' => $t('export') . ' ' . date('Y-m-d H:i') . ' · ' . $from . ' → ' . $to,
                'money' => [3, 4],
                'quantity' => [2],
                'widths' => [46, 22, 12, 16, 18],
                'total' => [$t('total'), null, $report['qty'], null, $report['total']],
            ]
        );
    }

    #[Route('/api/reports/sold-by-products/export', name: 'api_reports_sold_by_products_export', methods: ['GET'])]
    public function soldExport(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        [$from, $to] = $this->range($request);
        $filters = $this->filters($request, $user);
        $includeUnsold = (string) $request->query->get('include_unsold', '0') === '1';

        $report = $this->reports->soldByProducts(
            $this->dayStart($from),
            $this->dayEnd($to),
            $filters['outlet'],
            $filters['user'],
            $includeUnsold
        );
        $t = fn (string $key): string => $this->translator->t($key, $user->locale);

        $rows = array_map(static fn (array $row): array => [
            $row['name'] . ' [' . $row['code'] . ']',
            (float) $row['opening'],
            (float) $row['sold_qty'],
            (float) $row['returned_qty'],
            (float) $row['final_qty'],
            (float) $row['closing'],
            (float) $row['unit_price'],
            (float) $row['total_amount'],
        ], $report['rows']);

        return $this->excel->download(
            'sold-by-products-' . $from . '_' . $to . '.xlsx',
            [$t('product_name'), $t('opening'), $t('qty'), $t('return_order'),
                $t('balance'), $t('closing'), $t('price'), $t('total_amount')],
            $rows,
            [
                'title' => $this->businessName(),
                'sheet' => $t('sold_by_products'),
                'subtitle' => $t('export') . ' ' . date('Y-m-d H:i') . ' · ' . $from . ' → ' . $to,
                'money' => [6, 7],
                'quantity' => [1, 2, 3, 4, 5],
                'widths' => [46, 12, 12, 12, 12, 12, 16, 18],
                'total' => [
                    $t('total'), null,
                    $report['summary']['sold_qty'],
                    $report['summary']['returned_qty'],
                    $report['summary']['final_qty'],
                    null, null,
                    $report['summary']['total_amount'],
                ],
            ]
        );
    }

    /* ---------------------------------------------------------------- helpers */

    /** @param array<string,mixed> $extra */
    private function screen(string $template, SessionUser $user, Request $request, string $route, array $extra): Response
    {
        $token = $this->csrf->token($request);

        $data = $this->payload->shell($user, $this->translator->t($route, $user->locale), $route, self::STRINGS);
        $data += [
            'csrf' => $token,
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '/assets/js/pages/sales-reports.js',
        ];

        $response = $this->render($template, $data + $extra + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        return $this->csrf->attach($response, $token);
    }

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        if (!$this->permissions->can($user, 'reports.view')) {
            return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
        }

        return $user;
    }

    /** @return array{outlet:int,user:int,payment:int} */
    private function filters(Request $request, SessionUser $user): array
    {
        // `-` is the legacy's "all"; a branch operator is pinned to their outlet.
        $outlet = $user->role === 1
            ? $this->intOrZero((string) ($request->query->get('outlet') ?? ''))
            : (int) $user->outlet;

        return [
            'outlet' => $outlet,
            'user' => $this->intOrZero((string) ($request->query->get('user') ?? $request->query->get('paid') ?? '')),
            'payment' => $this->intOrZero((string) ($request->query->get('payment') ?? '')),
        ];
    }

    private function intOrZero(string $raw): int
    {
        return \in_array($raw, ['', '-'], true) ? 0 : max(0, (int) $raw);
    }

    /** @return array{0:string,1:string} */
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

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    private function dayStart(string $date): string
    {
        return $date . ' 00:00:00';
    }

    private function dayEnd(string $date): string
    {
        return $date . ' 23:59:59';
    }

    /** @param array<string,mixed> $row */
    private function present(array $row): array
    {
        $row['datetime'] = $this->display((string) $row['datetime']);

        return $row;
    }

    private function display(string $datetime): string
    {
        $format = (string) $this->setting->get('datetime_format', 'Y-m-d');
        $at = strtotime($datetime);

        return $at === false ? '' : date($format . ' H:i', $at);
    }

    private function businessName(): string
    {
        return trim((string) ($this->setting->row()['site_name'] ?? ''));
    }
}
