import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';
import { bodyRows, sheet } from './xlsx';

/**
 * F2.3 — the last customer screens.
 *
 * The legacy product had four screens here: a list, an "add" page, an "edit"
 * page and a three-field search. The port has one screen, and these cases pin
 * down that the old URLs still land on it — and that the two exports contain the
 * shop's own name and the rows the operator is looking at, not just one page.
 */
async function customer(page: Page): Promise<{ id: number; fullname: string }> {
    const response = await page.request.get('/api/customers', { headers: { Accept: 'application/json' } });
    const body = await response.json();
    const row = body.data?.customers?.[0];

    expect(row, 'this spec needs at least one customer in the tenant').toBeTruthy();

    return row;
}

test.describe('F2.3 Customer screens close-out', () => {
    test('the legacy add URL opens the editor', async ({ page }) => {
        await login(page);

        await goto(page, '/customers/addcustomer');
        await expect(page).toHaveURL(/\/customers\/view\?open=add$/);
        await expect(page.locator('#cf-name')).toBeVisible();
        await expect(page.locator('#cf-name')).toHaveValue('');

        // …and the legacy edit URL opens the same dialog, filled in.
        const row = await customer(page);
        await goto(page, '/customers/edit_customer?cust_id=' + row.id);
        await expect(page).toHaveURL(new RegExp('/customers/view\\?open=edit&id=' + row.id + '$'));
        await expect(page.locator('#cf-name')).toHaveValue(row.fullname);

        // The old three-field search folds into the one box the list has.
        await goto(page, '/customers/searchcustomer?name=' + encodeURIComponent(row.fullname));
        await expect(page).toHaveURL(/\/customers\/view\?q=/);
        await expect(page.locator('input[name="q"]')).toHaveValue(row.fullname);
    });

    test('the list exports every customer, not the current page', async ({ page }) => {
        await login(page);

        const list = await (await page.request.get('/api/customers')).json();
        const total = Number(list.meta.total);
        const perPage = Number(list.meta.per_page);

        expect(total).toBeGreaterThan(0);

        // Paging arguments change nothing: the workbook is the whole set.
        const all = await page.request.get('/api/customers/export');
        expect(all.status()).toBe(200);
        expect(all.headers()['content-type']).toContain('spreadsheetml.sheet');
        expect(all.headers()['content-disposition']).toContain('.xlsx');

        const again = await page.request.get('/api/customers/export?page=2');
        const allRows = sheet(await all.body());
        expect(sheet(await again.body())).toEqual(allRows);   // paging changes nothing

        // The heading block carries the business, then a header row and one row
        // per customer — every customer, whatever the page size is.
        await goto(page, '/setting/business_profile');
        const businessName = await page.locator('#site_name').inputValue();

        const rows = sheet(await all.body());
        expect(rows[0][0]).toBe(businessName);

        const data = bodyRows(rows, 'Customer Name');

        // The last line is the total row ("N Customers"); the rest are customers.
        expect(data.length).toBe(total + 1);
        expect(data[data.length - 1][0]).toContain(String(total));

        if (total > perPage) {
            expect(data.length).toBeGreaterThan(perPage + 1);
        }

        // The search box is honoured: a term nobody matches exports nobody.
        const none = await page.request.get('/api/customers/export?q=zzz-no-such-customer');
        const empty = bodyRows(sheet(await none.body()), 'Customer Name')
            .filter((line) => line.some((cell) => String(cell).trim() !== ''));

        expect(empty).toHaveLength(1);          // the total row only
        expect(empty[0][0]).toContain('0');
    });

    test('history export matches the filtered rows', async ({ page }) => {
        await login(page);

        const row = await customer(page);
        const ledger = await (await page.request.get('/api/customers/' + row.id + '/ledger')).json();
        const expected = Number(ledger.data.pagination.total);

        const response = await page.request.get('/api/customers/' + row.id + '/history/export?tab=ledger');

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('spreadsheetml.sheet');

        const rows = sheet(await response.body());
        const data = bodyRows(rows, 'Date & Time');

        // Rows on the sheet = rows the tab would page through, plus the closing
        // balance line the workbook adds.
        expect(data.length).toBe(expected + 1);

        const closing = data[data.length - 1];
        expect(Number(closing[4])).toBeCloseTo(Number(ledger.data.balance), 2);

        // The tab asked for is the tab exported: the payments sheet has its own
        // headings, and the ledger sheet does not.
        const payments = await page.request.get('/api/customers/' + row.id + '/history/export?tab=payments');
        const paymentsRows = sheet(await payments.body());

        expect(paymentsRows[0][0]).toBe(rows[0][0]);                        // same business
        expect(bodyRows(paymentsRows, 'Date & Time')[0]).toBeDefined();      // a different report
        expect(paymentsRows.some((line) => line.includes('Payment Method'))).toBe(true);
        expect(rows.some((line) => line.includes('Payment Method'))).toBe(false);
    });
});
