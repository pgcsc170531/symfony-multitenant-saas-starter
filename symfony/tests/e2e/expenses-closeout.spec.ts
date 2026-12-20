import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';
import { bodyRows, sheet } from './xlsx';

/**
 * F5.6 — Expenses search and exports  (wave 5)
 * Depends on: F0.4
 * Legacy: application/controllers/Expenses.php :: searchExpenses, exportExpenses, exportSearchExpenses
 *
 * The legacy had a search screen plus two workbooks (all expenses, and the
 * filtered rows). The port has one JSON search and one workbook driven by the
 * same filters, so the sheet is always what the screen shows. Each case creates
 * its own expense and deletes it again, so the demo tenant is left as found.
 */
async function csrf(page: Page): Promise<string> {
    const fromPage = await page.evaluate(() => {
        const app = (window as unknown as { APP?: { csrf?: string } }).APP;
        const meta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        return (app && app.csrf) || meta || '';
    });

    if (fromPage) {
        return fromPage;
    }

    const cookies = await page.context().cookies();

    return cookies.find((cookie) => cookie.name === 'sp_csrf')?.value || '';
}

interface Fixture {
    category: string;
    outlet: string;
    day: string;
}

async function fixture(page: Page): Promise<Fixture> {
    await goto(page, '/expenses/addNewExpenses');
    await expect(page.locator('#ex-date')).not.toHaveValue('');

    const category = await page.locator('#ex-category option').nth(1).getAttribute('value');
    const outlet = await page.locator('#ex-outlet option').nth(1).getAttribute('value');

    expect(category, 'this spec needs an expense category').toBeTruthy();
    expect(outlet, 'this spec needs an outlet').toBeTruthy();

    return { category: category!, outlet: outlet!, day: await page.locator('#ex-date').inputValue() };
}

async function businessName(page: Page): Promise<string> {
    await goto(page, '/setting/business_profile');

    return (await page.locator('#site_name').inputValue()).trim();
}

function query(params: Record<string, string>): string {
    const search = new URLSearchParams();

    for (const [key, value] of Object.entries(params)) {
        search.set(key, value);
    }

    return search.toString();
}

async function search(page: Page, params: Record<string, string>): Promise<any> {
    const response = await page.request.get('/api/expenses/search?' + query(params), {
        headers: { Accept: 'application/json' },
    });

    expect(response.status(), '/api/expenses/search answered ' + response.status()).toBe(200);

    const body = await response.json();
    expect(body.ok, 'search did not answer the JSON envelope').toBe(true);

    return body;
}

async function createProbe(page: Page, fx: Fixture, number: string, amount: number, reason: string): Promise<number> {
    const response = await page.request.post('/api/expenses', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: {
            number,
            category: fx.category,
            outlet: fx.outlet,
            date: fx.day,
            amount,
            reason,
        },
    });

    expect(response.status(), await response.text()).toBe(201);

    return Number((await response.json()).data.id);
}

async function removeProbe(page: Page, id: number): Promise<void> {
    const response = await page.request.delete('/api/expenses/' + id, {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
    });

    expect(response.status()).toBe(200);
}

function nonEmpty(rows: string[][]): string[][] {
    return rows.filter((line) => line.some((cell) => String(cell).trim() !== ''));
}

test.describe('F5.6 Expenses search and exports', () => {
    test('the search filters on every legacy field', async ({ page }) => {
        await login(page);

        const fx = await fixture(page);
        const number = 'F56-' + Date.now() + Math.random().toString(36).slice(2, 6);
        const amount = 123.45;
        const id = await createProbe(page, fx, number, amount, 'F5.6 search probe ' + number);

        try {
            // No filter: the probe is listed, with the fields the screen reads.
            const all = await search(page, {});
            const row = all.data.rows.find((r: { number: string }) => r.number === number);
            expect(row, 'the probe expense is missing from the unfiltered search').toBeTruthy();
            expect(Number(row.amount)).toBeCloseTo(amount, 2);
            expect(String(row.category).length).toBeGreaterThan(0);
            expect(Array.isArray(all.data.categories)).toBe(true);
            expect(typeof all.data.summary.total).toBe('number');

            // Number (prefix like legacy) narrows to the probe.
            let found = await search(page, { expenses_numb: number });
            expect(found.data.rows).toHaveLength(1);
            expect(found.data.rows[0].number).toBe(number);

            // Category: matching narrows; another category empties the list.
            found = await search(page, { expenses_numb: number, search_category: fx.category });
            expect(found.data.rows).toHaveLength(1);
            found = await search(page, { expenses_numb: number, search_category: '999999' });
            expect(found.data.rows).toHaveLength(0);

            // Outlet: matching narrows; another outlet empties the list.
            found = await search(page, { expenses_numb: number, outlet: fx.outlet });
            expect(found.data.rows).toHaveLength(1);
            found = await search(page, { expenses_numb: number, outlet: '999999' });
            expect(found.data.rows).toHaveLength(0);

            // Date range: the probe's own day includes it; another range does not.
            found = await search(page, { expenses_numb: number, start_date: fx.day, end_date: fx.day });
            expect(found.data.rows).toHaveLength(1);
            found = await search(page, { expenses_numb: number, start_date: '1990-01-01', end_date: '1990-01-02' });
            expect(found.data.rows).toHaveLength(0);
        } finally {
            await removeProbe(page, id);
        }
    });

    test('the export matches the filtered rows', async ({ page }) => {
        await login(page);

        const fx = await fixture(page);
        const number = 'F56X-' + Date.now() + Math.random().toString(36).slice(2, 6);
        const amount = 321.5;
        const reason = 'F5.6 export probe ' + number;
        const id = await createProbe(page, fx, number, amount, reason);

        try {
            const params = { expenses_numb: number };
            const rows = (await search(page, params)).data.rows;
            expect(rows).toHaveLength(1);

            const response = await page.request.get('/api/expenses/export?' + query(params), {
                headers: { Accept: 'application/json' },
            });

            expect(response.status()).toBe(200);
            expect(response.headers()['content-type']).toContain('spreadsheetml.sheet');
            expect(response.headers()['content-disposition']).toContain('.xlsx');

            const sheetRows = sheet(await response.body());
            expect(sheetRows[0][0]).toBe(await businessName(page));

            const data = nonEmpty(bodyRows(sheetRows, 'Expenses Number'));
            // One row for the probe plus the bold total line.
            expect(data).toHaveLength(rows.length + 1);

            const line = data[0];
            expect(line[0]).toBe(number);
            expect(line[1]).toBe(rows[0].category);
            expect(line[2]).toBe(rows[0].outlet);
            expect(line[3]).toBe(rows[0].date);
            expect(line[4]).toBe(reason);
            // Money is a number in the cell, never a pre-formatted string.
            expect(Number(line[5])).toBeCloseTo(amount, 2);
            expect(line[5]).not.toContain('₦');

            const total = data[data.length - 1];
            expect(total[0]).toMatch(/total/i);
            expect(Number(total[5])).toBeCloseTo(amount, 2);

            // The screen's own Export button carries the same filters and
            // downloads the workbook.
            await goto(page, '/expenses/view');
            await page.locator('#ex-number').fill(number);
            await page.getByRole('main').getByRole('button', { name: 'Search', exact: true }).click();
            await expect(page.locator('tbody tr', { hasText: number }).first()).toBeVisible();

            const link = page.getByRole('main').getByRole('link', { name: /export/i });
            const href = await link.getAttribute('href');
            const url = new URL(href || '', 'http://demo.localhost:8091');
            expect(url.pathname).toBe('/api/expenses/export');
            expect(url.searchParams.get('expenses_numb')).toBe(number);

            const [download] = await Promise.all([
                page.waitForEvent('download'),
                link.click(),
            ]);
            expect(download.suggestedFilename()).toMatch(/^expenses-report-.*\.xlsx$/);
        } finally {
            await removeProbe(page, id);
        }
    });

    test('an empty range exports the header only', async ({ page }) => {
        await login(page);

        const response = await page.request.get(
            '/api/expenses/export?start_date=1990-01-01&end_date=1990-01-02',
            { headers: { Accept: 'application/json' } }
        );

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('spreadsheetml.sheet');

        const rows = sheet(await response.body());
        expect(rows[0][0]).toBe(await businessName(page));

        const header = rows.find((line) => line[0] === 'Expenses Number');
        expect(header, 'the column titles are missing from the empty workbook').toBeTruthy();
        expect(header).toEqual(['Expenses Number', 'Expenses Category', 'Outlet', 'Date', 'Reason', 'Amount']);

        // No expense rows and no total line — the header only.
        expect(nonEmpty(bodyRows(rows, 'Expenses Number'))).toHaveLength(0);
    });
});