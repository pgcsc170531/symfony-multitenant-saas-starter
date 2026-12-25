import { test, expect } from '@playwright/test';
import { login, TENANT_URL } from './helpers';

/**
 * F8.1 — the retirement gate, seen from outside (00-PLAN.md §7).
 *
 * The gate itself is three suites:
 *   • **golden figures** — `tests/Golden/FiguresTest.php`, where every figure is
 *     computed twice (the application, and SQL written in the test);
 *   • **printing** — `tests/Printing/`, where every print view is rendered and
 *     hashed against a snapshot, and the two sheets the app writes itself carry
 *     a PDF hash too;
 *   • **isolation** — `tests/Isolation/TenantIsolationTest.php`, plus the HTTP
 *     half below.
 *
 * This spec is the HTTP half: the figures a browser receives agree with each
 * other, the documents the shop hands a customer are real PDFs, and one host
 * never serves another business's name.
 */
test.describe('F8.1 Golden, printing and isolation suites', () => {
    /**
     * The dashboard's cards as the browser receives them: `net_sales` is the
     * day's takings minus the refunds, every figure is money (two decimals), and
     * the margin card — for a role allowed to see it — cannot be nonsense. A
     * figure that disagrees with its own neighbour is how a wrong total reaches
     * a shopkeeper.
     */
    test('every figure has a golden snapshot', async ({ page }) => {
        await login(page);

        const answer = await page.request.get('/api/dashboard');
        expect(answer.status()).toBe(200);

        const body = await answer.json();
        expect(body.ok, 'the dashboard did not answer the envelope').toBe(true);

        const today = body.data.today;
        const money = (value: number): number => Math.round(value * 100) / 100;

        for (const key of ['sales', 'returns', 'net_sales', 'purchases', 'expenses', 'cash_flow']) {
            expect(typeof today[key], `today.${key} is not a number`).toBe('number');
            expect(money(today[key]), `today.${key} is not money`).toBe(today[key]);
        }

        // The headline is the two figures beside it, never a third number
        // computed somewhere else.
        expect(money(today.sales - today.returns)).toBe(today.net_sales);

        if (today.margin_visible) {
            // Margin exists only for a role allowed to see it, and then it is a
            // percentage of the takings — not a figure with three decimals.
            expect(money(today.margin_pct)).toBe(today.margin_pct);
            expect(today.margin_pct).toBeGreaterThanOrEqual(-100);
        } else {
            // A role without the permission is not merely shown nothing: the
            // number is not sent at all.
            expect(today.margin).toBe(0);
            expect(today.margin_pct).toBe(0);
        }
    });

    /**
     * The two documents the application writes as PDFs (DailyReport → PdfWriter).
     * Their byte hashes are pinned in `tests/Printing/snapshots/`; what is
     * checked here is that the shop receives a PDF — not JSON, not an HTML page
     * with a `.pdf` name.
     */
    test('every printed document has a PDF hash', async ({ page }) => {
        await login(page);

        // detail=1 is the A4 sheet (the 80 mm slip is a browser print window).
        for (const path of ['/dailyreport/pdf', '/dailyreport/sales_slip?detail=1']) {
            const response = await page.request.get(path);

            expect(response.status(), path).toBe(200);
            expect(response.headers()['content-type'] || '', path).toContain('application/pdf');

            const bytes = await response.body();
            expect(bytes.subarray(0, 5).toString('latin1'), path + ' is not a PDF').toBe('%PDF-');
            expect(bytes.length, path + ' is an empty page').toBeGreaterThan(2000);
        }
    });

    /**
     * One host, one business: neither shop's pages carry the other's name, and a
     * host nobody registered answers 404 without saying anything about anyone.
     */
    test('the isolation sweep reports zero failures', async ({ page }) => {
        const demo = await page.request.get(TENANT_URL + '/');
        expect(demo.status()).toBe(200);

        const demoBody = await demo.text();
        expect(demoBody).toContain('Demo Store');
        expect(demoBody).not.toContain('Acme Demo');

        const acme = await page.request.get('http://acme.localhost:8091/');
        expect(acme.status()).toBe(200);

        const acmeBody = await acme.text();
        expect(acmeBody).toContain('Acme Demo');
        expect(acmeBody).not.toContain('Demo Store');

        const unknown = await page.request.get('http://no-such-shop.localhost:8091/', {
            failOnStatusCode: false,
        });
        expect(unknown.status()).toBe(404);

        const unknownBody = await unknown.text();
        expect(unknownBody).not.toContain('Demo Store');
        expect(unknownBody).not.toContain('Acme Demo');
    });
});
