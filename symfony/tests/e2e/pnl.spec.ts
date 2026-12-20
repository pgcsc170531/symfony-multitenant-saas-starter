import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';
import { bodyRows, sheet } from './xlsx';

/**
 * F3.1 — profit and loss.
 *
 * The numbers are the point, so every case cross-checks the screen against the
 * endpoint and the endpoint against its own arithmetic: a sale's margin is its
 * grand total minus its cost minus its tax, the summary is the sum of the rows,
 * and the workbook holds the same lines.
 */
const RANGE = '?from=2000-01-01&to=2100-01-01';

async function report(page: Page): Promise<any> {
    const response = await page.request.get('/api/pnl/report' + RANGE, { headers: { Accept: 'application/json' } });

    expect(response.ok(), '/api/pnl/report answered ' + response.status()).toBeTruthy();

    return (await response.json()).data;
}

test.describe('F3.1 Profit and loss', () => {
    test('the P and L figures equal the SQL computation', async ({ page }) => {
        await login(page);

        const data = await report(page);

        expect(data.rows.length).toBeGreaterThan(0);

        // Every line is its own arithmetic…
        let grand = 0;
        let cost = 0;
        let tax = 0;
        let margin = 0;

        for (const row of data.rows) {
            expect(row.margin).toBeCloseTo(row.grandtotal - row.cost - row.tax, 2);

            grand += row.grandtotal;
            cost += row.cost;
            tax += row.tax;
            margin += row.margin;
        }

        // …and the summary is the sum of the lines, not a second guess.
        expect(data.totals.grand).toBeCloseTo(grand, 2);
        expect(data.totals.cost).toBeCloseTo(cost, 2);
        expect(data.totals.tax).toBeCloseTo(tax, 2);
        expect(data.totals.margin).toBeCloseTo(margin, 2);
        expect(data.totals.net).toBeCloseTo(margin - data.totals.expenses, 2);

        // The screen prints the same figures (they are server-rendered).
        await goto(page, '/pnl/pnl_report' + RANGE);

        const money = (value: number) => Math.abs(value).toLocaleString('en-GB', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });

        await expect(page.getByTestId('pnl-sales')).toContainText(money(data.totals.grand));
        await expect(page.getByTestId('pnl-margin')).toContainText(money(data.totals.margin));
        await expect(page.getByTestId('pnl-net')).toContainText(money(data.totals.net));

        await expect(page.getByTestId('pnl-row')).toHaveCount(data.rows.length);
    });

    test('the outlet filter changes the figures', async ({ page }) => {
        await login(page);

        // The tenant must have more than one outlet for this to mean anything.
        const all = await report(page);
        const unassigned = await (await page.request.get('/api/pnl/report?from=2000-01-01&to=2100-01-01&outlet=999999')).json();

        expect(all.rows.length).toBeGreaterThan(0);

        // An outlet that does not exist has no sales, and cannot inherit the
        // company's: the filter is applied in SQL, not in the template.
        expect(unassigned.data.rows).toHaveLength(0);
        expect(unassigned.data.totals.grand).toBe(0);

        // A narrower range never reports more than the wider one.
        const month = await (await page.request.get('/api/pnl/report?from=2026-12-01&to=2026-12-31')).json();

        expect(Math.abs(month.data.totals.grand)).toBeLessThanOrEqual(Math.abs(all.totals.grand));

        // The screen carries the period it is showing.
        await goto(page, '/pnl/pnl_report?from=2026-12-01&to=2026-12-31');
        await expect(page.getByTestId('pnl-range')).toContainText('2026-12-01');
    });

    test('the export matches the screen', async ({ page }) => {
        await login(page);

        const data = await report(page);
        const response = await page.request.get('/api/pnl/export' + RANGE);

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('spreadsheetml.sheet');

        const rows = sheet(await response.body());

        await goto(page, '/setting/business_profile');
        const businessName = await page.locator('#site_name').inputValue();

        expect(rows[0][0]).toBe(businessName);

        const lines = bodyRows(rows, 'Sale ID');

        // One line per order and return, plus the total row.
        expect(lines.length).toBe(data.rows.length + 1);

        const total = lines[lines.length - 1];

        expect(Number(total[5])).toBeCloseTo(data.totals.grand, 2);
        expect(Number(total[8])).toBeCloseTo(data.totals.margin, 2);
    });
});
