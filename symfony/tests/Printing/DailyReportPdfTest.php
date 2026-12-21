<?php

declare(strict_types=1);

namespace App\Tests\Printing;

use App\Export\PdfBackdrop;
use App\Export\PdfWriter;
use App\Export\QrCode;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The daily report as a PDF — the document, not a screen.
 *
 * No kernel and no database: the template is rendered with a snapshot fixture
 * and handed to the real PdfWriter. What is locked here:
 *
 *  • the paper prints the snapshot's figures and names (one source with the
 *    screen — both read the compiled day);
 *  • the footer (software's line, QR mark, "Page n of m") is on EVERY page —
 *    an `@page` rule in the stylesheet silently drops it from page 2 onward in
 *    mPDF, so the template must not carry one;
 *  • the letterhead is the shop's own: its name on the left, the report on the
 *    right;
 *  • the file is a real, valid PDF.
 */
final class DailyReportPdfTest extends TestCase
{
    private function template(string $currency = 'NGN'): string
    {
        $twig = new Environment(new FilesystemLoader(__DIR__ . '/../../templates'), [
            'autoescape' => 'html',
        ]);

        $t = [];
        foreach ([
            'end_of_day_report', 'today_sales', 'today_purchases', 'expenses',
            'repayments_received', 'credit_sales_today', 'outstanding_balance',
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
        ] as $key) {
            $t[$key] = $key;
        }

        // The page counter reads as a sentence in the footer, not as a key.
        $t['page'] = 'Page';
        $t['of'] = 'of';
        $t['total'] = 'Total';
        $t['compiled_at'] = 'Compiled on';

        $outstanding = [
            ['id' => 128, 'name' => 'ahmad', 'mobile' => '', 'balance' => 1000.0],
            ['id' => 23, 'name' => '', 'mobile' => '', 'balance' => 450.0],
        ];

        $report = [
            'created_datetime' => '2026-12-20 01:33:21',
            'total_sales' => 4500, 'total_returns' => 0, 'total_tax' => 0,
            'total_debits' => 2300, 'cash_total' => 1500, 'transfer_total' => 0,
            'other_payment_total' => 700, 'total_repayments' => 2175,
            'total_stock_in' => 0, 'total_expenses' => 0, 'outstanding_balance' => 1450,
            'sales_items' => [['name' => 'Demo Product', 'qty' => 3, 'amount' => 4500]],
            'stock_in_items' => [],
            'payment_methods' => [
                ['method' => 'Cash', 'amount' => 1500],
                ['method' => 'POS', 'amount' => 400],
                ['method' => 'DEPOSIT', 'amount' => 300],
            ],
            'expense_items' => [],
            'repayment_items' => [[
                'customer' => 'ahmad', 'amount' => 75.0, 'method' => 'Cash',
                'note' => null, 'reference' => 'RCP000061', 'at' => '2026-12-20 00:11:20',
            ]],
            'return_items' => [],
            'po_created_items' => [], 'top_customers' => [],
            'cashier_data' => [['name' => 'Demo Admin', 'orders' => 3, 'sales' => 4500]],
        ];

        return $twig->render('dailyreport/pdf.html.twig', [
            'lang' => 'en',
            'dir' => 'ltr',
            't' => $t,
            'report' => $report,
            'date' => '2026-12-20',
            'outlet_id' => 0,
            'outlet_label' => 'All Outlets',
            'restaurant_mode' => false,
            'sums' => [
                'sold_qty' => 3, 'sold_amount' => 4500, 'stock_qty' => 0, 'stock_total' => 0,
                'methods_amount' => 2200, 'expenses_amount' => 0, 'repayments_amount' => 75,
                'returns_qty' => 0, 'returns_amount' => 0, 'po_total' => 0,
                'cashier_orders' => 3, 'cashier_sales' => 4500,
            ],
            'balances' => ['split' => true, 'owed' => 1450, 'deposits' => 1900, 'net' => -450],
            'outstanding_items' => $outstanding,
            'deposit_items' => [],
            'currency' => $currency,
            'accent' => '#0F766E',
            'logo_data' => null,
            'qr' => (new QrCode())->dataUri('https://salepoint.ng'),
            'shop' => [
                'name' => 'Demo Store',
                'address' => '1 Market Road',
                'phone' => '08000000000',
            ],
        ]);
    }

    public function testTheDocumentPrintsTheSnapshotsFiguresAndNames(): void
    {
        $html = $this->template();

        // The day's figures, the two balance lines and the customers behind them.
        self::assertStringContainsString('4,500.00', $html);
        self::assertStringContainsString('1,450.00', $html);
        self::assertStringContainsString('1,900.00', $html);
        self::assertStringContainsString('ahmad', $html);
        self::assertStringContainsString('#23', $html, 'a carried balance whose customer row is gone still prints');
        self::assertStringContainsString('Demo Product', $html);
        self::assertStringContainsString('Total', $html);

        // Empty sections are printed too — the whole report for the day.
        self::assertStringContainsString('no_records', $html);
    }

    public function testTheLetterheadIsTheShopsOwnIdentity(): void
    {
        $html = $this->template();

        self::assertStringContainsString('Demo Store', $html);
        self::assertStringContainsString('1 Market Road', $html);
        self::assertStringContainsString('end_of_day_report', $html);
        self::assertStringContainsString('All Outlets', $html);
    }

    public function testThePaperSaysWhenItWasCompiledAndNamesEachReceipt(): void
    {
        $html = $this->template();

        // A snapshot without its timestamp cannot be trusted or reconciled.
        self::assertStringContainsString('Compiled on 20 Dec 2026 01:33', $html);

        // The ledger lists the tenders under their own names — the deposit the
        // customer spent is not hidden in an "Others" lump — and the payments
        // list carries the receipt and the time so it can be traced back.
        self::assertStringContainsString('DEPOSIT', $html);
        self::assertStringContainsString('RCP000061', $html);
        self::assertStringContainsString('00:11', $html);
    }

    public function testTheTemplateCarriesNoPageRuleBecauseItWouldDropTheFooter(): void
    {
        // mPDF applies an @page box to page 1 only; every later page then falls
        // back to a bare box with no footer. Paper size belongs to PdfWriter.
        self::assertSame(
            0,
            preg_match('/@page\s*\{/', $this->template()),
            'an @page rule in the document stylesheet makes mPDF drop the footer from page 2 onward'
        );
    }

    public function testTheFooterIsDrawnOnEveryPage(): void
    {
        // The template hands mPDF one footer block and switches it on for
        // every page, with mPDF's own page counters.
        $html = $this->template();
        self::assertStringContainsString('<htmlpagefooter name="docFoot">', $html);
        self::assertStringContainsString('<sethtmlpagefooter name="docFoot" value="on" />', $html);
        self::assertStringContainsString('{PAGENO}', $html);
        self::assertStringContainsString('{nbpg}', $html);

        $writer = new PdfWriter();
        $band = (new PdfBackdrop())->band('#0F766E');

        $pdf = $writer->bytes($html, [
            'decor' => [
                'path' => $band,
                'width' => PdfBackdrop::BAND_WIDTH,
                'height' => PdfBackdrop::BAND_HEIGHT,
                'x' => 0,
                'y' => 0,
            ],
        ]);

        self::assertStringStartsWith('%PDF-', $pdf);

        preg_match('/\/Count (\d+)/', $pdf, $count);
        $pages = (int) ($count[1] ?? 0);
        self::assertGreaterThanOrEqual(2, $pages, 'this fixture runs over more than one page');

        /*
         * The footer is set in the report's embedded UTF-8 face, so its text
         * lives in the page as glyph ids — it has to be read back out of the
         * finished file the way a reader would. poppler is a dev tool: without
         * it the rendered-text half of this check is skipped, never faked.
         */
        if (!function_exists('shell_exec') || trim((string) shell_exec('command -v pdftotext')) === '') {
            self::markTestSkipped('pdftotext (poppler-utils) is needed to read the rendered page text');
        }

        $file = tempnam(sys_get_temp_dir(), 'dr') . '.pdf';
        file_put_contents($file, $pdf);

        try {
            for ($page = 1; $page <= $pages; $page++) {
                $text = (string) shell_exec(sprintf(
                    'pdftotext -f %1$d -l %1$d -layout %2$s -',
                    $page,
                    escapeshellarg($file)
                ));

                self::assertStringContainsString(
                    'Salepoint.ng',
                    $text,
                    'page ' . $page . ' carries the software line'
                );
                self::assertStringContainsString(
                    'Page ' . $page . ' of ' . $pages,
                    preg_replace('/\s+/', ' ', $text),
                    'page ' . $page . ' carries its number out of ' . $pages
                );
            }
        } finally {
            @unlink($file);
        }
    }
}
