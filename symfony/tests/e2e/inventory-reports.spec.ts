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

        const desktop = (page.viewportSize()?.width ?? 1280) >= 1024;

        if (desktop) {
            // Both flow tables are on screen together on a desktop…
            await expect(page.getByTestId('sale-row').first()).toBeVisible();
            await expect(page.getByTestId('pane-stock')).toBeVisible();
        } else {
            // …and on a phone the three panes are tabs: it opens on "By
            // product", and each flow comes up when its tab is chosen.
            await expect(page.getByTestId('movement-tabs')).toBeVisible();
            await expect(page.getByTestId('pane-products')).toBeVisible();
            await expect(page.getByTestId('pane-sale')).toBeHidden();

            await page.getByTestId('movement-tabs').locator('button').nth(1).click();
            await expect(page.getByTestId('pane-sale')).toBeVisible();

            await page.getByTestId('movement-tabs').locator('button').nth(2).click();
            await expect(page.getByTestId('pane-stock')).toBeVisible();
            await expect(page.getByTestId('pane-sale')).toBeHidden();

            await page.getByTestId('movement-tabs').locator('button').nth(1).click();
        }

        // …and the sale rows on the page are the rows the endpoint returned.
        await expect(page.getByTestId('sale-row')).toHaveCount(data.sale_rows.length);

        if (desktop) {
            // The page does not scroll as a whole: the tables scroll inside
            // their cards.
            const scroll = await page.evaluate(() => document.documentElement.scrollHeight - window.innerHeight);

            expect(scroll).toBeLessThanOrEqual(1);
        } else {
            // A phone scrolls down the page, never sideways.
            const wide = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1);

            expect(wide, 'the report scrolls sideways at 390 px').toBe(false);
        }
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

/**
 * F3.3 — expiring stock and the inventory workbook.
 *
 * The legacy expiry view ran its query inside the Twig file, concatenated both
 * filters into the SQL, asked for inventory and price once per product, and
 * answered a 500 when `products.exp_date` was absent. The workbook asked the
 * database once per product per outlet.
 */
test.describe('F3.3 Expiring stock and inventory workbook', () => {
    test('the expiry endpoint and screen agree, and degrade without the column', async ({ page }) => {
        await login(page);

        const response = await page.request.get('/api/inventory/expiry?within=6', {
            headers: { Accept: 'application/json' }
        });

        expect(response.ok(), '/api/inventory/expiry answered ' + response.status()).toBeTruthy();

        const data = (await response.json()).data;

        // The figures are the rows' own arithmetic, not a second guess.
        expect(data.summary.products).toBe(data.rows.length);
        expect(data.summary.qty).toBeCloseTo(data.rows.reduce((sum: number, row: any) => sum + row.qty, 0), 2);
        expect(data.summary.cost).toBeCloseTo(data.rows.reduce((sum: number, row: any) => sum + row.total_cost, 0), 2);
        expect(data.summary.expired).toBe(data.rows.filter((row: any) => row.days_left !== null && row.days_left < 0).length);

        for (const row of data.rows) {
            // Only dated stock can appear, and its value is quantity × cost.
            expect(row.exp_date).toMatch(/^\d{4}-\d{2}-\d{2}$/);
            expect(row.days_left).not.toBeNull();
            expect(row.total_cost).toBeCloseTo(row.qty * row.purchase_price, 2);
        }

        await goto(page, '/inventory/exp_date');

        if (data.has_expiry_column) {
            await expect(page.getByTestId('expiry-kpi-products')).toHaveText(String(data.summary.products));
            await expect(page.getByTestId('expiry-kpi-qty')).toBeVisible();
        } else {
            // The legacy screen 500'd here; the port says why instead.
            await expect(page.getByTestId('expiry-not-tracked')).toBeVisible();
        }
    });

    test('the inventory workbook carries every product and outlet', async ({ page }) => {
        await login(page);

        // Products (from the list endpoint's total) × outlets (the filter's
        // options, minus "all") is exactly the number of data rows the legacy
        // workbook wrote.
        const list = await (await page.request.get('/api/inventory?page=1', {
            headers: { Accept: 'application/json' }
        })).json();

        await goto(page, '/inventory/view');
        const outlets = await page.locator('#inv-outlet option').count();
        await expect(page.getByTestId('inventory-export')).toHaveAttribute('href', '/api/inventory/export');

        const response = await page.request.get('/api/inventory/export');

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('spreadsheetml.sheet');

        const rows = sheet(await response.body());

        await goto(page, '/setting/business_profile');
        const businessName = await page.locator('#site_name').inputValue();

        // The workbook belongs to the business, never to the software.
        expect(rows[0][0]).toBe(businessName);

        const lines = bodyRows(rows, 'Product Code');

        expect(lines.length).toBe((list.meta.total * (outlets - 1)) + 1);

        // The totals line is the sum of the quantity column above it.
        const total = lines[lines.length - 1];
        const sum = lines.slice(0, -1).reduce((acc: number, row: string[]) => acc + Number(row[3] || 0), 0);

        expect(Number(total[3])).toBeCloseTo(sum, 2);
    });
});
