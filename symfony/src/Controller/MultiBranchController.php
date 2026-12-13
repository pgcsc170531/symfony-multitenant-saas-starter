<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\MultiBranchRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F3.4 — Multi-branch sales.
 *
 * Port of `Reports::multi_branch_sales()` + `multi_branch_sales_json()` at the
 * legacy screen URL; the JSON action lands on `/api/reports/multi-branch`.
 *
 * The screen compares the branches for a period: what each branch sold, what it
 * had on the shelf either side of the period, and the money. The legacy page was
 * one long product table fetched only by JavaScript; here the first paint is
 * server-rendered (correct with JS off), a branch summary sits above the detail,
 * and changing a filter refetches the same answer without a reload.
 *
 * The legacy controller also ran the whole report server-side when `?report` was
 * present — and the view ignored the result and fetched the JSON anyway. That dead
 * half is not reproduced: one code path answers the screen and the endpoint.
 *
 * Access: the legacy screen had no permission check; the port keeps that door.
 */
final class MultiBranchController extends AbstractController
{
    private const STRINGS = [
        'multi_branch_sales', 'branch', 'all_branches', 'branches',
        'start_date', 'end_date', 'get_report', 'custom_range', 'today',
        'last_7_days', 'last_30_days', 'this_month', 'last_month',
        'product_name', 'product_code', 'opening', 'closing', 'sold_qty',
        'price', 'total', 'grand_total', 'branches_unreachable',
        'no_match_found', 'print', 'total_sales', 'lines', 'unavailable',
        'excluded_from_total',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly AppPayload $payload,
        private readonly MultiBranchRepository $report,
        private readonly SettingRepository $setting,
        private readonly Csrf $csrf,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
    ) {
    }

    /* ------------------------------------------------------------------ screen */

    #[Route('/reports/multi_branch_sales', name: 'reports_multi_branch_sales', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);

        $token = $this->csrf->token($request);
        [$from, $to] = $this->range($request);
        $branches = $this->report->branches();
        $branch = $this->branch($request, $branches);

        $report = $this->report->report($from, $to, $branch);

        $data = $this->payload->shell($user, $this->translator->t('multi_branch_sales', $user->locale), 'reports', self::STRINGS);
        $data += [
            'csrf' => $token,
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '/assets/js/pages/multi-branch.js',
        ];

        $response = $this->render('reports/multi_branch.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'from' => $from,
            'to' => $to,
            'branch' => $branch,
            'branches' => $branches,
            'branch_rows' => $report['branches'],
            'rows' => $report['rows'],
            'summary' => $report['summary'],
            'unavailable' => $report['unavailable'],
            'excluded' => $report['excluded'],
        ]);

        return $this->csrf->attach($response, $token);
    }

    /* -------------------------------------------------------------------- JSON */

    #[Route('/api/reports/multi-branch', name: 'api_reports_multi_branch', methods: ['GET'])]
    public function sales(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail($this->translator->t('err_session', 'english'), [], Json::UNAUTHENTICATED);
        }

        [$from, $to] = $this->range($request);
        $branches = $this->report->branches();
        $branch = $this->branch($request, $branches);

        $report = $this->report->report($from, $to, $branch);

        return Json::ok($report + [
            'branches_all' => $this->report->branches(),
            'range' => ['from' => $from, 'to' => $to, 'branch' => $branch ?? 'all'],
            'printed_on' => date('Y-m-d H:i'),
        ]);
    }

    /* ----------------------------------------------------------------- filters */

    /**
     * The window, as `Y-m-d`, inclusive on both ends. Defaults to the last seven
     * days — what the legacy page's own script opened with, even though the
     * controller defaulted to today only.
     *
     * @return array{0:string,1:string}
     */
    private function range(Request $request): array
    {
        $from = (string) ($request->query->get('start_date') ?? '');
        $to = (string) ($request->query->get('end_date') ?? '');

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

    /** A known branch key, or null for every branch. */
    private function branch(Request $request, array $branches): ?string
    {
        $raw = trim((string) ($request->query->get('branch_id') ?? ''));

        return isset($branches[$raw]) ? $raw : null;
    }
}