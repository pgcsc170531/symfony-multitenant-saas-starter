<?php

namespace App\Controller;

use App\Repository\DailyReportRepository;
use App\Repository\PosRepository;
use App\Repository\SettingRepository;
use App\Security\Ci3SessionBridge;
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
        private readonly SettingRepository $setting,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly PosRepository $pos,
    ) {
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
