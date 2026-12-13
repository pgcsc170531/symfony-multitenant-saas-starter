<?php

declare(strict_types=1);

namespace App\Controller;

use App\Export\ExcelWriter;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\PnlRepository;
use App\Repository\PosRepository;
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
 * F3.1 — profit and loss, at the legacy URLs:
 *
 *   /pnl/pnl_report      the order-by-order table (`Pnl::pnl_report`)
 *   /pnl/pnl_graph_view  net profit and running cost per outlet, 12 months
 *   /pnl                 the legacy index loaded the dashboard; here it lands on
 *                        the report, which is what the menu means
 *
 * Both screens ask their own endpoint. The figures above the table are
 * server-rendered from the same repository call that fills it, so a card and the
 * column under it can never disagree.
 *
 * The report answers the question the shop actually asks — "did we make money" —
 * with four figures: sales, gross margin, running costs, net profit. Returns are
 * included (as negative lines) because a P&L that ignores refunds overstates the
 * month.
 */
final class PnlController extends AbstractController
{
    private const STRINGS = [
        'pnl', 'pnl_report', 'monthly_pnl_by_outlets', 'revenue', 'expenses',
        'net_profit', 'gross_profit', 'profit_amount', 'margin', 'margin_percent',
        'total_sales', 'grand_total', 'cost', 'tax', 'payment_method', 'outlet',
        'outlets', 'all_outlets', 'start_date', 'end_date', 'get_report', 'export',
        'print', 'no_records', 'sale', 'return_order', 'sale_id', 'date_time',
        'showing', 'entries', 'page', 'of', 'previous', 'next', 'pnl_restaurant_note',
        'running_cost_report', 'last_12_months', 'ledger', 'type', 'period', 'this_month', 'last_month', 'last_30_days',
        'this_month', 'last_month', 'last_30_days', 'today', 'total',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly PnlRepository $pnl,
        private readonly PosRepository $pos,
        private readonly SettingRepository $setting,
        private readonly Permissions $permissions,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly ExcelWriter $excel,
    ) {
    }

    /* ------------------------------------------------------------------ screens */

    /** The legacy index rendered the dashboard; the menu's "P&L" means the report. */
    #[Route('/pnl', name: 'pnl', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        if (!$this->permissions->can($user, 'pnl.view')) {
            return $this->forbidden();
        }

        return $this->redirect('/pnl/pnl_report');
    }

    #[Route('/pnl/pnl_report', name: 'pnl_report', methods: ['GET'])]
    public function report(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $outletId = $this->outlet($request, $user);
        [$from, $to] = $this->range($request);

        $report = $this->pnl->report($this->dayStart($from), $this->dayEnd($to), $outletId);

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('pnl_report', $user->locale), 'pnl_report', self::STRINGS);
        $data += [
            'csrf' => $token,
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '/assets/js/pages/pnl.js',
        ];

        $response = $this->render('pnl/report.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'totals' => $report['totals'],
            'from' => $from,
            'to' => $to,
            'outlet_id' => $outletId,
            'outlets' => $this->pos->outlets(),
            'can_see_all_outlets' => $user->role === 1,
            'restaurant_mode' => $this->isRestaurantMode(),
        ]);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/pnl/pnl_graph_view', name: 'pnl_graph_view', methods: ['GET'])]
    public function graph(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return $user;
        }

        $outletId = $this->outlet($request, $user);
        $outlets = $this->pos->outlets();

        // A branch operator only ever sees their own outlet.
        if ($user->role !== 1) {
            $outlets = array_values(array_filter($outlets, static fn (array $o): bool => $o['id'] === (int) $user->outlet));
        }

        $graph = $this->pnl->graph($outlets, $outletId);

        // One scale for every bar, so the outlets can be compared by eye.
        $scale = 0.0;
        foreach ($graph['series'] as $serie) {
            foreach ($serie['data'] as $value) {
                $scale = max($scale, abs((float) $value));
            }
        }

        $token = $this->csrf->token($request);
        $data = $this->payload->shell($user, $this->translator->t('pnl', $user->locale), 'pnl', self::STRINGS);
        $data += [
            'csrf' => $token,
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '',
        ];

        $response = $this->render('pnl/graph.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'graph' => $graph,
            'scale' => $scale,
            'outlet_id' => $outletId,
            'outlets' => $outlets,
            'can_see_all_outlets' => $user->role === 1,
            'single_outlet' => $user->role !== 1 ? ($outlets[0]['name'] ?? '') : '',
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* -------------------------------------------------------------------- JSON */

    #[Route('/api/pnl/report', name: 'api_pnl_report', methods: ['GET'])]
    public function reportJson(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail($this->translator->t('err_session', $user->locale), [], Json::UNAUTHENTICATED);
        }

        $outletId = $this->outlet($request, $user);
        [$from, $to] = $this->range($request);

        $report = $this->pnl->report($this->dayStart($from), $this->dayEnd($to), $outletId);

        $rows = array_map(fn (array $row): array => $this->present($row), $report['rows']);

        return Json::ok([
            'rows' => $rows,
            'totals' => $report['totals'],
            'range' => ['from' => $from, 'to' => $to],
        ]);
    }

    #[Route('/api/pnl/graph', name: 'api_pnl_graph', methods: ['GET'])]
    public function graphJson(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail($this->translator->t('err_session', $user->locale), [], Json::UNAUTHENTICATED);
        }

        $outletId = $this->outlet($request, $user);
        $outlets = $this->pos->outlets();

        if ($user->role !== 1) {
            $outlets = array_values(array_filter($outlets, static fn (array $o): bool => $o['id'] === (int) $user->outlet));
        }

        return Json::ok($this->pnl->graph($outlets, $outletId));
    }

    /** The report as a workbook — both sides of the P&L, totals included. */
    #[Route('/api/pnl/export', name: 'api_pnl_export', methods: ['GET'])]
    public function export(Request $request): Response
    {
        $user = $this->requireUser($request);

        if ($user instanceof Response) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        $outletId = $this->outlet($request, $user);
        [$from, $to] = $this->range($request);
        $report = $this->pnl->report($this->dayStart($from), $this->dayEnd($to), $outletId);

        $t = fn (string $key): string => $this->translator->t($key, $user->locale);
        $business = trim((string) ($this->setting->row()['site_name'] ?? ''));

        $rows = array_map(fn (array $row): array => [
            $row['id'],
            $row['type'] === 'return' ? $t('return_order') : $t('sale'),
            $this->display((string) $row['datetime']),
            (string) $row['outlet'],
            (string) $row['payment'],
            (float) $row['grandtotal'],
            (float) $row['cost'],
            (float) $row['tax'],
            (float) $row['margin'],
            (float) $row['margin_percent'],
        ], $report['rows']);

        $totals = $report['totals'];

        return $this->excel->download(
            'profit-and-loss-' . $from . '_' . $to . '.xlsx',
            [$t('sale_id'), $t('type'), $t('date_time'), $t('outlet'), $t('payment_method'),
                $t('grand_total'), $t('cost'), $t('tax'), $t('margin'), $t('margin_percent')],
            $rows,
            [
                'title' => $business,
                'sheet' => $t('pnl_report'),
                'subtitle' => $t('export') . ' ' . date('Y-m-d H:i') . ' · ' . $from . ' → ' . $to,
                'money' => [5, 6, 7, 8],
                'quantity' => [9],
                'widths' => [9, 12, 20, 22, 20, 16, 14, 12, 16, 12],
                'total' => [
                    $t('total'), null, null, null, null,
                    $totals['grand'], $totals['cost'], $totals['tax'],
                    $totals['margin'], $totals['margin_percent'],
                ],
            ]
        );
    }

    /* ----------------------------------------------------------------- helpers */

    private function requireUser(Request $request): SessionUser|Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        if (!$this->permissions->can($user, 'pnl.view')) {
            return $this->forbidden();
        }

        return $user;
    }

    private function forbidden(): Response
    {
        return new Response('You do not have permission to view this page.', Response::HTTP_FORBIDDEN);
    }

    /**
     * A kitchen's P&L means something different (nobody buys a plate at a purchase
     * price), so the report says so and points at the running-cost report — the
     * same honesty banner the legacy view carried, not a change of numbers.
     */
    private function isRestaurantMode(): bool
    {
        return (string) $this->setting->get('business_type', '') === 'restaurant_food';
    }

    /**
     * The window in whole calendar days, defaulting to the current month — the
     * period a shop owner actually asks about.
     *
     * @return array{0:string,1:string}
     */
    private function range(Request $request): array
    {
        $from = (string) ($request->query->get('from') ?? $request->query->get('start_date') ?? '');
        $to = (string) ($request->query->get('to') ?? $request->query->get('end_date') ?? '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $from = date('Y-m-01');
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $to = date('Y-m-t');
        }

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    /** `-` is the legacy's "all outlets"; a branch operator is pinned to theirs. */
    private function outlet(Request $request, SessionUser $user): int
    {
        if ($user->role !== 1) {
            return (int) $user->outlet;
        }

        $raw = (string) ($request->query->get('outlet') ?? '');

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

    /** @param array<string,mixed> $row */
    private function present(array $row): array
    {
        $row['datetime'] = $this->display((string) $row['datetime']);

        return $row;
    }

    /**
     * The shop's own date format. The legacy printed `H:i A`, which rendered
     * "13:37 PM" — the time is 24-hour, so the meridiem is dropped.
     */
    private function display(string $datetime): string
    {
        $format = (string) $this->setting->get('datetime_format', 'Y-m-d');
        $at = strtotime($datetime);

        return $at === false ? '' : date($format . ' H:i', $at);
    }
}
