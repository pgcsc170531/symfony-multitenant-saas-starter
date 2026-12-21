import { expect, test } from '@playwright/test';
import { goto, login, TENANT_URL } from './helpers';

/**
 * F3.5 — the end-of-day report as a PDF.
 *
 * The paper is rendered server-side (mPDF), so there is no DOM to inspect: what
 * is checked here is the response itself — a real PDF, named for its day, only
 * for a signed-in operator — and the public verification page the QR on the
 * paper points at.
 *
 * The page's contents (figures, letterhead, footer on every page, the split
 * between what customers owe and what the shop holds for them) are locked by
 * the unit suite in tests/Printing/DailyReportPdfTest.php, which renders the
 * same template and reads the finished file back.
 */
test.describe('F3.5 Daily report PDF', () => {
    const today = new Date().toISOString().slice(0, 10);

    test('the report downloads as a real PDF named for its day', async ({ page }) => {
        await login(page);

        // The screen compiles the day on demand; visiting it first guarantees
        // the snapshot the PDF prints exists.
        await goto(page, `/dailyreport/view?date=${today}&outlet_id=0`);

        const response = await page.request.get(
            `/dailyreport/pdf?date=${today}&outlet_id=0`
        );

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('application/pdf');
        expect(response.headers()['content-disposition']).toContain(
            `end-of-day-${today}.pdf`
        );

        const body = await response.body();

        expect(body.subarray(0, 5).toString('latin1')).toBe('%PDF-');
        expect(body.subarray(-6).toString('latin1').trim()).toBe('%%EOF');

        // A whole day with every section printed: never a one-line stub.
        expect(body.length).toBeGreaterThan(20_000);
    });

    test('the owner\'s sales report with items is a downloadable PDF', async ({ page }) => {
        await login(page);

        await goto(page, `/dailyreport/view?date=${today}&outlet_id=0`);

        const response = await page.request.get(
            `/dailyreport/sales_slip?detail=1&date=${today}&outlet_id=0`
        );

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('application/pdf');
        expect(response.headers()['content-disposition']).toContain(
            `daily-sales-report-${today}.pdf`
        );

        const body = await response.body();

        expect(body.subarray(0, 5).toString('latin1')).toBe('%PDF-');
        expect(body.subarray(-6).toString('latin1').trim()).toBe('%%EOF');
    });

    test('the summary slip stays a printable page for the till printer', async ({ page }) => {
        await login(page);

        const response = await page.request.get(
            `/dailyreport/sales_slip?detail=0&date=${today}&outlet_id=0`
        );

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('text/html');

        const html = await response.text();

        expect(html).toContain('window.print()');
        expect(html).toContain('Salepoint.ng');
    });

    test('a guest cannot print the shop\'s day', async ({ browser }) => {
        const context = await browser.newContext();
        const response = await context.request.get(
            `${TENANT_URL}/dailyreport/pdf?date=${today}&outlet_id=0`,
            { maxRedirects: 0 }
        );

        expect(response.status()).toBe(302);
        expect(response.headers()['content-type'] ?? '').not.toContain('application/pdf');

        await context.close();
    });

    test('the verification page is public and refuses a made-up code', async ({ page }) => {
        await goto(
            page,
            `/verify/daily-report?date=${today}&outlet_id=0&sig=000000000000000000000000`
        );

        // The page a customer reaches by scanning the QR: no login, and the
        // verdict is a plain sentence, not a stack trace.
        await expect(page.locator('body')).toContainText(/not verified/i);
        await expect(page.locator('body')).not.toContainText(/genuine document/i);
    });

    test('the verification page says so when the link carries no code', async ({ page }) => {
        await goto(page, `/verify/daily-report?date=${today}&outlet_id=0`);

        await expect(page.locator('body')).toContainText(/not verified/i);
    });
});
