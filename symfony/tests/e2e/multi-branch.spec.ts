import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F3.4 — Multi-branch sales.
 *
 * The branches live in their own databases (`{tenant_db}_{suffix}`). A test
 * environment may have none of them, which is exactly why the report must answer
 * with the branch LIST rather than a blank page: every branch appears once, a
 * branch with nothing to report reads zero, and the branch totals add up to the
 * grand total — with or without rows.
 */
async function report(page: Page, query = ''): Promise<any> {
    const response = await page.request.get('/api/reports/multi-branch' + query, {
        headers: { Accept: 'application/json' }
    });

    expect(response.ok(), '/api/reports/multi-branch answered ' + response.status()).toBeTruthy();

    return (await response.json()).data;
}

test.describe('F3.4 Multi-branch report', () => {
    test('every branch appears exactly once', async ({ page }) => {
        await login(page);

        const data = await report(page, '?start_date=2000-01-01&end_date=2100-01-01');

        // At least the configured branches, in one entry each.
        expect(data.branches.length).toBeGreaterThan(0);

        const names = data.branches.map((b: any) => b.name);

        expect(new Set(names).size).toBe(names.length);

        // The screen draws the same list server-side, before any JavaScript.
        await goto(page, '/reports/multi_branch_sales');
        await expect(page.locator('[data-testid="mb-branch-row"]:visible')).toHaveCount(data.branches.length);
    });

    test('the branch totals sum to the group total', async ({ page }) => {
        await login(page);

        const data = await report(page, '?start_date=2000-01-01&end_date=2100-01-01');

        const branchSales = data.branches.reduce((sum: number, b: any) => sum + b.sales, 0);
        const branchQty = data.branches.reduce((sum: number, b: any) => sum + b.qty_sold, 0);
        const lineSales = data.rows.reduce((sum: number, r: any) => sum + r.subtotal, 0);

        // The summary is the branches' total AND the lines' total — three
        // independently rendered views of one number.
        expect(data.summary.sales).toBeCloseTo(branchSales, 2);
        expect(data.summary.sales).toBeCloseTo(lineSales, 2);
        expect(data.summary.qty_sold).toBeCloseTo(branchQty, 2);
    });

    test('a branch with no sales shows zero, not blank', async ({ page }) => {
        await login(page);

        // One branch, one day: either it has lines or it answers 0 — never null.
        const all = await report(page, '?start_date=2000-01-01&end_date=2100-01-01');
        const first = all.branches[0];

        const data = await report(page, '?start_date=2000-01-01&end_date=2000-01-01&branch_id=' + first.key);

        expect(data.branches.length).toBe(1);
        expect(data.branches[0].name).toBe(first.name);
        expect(typeof data.branches[0].qty_sold).toBe('number');
        expect(typeof data.branches[0].sales).toBe('number');
        expect(Number.isFinite(data.branches[0].qty_sold)).toBe(true);
        expect(Number.isFinite(data.branches[0].sales)).toBe(true);

        await goto(page, '/reports/multi_branch_sales?branch_id=' + first.key);
        await expect(page.locator('[data-testid="mb-branch-row"]:visible')).toHaveCount(1);
        await expect(page.getByTestId('mb-kpi-sales')).toBeVisible();
    });
});