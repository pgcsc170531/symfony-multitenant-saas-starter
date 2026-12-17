<?php

namespace App\Controller;

use App\Http\AppPayload;
use App\Http\Csrf;
use App\Repository\DailyReportRepository;
use App\Repository\RestaurantRepository;
use App\Repository\PosRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The day's sales slip — the paper a shop hands the owner at closing.
 *
 * Ported from `Dailyreport::sales_slip()` at the SAME URL, so the till's print
 * link and any bookmark still work. It prints the COMPILED snapshot
 * (`daily_reports`), never today's tables: a late sync must not change a slip that
 * was already handed over. Missing day => compiled first, like the legacy action.
 *
 * `detail=0` is the 80 mm summary slip. `detail=1` is the A4 sheet with the
 * per-product ledger — that ledger is not ported yet, so the A4 variant is not
 * offered rather than printed without its tables.
 */
final class DailyReportController extends AbstractController
{
    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly DailyReportRepository $reports,
        private readonly RestaurantRepository $restaurant,
        private readonly SettingRepository $setting,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly PosRepository $pos,
        private readonly Permissions $permissions,
        private readonly AppPayload $payload,
        private readonly Csrf $csrf,
    ) {
    }

    private const STOCK_STRINGS = [
        'daily_stock', 'date', 'outlet', 'all_outlets', 'get_report', 'product_name',
        'price', 'current_qty', 'qty', 'value', 'no_records',
    ];

    private const STRINGS = [
        'daily_report', 'date', 'choose_outlet', 'all_outlets', 'compile',
        'outlets', 'total_amount', 'stock', 'expenses', 'action', 'view',
        'no_records', 'reports',
    ];

    /**
     * The report screen — the compiled days, and the button that compiles one.
     *
     * Same shape as `Dailyreport::index()`: a date + outlet form on top of a table of
     * the last thirty snapshots. Compiling is a GET, exactly as it is in CI3, because
     * that is the URL every shop already has bookmarked and in their cron notes.
     */
    #[Route('/dailyreport', name: 'dailyreport', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);

        $reports = $this->reports->recent(30);

        // A branch operator only ever sees their own outlet's days.
        if ($user->role !== 1) {
            $reports = array_values(array_filter(
                $reports,
                static fn (array $r): bool => (int) $r['outlet_id'] === (int) $user->outlet
            ));
        }

        $data = $this->payload->shell($user, $this->translator->t('daily_report', $user->locale), 'daily_report', self::STRINGS);
        $data += [
            'csrf' => $token,
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '',
        ];

        return $this->csrf->attach($this->render('dailyreport/index.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'reports' => $reports,
            'outlets' => $this->pos->outlets(),
            'today' => date('Y-m-d'),
            'can_see_all_outlets' => $user->role === 1,
        ]), $token);
    }

    /**
     * Compile a day, then land on it. The legacy action also redirects to the report,
     * so a shop that keeps the URL in a bookmark still ends up looking at figures.
     */
    #[Route('/dailyreport/compile', name: 'dailyreport_compile', methods: ['GET'])]
    public function compile(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $date = (string) $request->query->get('date', '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }

        $outletId = (int) $request->query->get('outlet_id', (string) $user->outlet);

        if ($user->role !== 1) {
            $outletId = (int) $user->outlet;
        }

        $this->reports->compile($date, $outletId);

        return $this->redirect('/dailyreport/view?date=' . $date . '&outlet_id=' . $outletId);
    }

    /**
     * One compiled day, on screen — `Dailyreport::view()`.
     *
     * Reads the snapshot and nothing else, so what the owner sees at 20:00 is what
     * the paper said at 20:00, even if a till syncs at 20:05. The section order is
     * the legacy page's order.
     */
    #[Route('/dailyreport/view', name: 'dailyreport_view', methods: ['GET'])]
    public function view(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $date = (string) $request->query->get('date', '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }

        $outletId = (int) $request->query->get('outlet_id', '0');
        if ($user->role !== 1) {
            $outletId = (int) $user->outlet;
        }

        $report = $this->reports->ensure($date, $outletId);

        if ($report === null) {
            throw $this->createNotFoundException('That day has not been compiled.');
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);

        $keys = [
            'daily_report', 'back', 'print', 'summary_only', 'with_items', 'date', 'outlet',
            'today_sales', 'cash', 'transfer_bank', 'others', 'tax', 'credit_sales_today',
            'returns', 'expenses', 'today_purchases', 'repayments_received',
            'outstanding_balance', 'payment_methods', 'payment_method', 'amount',
            'cashier_accountability', 'sales_person', 'orders', 'sold_items', 'name',
            'qty', 'total', 'stock_in_items', 'unit_cost', 'expense_details', 'category',
            'reason', 'customer', 'paid_by', 'returned_items', 'purchase_orders_created',
            'po_number', 'supplier', 'top_customers', 'no_records', 'margin',
            'margin_percent', 'running_cost', 'purchase_orders_created', 'po_number',
            'open_sheet', 'running_cost_today', 'running_cost_not_today',
            'supplier', 'top_customers', 'sold_items', 'stock_in_items', 'unit_cost',
        'daily_stock', 'product_name', 'price', 'current_qty', 'value', 'get_report',
        ];

        $data = $this->payload->shell($user, $this->translator->t('daily_report', $user->locale), 'daily_report', $keys);
        $data += [
            'csrf' => $token,
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '',
        ];

        return $this->csrf->attach($this->render('dailyreport/view.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'report' => $report,
            'date' => $date,
            'outlet_id' => $outletId,
            'outlet_label' => $outletId > 0 ? ($this->outletName($outletId) ?? ('Outlet #' . $outletId)) : null,
            'pos_total' => (float) ($report['pos_total'] ?? 0),
            'other_rest' => (float) ($report['other_payment_total'] ?? 0) - (float) ($report['pos_total'] ?? 0),
            'restaurant_mode' => $this->restaurant->isRestaurantMode(),
            'restaurant_entered' => $outletId > 0 && $this->restaurant->sheet($outletId, $date) !== null,
        ]), $token);
    }

    /**
     * Daily Stock — `Reports::daily_stock()`.
     *
     * Every product in stock, with the quantity it HAD on the chosen day (the same
     * reverse walk the sales slip uses) next to what is on the shelf now, because
     * the two disagreeing is the whole point of the report.
     */
    #[Route('/reports/daily_stock', name: 'reports_daily_stock', methods: ['GET'])]
    public function dailyStock(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $date = (string) $request->query->get('search_date', '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }

        // 0 = all outlets, which is what the legacy screen calls "-".
        $outletId = (int) $request->query->get('outlet_id', '0');
        if ($user->role !== 1) {
            $outletId = (int) $user->outlet;
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);

        $report = $this->reports->stockOnDate($date, $outletId);

        $data = $this->payload->shell($user, $this->translator->t('daily_stock', $user->locale), 'daily_stock', self::STOCK_STRINGS);
        $data += [
            'csrf' => $token,
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '',
        ];

        return $this->csrf->attach($this->render('reports/daily_stock.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'rows' => $report['rows'],
            'total_value' => $report['total_value'],
            'current_total' => $report['current_total'],
            'date' => $date,
            'outlet_id' => $outletId,
            'outlets' => $this->pos->outlets(),
            'can_see_all_outlets' => $user->role === 1,
        ]), $token);
    }

    #[Route('/dailyreport/sales_slip', name: 'dailyreport_sales_slip', methods: ['GET'])]
    public function salesSlip(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $date = (string) $request->query->get('date', '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }

        $outletId = (int) $request->query->get('outlet_id', (string) $user->outlet);
        if ($outletId < 0) {
            $outletId = 0;
        }

        // A branch operator sees their own outlet; head office may ask for any.
        if ($user->role !== 1) {
            $outletId = (int) $user->outlet;
        }

        $report = $this->reports->ensure($date, $outletId);

        if ($report === null) {
            throw $this->createNotFoundException('That day has not been compiled.');
        }

        $user = $this->locale->apply($user, $request);

        $orderCount = 0;
        foreach (($report['cashier_data'] ?? []) as $row) {
            $orderCount += (int) ($row['orders'] ?? 0);
        }

        $unitsSold = 0.0;
        foreach (($report['sales_items'] ?? []) as $row) {
            $unitsSold += (float) ($row['qty'] ?? 0);
        }

        $outletLabel = $outletId > 0
            ? (string) ($this->outletName($outletId) ?? ('Outlet #' . $outletId))
            : $this->t($user->locale, 'all_outlets');

        // The opening / sold / closing totals the slip prints above the itemised
        // table — computed from the SNAPSHOTTED ledger, never from live stock.
        $ledger = is_array($report['item_ledger'] ?? null) ? $report['item_ledger'] : [];
        $tot = ['open_qty' => 0.0, 'open_val' => 0.0, 'sold_qty' => 0.0, 'sold_val' => 0.0,
                'close_qty' => 0.0, 'close_val' => 0.0];

        foreach ($ledger as $it) {
            $price = (float) ($it['price'] ?? 0);
            $oq = (float) ($it['opening'] ?? 0);
            $sq = (float) ($it['sold'] ?? 0);
            $cq = (float) ($it['closing'] ?? 0);

            $tot['open_qty'] += $oq;
            $tot['open_val'] += (float) ($it['opening_value'] ?? ($oq * $price));
            $tot['sold_qty'] += $sq;
            $tot['sold_val'] += (float) ($it['sold_value'] ?? ($sq * $price));
            $tot['close_qty'] += $cq;
            $tot['close_val'] += (float) ($it['closing_value'] ?? ($cq * $price));
        }

        $posTotal = (float) ($report['pos_total'] ?? 0);
        $otherTotal = (float) ($report['other_payment_total'] ?? 0);

        return $this->render('dailyreport/sales_slip.html.twig', [
            'locale' => $user->locale,
            'dir' => $user->locale === 'arabic' ? 'rtl' : 'ltr',
            't' => [
                'print' => $this->t($user->locale, 'print'),
                'close' => $this->t($user->locale, 'close'),
                'daily_sales_report' => $this->t($user->locale, 'daily_sales_report'),
                'today_sales' => $this->t($user->locale, 'today_sales'),
                'cash' => $this->t($user->locale, 'cash'),
                'transfer_bank' => $this->t($user->locale, 'transfer_bank'),
                'pos' => $this->t($user->locale, 'pos'),
                'others' => $this->t($user->locale, 'others'),
                'credit_sales_today' => $this->t($user->locale, 'credit_sales_today'),
                'sold_items' => $this->t($user->locale, 'sold_items'),
                'orders' => $this->t($user->locale, 'orders'),
                'opening' => $this->t($user->locale, 'opening'),
                'add' => $this->t($user->locale, 'add'),
                'sold' => $this->t($user->locale, 'sold'),
                'closing' => $this->t($user->locale, 'closing'),
                'days_left' => $this->t($user->locale, 'days_left'),
                'value' => $this->t($user->locale, 'value'),
                'total_value' => $this->t($user->locale, 'total_value'),
                'name' => $this->t($user->locale, 'name'),
                'qty' => $this->t($user->locale, 'qty'),
                'variance' => $this->t($user->locale, 'variance'),
                'prepared_by' => $this->t($user->locale, 'prepared_by'),
                'business_address' => $this->t($user->locale, 'business_address'),
                'business_phone' => $this->t($user->locale, 'business_phone'),
            ],
            'date' => $date,
            'report' => $report,
            'outlet_label' => $outletLabel,
            'order_count' => $orderCount,
            'units_sold' => $unitsSold,
            'pos_total' => $posTotal,
            'detail' => ((int) $request->query->get('detail', '0')) === 1 ? 1 : 0,
            'item_ledger' => $ledger,
            'ledger_totals' => $tot,
            'other_rest' => $otherTotal - $posTotal,
            'currency' => $this->setting->currencySymbol(),
            'brand' => (string) ($_ENV['SP_BRAND'] ?? 'Salepoint'),
            'shop' => [
                'name' => (string) $this->setting->get('site_name', ''),
                'logo' => (string) $this->setting->get('site_logo', ''),
                'address' => (string) $this->setting->get('business_address', ''),
                'phone' => (string) $this->setting->get('business_phone', ''),
            ],
            'prepared_by' => (string) $user->name,
        ]);
    }

    private function outletName(int $id): ?string
    {
        $outlet = $this->pos->outlet($id);

        return $outlet === null ? null : (string) $outlet['name'];
    }

    private function t(string $locale, string $key): string
    {
        return $this->translator->t($key, $locale);
    }
}
