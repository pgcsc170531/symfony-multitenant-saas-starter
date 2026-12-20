<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\ReportSignature;
use App\Repository\DailyReportRepository;
use App\Repository\PosRepository;
use App\Repository\SettingRepository;
use App\Tenancy\TenantContext;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What the QR mark on a printed report opens: is this paper genuine?
 *
 * Public on purpose — the person holding the paper is the one scanning it, and
 * they have no login here. The link carries no secret: it names the day, the
 * outlet and a signature derived from the stored snapshot (ReportSignature).
 * The page recomputes that signature server-side and answers "genuine" only
 * when it matches the report ON FILE — an edited or invented paper cannot
 * produce a matching link.
 *
 * When it does match, the page shows the date, the outlet and the headline
 * figures so the reader can compare them with the sheet in their hand.
 */
final class VerifyController extends AbstractController
{
    private const KEYS = [
        'verify_document', 'document_genuine', 'document_not_genuine',
        'verify_genuine_note', 'verify_not_genuine_note', 'verified_document',
        'end_of_day_report', 'date', 'outlet', 'all_outlets', 'compiled_at',
        'today_sales', 'repayments_received', 'owed_by_customers', 'customer_deposits',
    ];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly DailyReportRepository $reports,
        private readonly PosRepository $pos,
        private readonly SettingRepository $setting,
        private readonly Translator $translator,
        #[Autowire('%env(APP_SECRET)%')]
        private readonly string $secret,
    ) {
    }

    #[Route('/verify/daily-report', name: 'verify_daily_report', methods: ['GET'])]
    public function dailyReport(Request $request): Response
    {
        $date = (string) $request->query->get('date', '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = '';
        }

        $outletId = (int) $request->query->get('outlet_id', '0');
        $sig = strtolower(trim((string) $request->query->get('sig', '')));

        $lang = (string) $request->query->get('lang', '');
        $locale = \in_array($lang, Translator::SUPPORTED, true) ? $lang : 'english';

        $report = ($date !== '' && $this->tenant->isResolved())
            ? $this->reports->report($date, $outletId)
            : null;

        $verified = $report !== null
            && ReportSignature::matches($sig, $report, $this->tenant->key(), $this->secret);

        $t = [];
        foreach (self::KEYS as $key) {
            $t[$key] = $this->translator->t($key, $locale);
        }

        $outlet = $outletId > 0 ? $this->pos->outlet($outletId) : null;

        $outletLabel = $outletId > 0
            ? (string) ($outlet['name'] ?? ('Outlet #' . $outletId))
            : $t['all_outlets'];

        $response = $this->render('verify/daily_report.html.twig', [
            'locale' => $locale,
            'dir' => $locale === 'arabic' ? 'rtl' : 'ltr',
            't' => $t,
            'verified' => $verified,
            'date' => $date,
            'outlet_label' => $outletLabel,
            'code' => $verified ? strtoupper(substr($sig, 0, 12)) : null,
            'compiled_at' => $verified ? (string) ($report['created_datetime'] ?? '') : null,
            'figures' => $verified ? [
                'total_sales' => (float) ($report['total_sales'] ?? 0),
                'total_repayments' => (float) ($report['total_repayments'] ?? 0),
                'owed' => (float) ($report['owed_by_customers'] ?? $report['outstanding_balance'] ?? 0),
                'deposits' => (float) ($report['customer_deposits'] ?? 0),
            ] : [],
            'currency' => $this->setting->currencySymbol(),
            'shop' => (string) $this->setting->get('site_name', ''),
            'css_ver' => (int) @filemtime(__DIR__ . '/../../public/assets/css/app.css'),
        ]);

        // A verification answer must never be cached: recompiling a day changes it.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
