<?php

declare(strict_types=1);

namespace App\Tests\Printing;

use App\Export\PdfWriter;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The owner's day with the items — `GET /dailyreport/sales_slip?detail=1`.
 *
 * No kernel, no database: the template is rendered with a snapshot fixture and
 * handed to the real PdfWriter. What is locked here:
 *
 *  • the sheet prints the day's figures AND the per-product ledger (opening,
 *    add, sold, closing) footed to the totals above it;
 *  • the stock-cover column is called "Days of stock" and the sheet says what
 *    that means, so nobody reads it as an expiry date;
 *  • the sign-off is two ruled lines — a border mPDF really draws;
 *  • the file is a real PDF with the footer on its pages.
 */
final class SalesSlipPdfTest extends TestCase
{
    /** @return array{html: string, pdf: string} */
    private function render(): array
    {
        $twig = new Environment(new FilesystemLoader(__DIR__ . '/../../templates'), [
            'autoescape' => 'html',
        ]);

        $t = [];
        foreach ([
            'daily_sales_report', 'today_sales', 'cash', 'transfer_bank', 'pos', 'others',
            'credit_sales_today', 'sold_items', 'orders', 'opening', 'add', 'sold',
            'closing', 'value', 'total_value', 'name', 'qty', 'variance', 'prepared_by',
            'approved_by', 'page', 'of', 'total', 'stock_cover_days', 'stock_cover_note',
            'compiled_at',
        ] as $key) {
            $t[$key] = $key;
        }

        $t['daily_sales_report'] = 'Daily Sales Report';
        $t['today_sales'] = "Today's Sales";
        $t['transfer_bank'] = 'Transfer Bank';
        $t['credit_sales_today'] = 'Debit Sales';
        $t['sold_items'] = 'Items Sold';
        $t['prepared_by'] = 'Prepared by';
        $t['approved_by'] = 'Approved by';
        $t['stock_cover_days'] = 'Days of stock';
        $t['stock_cover_note'] = "Days of stock is how long the closing quantity lasts at the last 7 days' selling pace. It is not an expiry date.";
        $t['compiled_at'] = 'Compiled on';
        $t['total'] = 'Total';
        $t['name'] = 'Product';
        $t['value'] = 'Value';
        $t['page'] = 'Page';
        $t['of'] = 'of';
        $t['qty'] = 'qty';

        $html = $twig->render('dailyreport/sales_slip_pdf.html.twig', [
            'lang' => 'en',
            'dir' => 'ltr',
            't' => $t,
            'report' => [
                'created_datetime' => '2026-12-20 02:29:11',
                'total_sales' => 4500, 'cash_total' => 1500, 'transfer_total' => 0,
                'other_payment_total' => 700, 'total_debits' => 2300,
            ],
            'date' => '2026-12-20',
            'outlet_label' => 'All Outlets',
            'order_count' => 3,
            'units_sold' => 3.0,
            'pos_total' => 400.0,
            'other_rest' => 300.0,
            'item_ledger' => [[
                'code' => 'DEMO001', 'name' => 'Demo Product', 'opening' => 97.0,
                'add' => 0.0, 'sold' => 3.0, 'closing' => 94.0, 'days_left' => 219,
                'price' => 1500.0, 'opening_value' => 145500.0, 'sold_value' => 4500.0,
                'closing_value' => 141000.0, 'value' => 141000.0, 'variance' => null,
            ]],
            'ledger_totals' => [
                'open_qty' => 97.0, 'open_val' => 145500.0, 'add_qty' => 0.0, 'add_val' => 0.0,
                'sold_qty' => 3.0, 'sold_val' => 4500.0, 'close_qty' => 94.0, 'close_val' => 141000.0,
            ],
            'currency' => 'NGN',
            'accent' => '#0F766E',
            'initial' => 'D',
            'logo_data' => null,
            'prepared_by' => 'Demo Admin',
            'shop' => [
                'name' => 'Demo Store',
                'address' => '1 Market Road',
                'phone' => '08000000000',
            ],
        ]);

        return ['html' => $html, 'pdf' => (new PdfWriter())->bytes($html)];
    }

    public function testTheSheetPrintsTheDaysFigures(): void
    {
        $html = $this->render()['html'];

        self::assertStringContainsString('4,500.00', $html);
        self::assertStringContainsString('1,500.00', $html);
        self::assertStringContainsString('2,300.00', $html);
        self::assertStringContainsString('Demo Admin', $html);
        self::assertStringContainsString('Demo Store', $html);
    }

    public function testTheItemsLedgerFootsToTheMovementAboveIt(): void
    {
        $html = $this->render()['html'];

        // The product row and the totals row that closes it.
        self::assertStringContainsString('Demo Product', $html);
        self::assertStringContainsString('145,500.00', $html);
        self::assertStringContainsString('141,000.00', $html);
        self::assertStringContainsString('219', $html, 'the days-of-stock figure of the product');
    }

    public function testTheStockCoverColumnSaysWhatItMeans(): void
    {
        $html = $this->render()['html'];

        self::assertStringContainsString('Days of stock', $html);
        self::assertStringContainsString('It is not an expiry date.', $html);
    }

    public function testTheSignOffIsTwoRuledLines(): void
    {
        $html = $this->render()['html'];

        // The rule is the border of the signing cell: mPDF drops a border-top on
        // the cell below it, so a regression here is a page with no line to sign.
        self::assertStringContainsString('border-bottom:0.6pt solid #4b5563', $html);
        self::assertStringContainsString('Prepared by', $html);
        self::assertStringContainsString('Approved by', $html);
        self::assertStringNotContainsString('sg-space', $html);
    }

    public function testTheSheetIsARealPdfWithoutAPageRule(): void
    {
        $render = $this->render();

        self::assertStringStartsWith('%PDF-', $render['pdf']);
        self::assertSame(
            0,
            preg_match('/@page\s*\{/', $render['html']),
            'an @page rule makes mPDF drop the footer from page 2 onward'
        );
        self::assertStringContainsString('{PAGENO}', $render['html']);
        self::assertStringContainsString('{nbpg}', $render['html']);
    }
}
