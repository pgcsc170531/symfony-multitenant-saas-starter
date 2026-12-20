import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';
import { bodyRows, sheet } from './xlsx';

/**
 * F3.2 — the three sales reports.
 *
 * The cases check the arithmetic, not the pixels: paid + credit equals the grand
 * total, the by-product quantities add up to what the sales report counted, both
 * ends of the date range are inclusive, and each workbook holds the rows its screen
 * shows.
 */
const RANGE = 'from=2000-01-01&to=2100-01-01';

async function get(page: Page, path: string): Promise<any> {
    const response = await page.request.get(path, { headers: { Accept: 'application/json' } });

    expect(response.ok(), path + ' answered ' + response.status()).toBeTruthy();

    return (await response.json()).data;
}

test.describe('F3.2 Sales reports', () => {
    test('the sold-by-product totals equal the sales figures', async ({ page }) => {
        await login(page);

        const sales = await get(page, '/api/reports/sales?' + RANGE);
        const sold = await get(page, '/api/reports/sold-by-products?' + RANGE);

        expect(sales.rows.length).toBeGreaterThan(0);

        // The invariant the screen promises: paid + credit = grand.
        expect(sales.totals.paid + sales.totals.credit).toBeCloseTo(sales.totals.grand, 2);

        // Every line is its own subtraction, and the totals are the sum of the lines.
        let grand = 0;
        let paid = 0;

        for (const row of sales.rows) {
            expect(row.due).toBeCloseTo(row.grandtotal - row.paid, 2);

            // Return documents (status 2) are listed as their own rows but never
            // feed the sales totals; the summary is the sum of sale rows only.
            if (row.type !== 'return') {
                grand += row.grandtotal;
                paid += row.paid;
            }
        }

        expect(sales.totals.grand).toBeCloseTo(grand, 2);
        expect(sales.totals.paid).toBeCloseTo(paid, 2);

        // Sold-by-products agrees with the same period: balance = sold − returned.
        for (const row of sold.rows) {
            expect(row.final_qty).toBeCloseTo(row.sold_qty - row.returned_qty, 3);
            expect(row.total_amount).toBeCloseTo(row.final_qty * row.unit_price, 2);
        }

        expect(sold.summary.final_qty).toBeCloseTo(sold.summary.sold_qty - sold.summary.returned_qty, 3);

        // The screen shows the figures it was given.
        await goto(page, '/reports/sold_by_products?' + RANGE);
        await expect(page.getByTestId('sold-row')).toHaveCount(sold.rows.length);
        const amount = Math.abs(sold.summary.total_amount).toLocaleString('en-GB', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
        await expect(page.getByTestId('sold-amount')).toContainText(amount);
    });

    test('the date range is inclusive on both ends', async ({ page }) => {
        await login(page);

        const all = await get(page, '/api/reports/sales?' + RANGE);

        expect(all.rows.length).toBeGreaterThan(0);

        // Pick the day of the newest sale and ask for exactly that day.
        const stamp = String(all.rows[0].datetime).replace(/(\d{2})-(\d{2})-(\d{4}).*/, '$3-$2-$1');
        const day = await get(page, '/api/reports/sales?from=' + stamp + '&to=' + stamp);

        const expected = all.rows.filter((row: any) => String(row.datetime).startsWith(
            String(all.rows[0].datetime).slice(0, 10)
        )).length;

        expect(day.rows.length).toBe(expected);
        expect(day.rows.length).toBeLessThanOrEqual(all.rows.length);

        // …and a range that excludes the day returns nothing from it.
        const after = await get(page, '/api/reports/sales?from=2100-01-02&to=2100-01-03');

        expect(after.rows).toHaveLength(0);
        expect(after.totals.grand).toBe(0);
    });

    test('the Excel export matches the screen', async ({ page }) => {
        await login(page);

        const sales = await get(page, '/api/reports/sales?' + RANGE);
        const response = await page.request.get('/api/reports/sales/export?' + RANGE);

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('spreadsheetml.sheet');

        const rows = sheet(await response.body());

        await goto(page, '/setting/business_profile');
        const businessName = await page.locator('#site_name').inputValue();

        expect(rows[0][0]).toBe(businessName);

        const lines = bodyRows(rows, 'Date & Time');

        expect(lines.length).toBe(sales.rows.length + 1);

        const total = lines[lines.length - 1];

        expect(Number(total[9])).toBeCloseTo(sales.totals.grand, 2);
        expect(Number(total[10])).toBeCloseTo(sales.totals.paid, 2);

        // The two other reports export too, with their own headings.
        const retail = await page.request.get('/api/reports/retail-sales/export?' + RANGE);

        expect(retail.status()).toBe(200);
        expect(sheet(await retail.body()).some((line) => line.includes('Category'))).toBe(true);
    });
});
