import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';
import { bodyRows, sheet } from './xlsx';

/**
 * F3.3 — product movement.
 *
 * The legacy report could not return a row for any shop with alphanumeric product
 * codes (`WHERE product_code > 0` on a VARCHAR compares as zero), and it dropped
 * walk-in sales whenever no customer was chosen. The first case below is exactly
 * that bug: the demo tenant's codes are `DEMO001`, and it must come back with rows.
 */
async function movement(page: Page, query = ''): Promise<any> {
    const response = await page.request.get('/api/reports/product-movement' + query, {
        headers: { Accept: 'application/json' }
    });

    expect(response.ok(), '/api/reports/product-movement answered ' + response.status()).toBeTruthy();

    return (await response.json()).data;
}

test.describe('F3.3 Product movement', () => {
    test('movement rows balance to the sale totals', async ({ page }) => {
        await login(page);

        const data = await movement(page, '?from=2000-01-01&to=2100-01-01');

        expect(data.sale_rows.length).toBeGreaterThan(0);

        // A row exists for an alphanumeric code — the legacy returned nothing.
        expect(data.sale_rows.every((row: any) => typeof row.code === 'string')).toBe(true);
        expect(data.sale_rows.some((row: any) => /[A-Za-z]/.test(row.code))).toBe(true);

        // Every row's amounts are its own arithmetic, and the summary is the sum
        // of the rows — not a second, separately-computed guess.
        let qty = 0;
        let sale = 0;
        let cost = 0;

        for (const row of data.sale_rows) {
            expect(row.sale_amount).toBeCloseTo(row.qty * row.sale_price, 2);
            expect(row.cost_amount).toBeCloseTo(row.qty * row.cost_price, 2);
            expect(row.margin).toBeCloseTo(row.sale_amount - row.cost_amount, 2);

            qty += row.qty;
            sale += row.sale_amount;
            cost += row.cost_amount;
        }

        expect(data.summary.sale_out).toBeCloseTo(qty, 2);
        expect(data.summary.sale_amount).toBeCloseTo(sale, 2);
        expect(data.summary.cost_amount).toBeCloseTo(cost, 2);
        expect(data.summary.margin).toBeCloseTo(sale - cost, 2);

        // The by-product view agrees with the lines it was built from.
        const byProductOut = data.by_product.reduce((sum: number, row: any) => sum + row.out_qty, 0);

        expect(byProductOut).toBeCloseTo(qty, 2);
    });

    test('the screen shows the figures and both flows at once', async ({ page }) => {
        await login(page);

        await goto(page, '/reports/product_movement?from=2000-01-01&to=2100-01-01');
        await page.waitForTimeout(800);

        const data = await movement(page, '?from=2000-01-01&to=2100-01-01');

        // The four figures are server-rendered: they are right before any
        // JavaScript runs, so a slow table never shows a wrong total.
        await expect(page.getByTestId('kpi-sale-out')).toContainText(String(Math.round(data.summary.sale_out)));
        await expect(page.getByTestId('kpi-margin')).toBeVisible();

        // Both flow tables are on screen together on a desktop…
        await expect(page.getByTestId('sale-row').first()).toBeVisible();
        await expect(page.getByTestId('pane-stock')).toBeVisible();

        // …and the sale rows on the page are the rows the endpoint returned.
        await expect(page.getByTestId('sale-row')).toHaveCount(data.sale_rows.length);

        // The page does not scroll as a whole: the tables scroll inside their cards.
        const scroll = await page.evaluate(() => document.documentElement.scrollHeight - window.innerHeight);

        expect(scroll).toBeLessThanOrEqual(1);
    });

    test('the export carries the business name and every row', async ({ page }) => {
        await login(page);

        const data = await movement(page, '?from=2000-01-01&to=2100-01-01');
        const response = await page.request.get('/api/reports/product-movement/export?sheet=sale&from=2000-01-01&to=2100-01-01');

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('spreadsheetml.sheet');

        const rows = sheet(await response.body());

        await goto(page, '/setting/business_profile');
        const businessName = await page.locator('#site_name').inputValue();

        expect(rows[0][0]).toBe(businessName);

        const lines = bodyRows(rows, 'Ordered Date');

        // One row per sale line plus the total line.
        expect(lines.length).toBe(data.sale_rows.length + 1);
        expect(Number(lines[lines.length - 1][7])).toBeCloseTo(data.summary.sale_amount, 2);
    });
});
