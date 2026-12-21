<?php

namespace App\Controller;

use App\Domain\ReportSignature;
use App\Export\PdfBackdrop;
use App\Export\PdfWriter;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Repository\DailyReportRepository;
use App\Repository\RestaurantRepository;
use App\Repository\PosRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
use App\Security\Permissions;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\LogoStore;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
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
        private readonly PdfWriter $pdf,
        private readonly PdfBackdrop $backdrop,
        private readonly LogoStore $logo,
        private readonly TenantContext $tenant,
        #[Autowire('%env(APP_SECRET)%')]
        private readonly string $secret,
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
        'all_outlets', 'owed_by_customers', 'owed_by_customers_note',
        'customer_deposits', 'balance', 'mobile',
        'compiled_at', 'receipt_no', 'time', 'variance', 'does_not_reconcile',
        'net_sales',
        ];

        $data = $this->payload->shell($user, $this->translator->t('daily_report', $user->locale), 'daily_report', $keys);
        $data += [
            'csrf' => $token,
            'currency' => $this->setting->currencySymbol(),
            'pageJs' => '',
        ];

        // Does the day add up? Every tender the customer paid with — whatever
        // the method is called — plus the credit handed out must equal the
        // sales recorded. The screen shows the sum so the reader can see it tie;
        // when it cannot tie it says so instead of hiding the difference.
        $tendered = 0.0;
        foreach ((array) ($report['payment_methods'] ?? []) as $row) {
            $tendered += (float) ($row['amount'] ?? 0);
        }
        $credit = (float) ($report['total_debits'] ?? 0);
        $sales = (float) ($report['total_sales'] ?? 0);

        return $this->csrf->attach($this->render('dailyreport/view.html.twig', $data + [
            'app_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'report' => $report,
            'date' => $date,
            'outlet_id' => $outletId,
            'outlet_label' => $outletId > 0 ? ($this->outletName($outletId) ?? ('Outlet #' . $outletId)) : null,
            'pos_total' => (float) ($report['pos_total'] ?? 0),
            'other_rest' => (float) ($report['other_payment_total'] ?? 0) - (float) ($report['pos_total'] ?? 0),
            'balances' => $this->balances($report),
            'outstanding_items' => \is_array($report['outstanding_items'] ?? null) ? $report['outstanding_items'] : [],
            'deposit_items' => \is_array($report['deposit_items'] ?? null) ? $report['deposit_items'] : [],
            'compiled_at' => (string) ($report['created_datetime'] ?? ''),
            'settled' => [
                'tenders' => round($tendered, 2),
                'credit' => round($credit, 2),
                'total' => round($tendered + $credit, 2),
                'sales' => round($sales, 2),
                'difference' => round($sales - $tendered - $credit, 2),
            ],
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
        $tot = ['open_qty' => 0.0, 'open_val' => 0.0, 'add_qty' => 0.0, 'add_val' => 0.0,
                'sold_qty' => 0.0, 'sold_val' => 0.0,
                'close_qty' => 0.0, 'close_val' => 0.0];

        foreach ($ledger as $it) {
            $price = (float) ($it['price'] ?? 0);
            $oq = (float) ($it['opening'] ?? 0);
            $aq = (float) ($it['add'] ?? 0);
            $sq = (float) ($it['sold'] ?? 0);
            $cq = (float) ($it['closing'] ?? 0);

            $tot['open_qty'] += $oq;
            $tot['open_val'] += (float) ($it['opening_value'] ?? ($oq * $price));
            $tot['add_qty'] += $aq;
            $tot['add_val'] += $aq * $price;
            $tot['sold_qty'] += $sq;
            $tot['sold_val'] += (float) ($it['sold_value'] ?? ($sq * $price));
            $tot['close_qty'] += $cq;
            $tot['close_val'] += (float) ($it['closing_value'] ?? ($cq * $price));
        }

        $posTotal = (float) ($report['pos_total'] ?? 0);
        $otherTotal = (float) ($report['other_payment_total'] ?? 0);
        $detail = ((int) $request->query->get('detail', '0')) === 1 ? 1 : 0;

        $strings = [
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
            'stock_cover_days' => $this->t($user->locale, 'stock_cover_days'),
            'stock_cover_note' => $this->t($user->locale, 'stock_cover_note'),
            'value' => $this->t($user->locale, 'value'),
            'total_value' => $this->t($user->locale, 'total_value'),
            'name' => $this->t($user->locale, 'name'),
            'qty' => $this->t($user->locale, 'qty'),
            'variance' => $this->t($user->locale, 'variance'),
            'prepared_by' => $this->t($user->locale, 'prepared_by'),
            'approved_by' => $this->t($user->locale, 'approved_by'),
            'business_address' => $this->t($user->locale, 'business_address'),
            'business_phone' => $this->t($user->locale, 'business_phone'),
            'page' => $this->t($user->locale, 'page'),
            'of' => $this->t($user->locale, 'of'),
            'total' => $this->t($user->locale, 'total'),
            'compiled_at' => $this->t($user->locale, 'compiled_at'),
        ];

        $shopName = (string) $this->setting->get('site_name', '');

        // The itemised slip is the sheet that gets forwarded to an owner or an
        // accountant, so it is a PDF, not a print window. The 80 mm summary
        // stays an HTML receipt for the till's thermal printer.
        if ($detail === 1) {
            $accent = (string) ($this->setting->get('primary_color', '') ?: '#2563EB');
            $logoFile = $this->logo->absolutePath((string) $this->setting->get('site_logo', ''));

            $html = $this->renderView('dailyreport/sales_slip_pdf.html.twig', [
                'lang' => $user->locale === 'arabic' ? 'ar' : ($user->locale === 'french' ? 'fr' : 'en'),
                'dir' => $user->locale === 'arabic' ? 'rtl' : 'ltr',
                't' => $strings,
                'report' => $report,
                'date' => $date,
                'outlet_label' => $outletLabel,
                'order_count' => $orderCount,
                'units_sold' => $unitsSold,
                'pos_total' => $posTotal,
                'other_rest' => $otherTotal - $posTotal,
                'item_ledger' => $ledger,
                'ledger_totals' => $tot,
                'currency' => $this->setting->currencySymbol(),
                'accent' => $accent,
                'initial' => mb_strtoupper(mb_substr($shopName !== '' ? $shopName : 'S', 0, 1)),
                'logo_data' => $this->imageDataUri($logoFile),
                'prepared_by' => (string) $user->name,
                'shop' => [
                    'name' => $shopName,
                    'address' => (string) $this->setting->get('business_address', ''),
                    'phone' => (string) $this->setting->get('business_phone', ''),
                ],
            ]);

            $band = $this->backdrop->band($accent);

            return $this->pdf->inline(
                'daily-sales-report-' . $date . '.pdf',
                $html,
                [
                    'decor' => $band === null ? null : [
                        'path' => $band,
                        'width' => PdfBackdrop::BAND_WIDTH,
                        'height' => PdfBackdrop::BAND_HEIGHT,
                        'x' => 0,
                        'y' => 0,
                    ],
                    'title' => $strings['daily_sales_report'] . ' — ' . $shopName . ' — ' . $date,
                ]
            );
        }

        return $this->render('dailyreport/sales_slip.html.twig', [
            'locale' => $user->locale,
            'dir' => $user->locale === 'arabic' ? 'rtl' : 'ltr',
            't' => $strings,
            'date' => $date,
            'report' => $report,
            'outlet_label' => $outletLabel,
            'order_count' => $orderCount,
            'units_sold' => $unitsSold,
            'pos_total' => $posTotal,
            'detail' => 0,
            'item_ledger' => $ledger,
            'ledger_totals' => $tot,
            'other_rest' => $otherTotal - $posTotal,
            'currency' => $this->setting->currencySymbol(),
            'brand' => (string) ($_ENV['SP_BRAND'] ?? 'Salepoint'),
            'shop' => [
                'name' => $shopName,
                'logo' => (string) $this->setting->get('site_logo', ''),
                'address' => (string) $this->setting->get('business_address', ''),
                'phone' => (string) $this->setting->get('business_phone', ''),
            ],
            'prepared_by' => (string) $user->name,
        ]);
    }

    /**
     * The day's paper — `Dailyreport::pdf()`.
     *
     * The same URL and the same figures as the screen: it prints the COMPILED
     * snapshot and nothing else, and compiles the day first when nobody has yet,
     * exactly as the legacy action does. Laid out as A4 sheets; the page script packs
     * the blocks into sheets and numbers them, so the footer's "Page n of m" is true
     * rather than a promise the browser cannot keep.
     */
    #[Route('/dailyreport/pdf', name: 'dailyreport_pdf', methods: ['GET'])]
    public function pdf(Request $request): Response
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

        // A branch operator prints their own outlet; head office may ask for any.
        if ($user->role !== 1) {
            $outletId = (int) $user->outlet;
        }

        $report = $this->reports->ensure($date, $outletId);

        if ($report === null) {
            throw $this->createNotFoundException('That day has not been compiled.');
        }

        $user = $this->locale->apply($user, $request);

        $keys = [
            'end_of_day_report', 'print', 'close', 'back', 'today_sales', 'today_purchases',
            'expenses', 'repayments_received', 'credit_sales_today', 'outstanding_balance',
            'returns', 'tax', 'cash', 'transfer_bank', 'others', 'sold_items',
            'stock_in_items', 'payment_methods', 'expense_details', 'returned_items',
            'purchase_orders_created', 'top_customers', 'cashier_accountability', 'name',
            'qty', 'total_amount', 'total', 'unit_cost', 'category', 'reason',
            'payment_method', 'amount', 'customer', 'paid_by', 'po_number', 'supplier',
            'sales_person', 'orders', 'no_records', 'prepared_by', 'approved_by',
            'thank_you', 'running_cost', 'margin', 'page', 'of', 'all_outlets',
            'sales', 'payments', 'description', 'owed_by_customers',
            'owed_by_customers_note', 'customer_deposits', 'balance', 'mobile',
            'scan_to_verify', 'compiled_at', 'receipt_no', 'time', 'net_sales',
        ];

        $t = [];
        foreach ($keys as $key) {
            $t[$key] = $this->t($user->locale, $key);
        }

        $outletLabel = $outletId > 0
            ? (string) ($this->outletName($outletId) ?? ('Outlet #' . $outletId))
            : $t['all_outlets'];

        $restaurantMode = $this->restaurant->isRestaurantMode();

        // Column totals for the detail tables — the sum of the rows the paper
        // actually prints, so a reader can foot the column with a pen.
        $sum = static function (array $rows, string $key): float {
            $total = 0.0;
            foreach ($rows as $row) {
                $total += (float) ($row[$key] ?? 0);
            }

            return $total;
        };

        $salesItems = \is_array($report['sales_items'] ?? null) ? $report['sales_items'] : [];
        $stockItems = \is_array($report['stock_in_items'] ?? null) ? $report['stock_in_items'] : [];
        $methodRows = \is_array($report['payment_methods'] ?? null) ? $report['payment_methods'] : [];
        $expenseRows = \is_array($report['expense_items'] ?? null) ? $report['expense_items'] : [];
        $repayRows = \is_array($report['repayment_items'] ?? null) ? $report['repayment_items'] : [];
        $returnRows = \is_array($report['return_items'] ?? null) ? $report['return_items'] : [];
        $poRows = \is_array($report['po_created_items'] ?? null) ? $report['po_created_items'] : [];
        $cashierRows = \is_array($report['cashier_data'] ?? null) ? $report['cashier_data'] : [];

        $sums = [
            'sold_qty' => $sum($salesItems, 'qty'),
            'sold_amount' => $sum($salesItems, 'amount'),
            'stock_qty' => $sum($stockItems, 'qty'),
            'stock_total' => $sum($stockItems, 'total'),
            'methods_amount' => $sum($methodRows, 'amount'),
            'expenses_amount' => $sum($expenseRows, 'amount'),
            'repayments_amount' => $sum($repayRows, 'amount'),
            'returns_qty' => $sum($returnRows, 'qty'),
            'returns_amount' => $sum($returnRows, 'amount'),
            'po_total' => $sum($poRows, 'total'),
            'cashier_orders' => (int) $sum($cashierRows, 'orders'),
            'cashier_sales' => $sum($cashierRows, 'sales'),
        ];

        $shopName = (string) $this->setting->get('site_name', '');
        $logoFile = $this->logo->absolutePath((string) $this->setting->get('site_logo', ''));
        $accent = (string) ($this->setting->get('primary_color', '') ?: '#2563EB');

        /*
         * The QR mark proves the paper, it does not advertise: it opens the public
         * verification page for THIS day on THIS business's own host. The link
         * carries a signature derived from the stored snapshot, so an edited sheet
         * cannot reproduce it and a reprinted one always does.
         */
        $signature = ReportSignature::sign($report, $this->tenant->key(), $this->secret);
        $verifyUrl = $request->getSchemeAndHttpHost() . '/verify/daily-report?' . http_build_query([
            'date' => $date,
            'outlet_id' => $outletId,
            'sig' => $signature,
        ]);

        $html = $this->renderView('dailyreport/pdf.html.twig', [
            'lang' => $user->locale === 'arabic' ? 'ar' : ($user->locale === 'french' ? 'fr' : 'en'),
            'dir' => $user->locale === 'arabic' ? 'rtl' : 'ltr',
            't' => $t,
            'report' => $report,
            'date' => $date,
            'outlet_id' => $outletId,
            'outlet_label' => $outletLabel,
            'restaurant_mode' => $restaurantMode,
            'sums' => $sums,
            'balances' => $this->balances($report),
            'outstanding_items' => \is_array($report['outstanding_items'] ?? null) ? $report['outstanding_items'] : [],
            'deposit_items' => \is_array($report['deposit_items'] ?? null) ? $report['deposit_items'] : [],
            'currency' => $this->setting->currencySymbol(),
            'accent' => $accent,
            'initial' => mb_strtoupper(mb_substr($shopName !== '' ? $shopName : 'S', 0, 1)),
            'logo_data' => $this->imageDataUri($logoFile),
            'qr' => $this->pdf->qr($verifyUrl),
            'verify_code' => strtoupper(substr($signature, 0, 12)),
            'shop' => [
                'name' => $shopName,
                'address' => (string) $this->setting->get('business_address', ''),
                'phone' => (string) $this->setting->get('business_phone', ''),
            ],
        ]);

        // The one-sided decoration down the left edge of every page: the business's
        // own accent, a fine lattice, a solid rule on the outer edge. It sits
        // behind the text and never covers a figure.
        $band = $this->backdrop->band($accent);

        // "end-of-day-2026-12-20.pdf" — the day, not a timestamp: the paper is
        // filed by day.
        return $this->pdf->inline(
            'end-of-day-' . $date . '.pdf',
            $html,
            [
                'decor' => $band === null ? null : [
                    'path' => $band,
                    'width' => PdfBackdrop::BAND_WIDTH,
                    'height' => PdfBackdrop::BAND_HEIGHT,
                    'x' => 0,
                    'y' => 0,
                ],
                'title' => $t['end_of_day_report'] . ' — ' . $shopName . ' — ' . $date,
            ]
        );
    }

    /** The logo as a data URI, so the PDF carries its own picture (no network). */
    private function imageDataUri(string $file): ?string
    {
        if ($file === '' || !is_file($file) || !is_readable($file)) {
            return null;
        }

        $info = @getimagesize($file);
        $mime = \is_array($info) ? (string) ($info['mime'] ?? '') : '';
        $bytes = @file_get_contents($file);

        if ($bytes === false || !str_starts_with($mime, 'image/')) {
            return null;
        }

        return 'data:' . $mime . ';base64,' . base64_encode($bytes);
    }

    /**
     * The day's balances: what customers owe the shop and what the shop holds for
     * them, kept apart (db_upgrade_051). `net` is the figure the Customers screen
     * totals; days compiled before the split carry only that net figure, so the
     * paper falls back to it instead of printing two zeros.
     *
     * @param array<string,mixed> $report
     *
     * @return array{split: bool, owed: float, deposits: float, net: float}
     */
    private function balances(array $report): array
    {
        $owed = $report['owed_by_customers'] ?? null;
        $deposits = $report['customer_deposits'] ?? null;

        return [
            'split' => $owed !== null && $deposits !== null,
            'owed' => (float) ($owed ?? 0),
            'deposits' => (float) ($deposits ?? 0),
            'net' => (float) ($report['outstanding_balance'] ?? 0),
        ];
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
