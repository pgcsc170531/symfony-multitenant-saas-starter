import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F2.2 — the customer statement and its three tabs.
 *
 * The cases read the JSON the tabs read, and cross-check it against the page the
 * operator sees. They only read: nothing here changes a balance.
 */
async function firstCustomer(page: Page): Promise<{ id: number; fullname: string }> {
    const response = await page.request.get('/api/debit/customers?q=', { headers: { Accept: 'application/json' } });

    expect(response.ok()).toBeTruthy();

    const body = await response.json();
    const rows = (body.data && body.data.customers) || [];

    // The walk-in account opens the picker but never owes anything, so a
    // ledger case has to pick a named customer.
    const customer = rows.find((row: { is_walk_in?: boolean }) => !row.is_walk_in) || rows[0] || null;

    expect(customer, 'this spec needs at least one customer in the tenant').toBeTruthy();

    return customer;
}

async function json(page: Page, path: string): Promise<Record<string, unknown>> {
    const response = await page.request.get(path, { headers: { Accept: 'application/json' } });

    expect(response.ok(), path + ' answered ' + response.status()).toBeTruthy();

    return (await response.json()).data;
}

test.describe('F2.2 Customer statement', () => {
    test('the statement totals equal the SQL balance', async ({ page }) => {
        await login(page);

        const customer = await firstCustomer(page);
        const statement = await json(page, '/api/customers/' + customer.id + '/statement') as {
            balance: number;
            formula: { carry: number; orders: number; debits: number; credits: number };
        };

        // The four parts add up to the balance the header shows…
        const parts = statement.formula;
        const sum = Number((parts.carry + parts.orders + parts.debits - parts.credits).toFixed(2));

        expect(sum).toBe(Number(statement.balance.toFixed(2)));

        // …and the same figure comes back from the balance endpoint the rest of the
        // application uses.
        const api = await json(page, '/api/customers/' + customer.id + '/balance') as { balance: number };

        expect(Number(api.balance.toFixed(2))).toBe(Number(statement.balance.toFixed(2)));

        // The screen prints it too, unchanged.
        await goto(page, '/customers/customer_history?cust_id=' + customer.id);
        const shown = Math.abs(statement.balance).toLocaleString('en-GB', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
        await expect(page.getByTestId('statement-balance')).toContainText(shown);
    });

    test('history pages with the same page size as legacy', async ({ page }) => {
        await login(page);

        const customer = await firstCustomer(page);

        // The page size is the business's `pagination` setting — read it from the
        // screen that stores it, then check the history honours it.
        await goto(page, '/setting/business_profile');
        const configured = Number(await page.locator('#pagination').inputValue());

        expect(configured).toBeGreaterThan(0);

        const sales = await json(page, '/api/customers/' + customer.id + '/history') as {
            rows: unknown[];
            pagination: { page: number; per_page: number; total: number; pages: number };
        };

        expect(sales.pagination.per_page).toBe(configured);
        expect(sales.rows.length).toBeLessThanOrEqual(configured);
        expect(sales.pagination.pages).toBe(Math.max(1, Math.ceil(sales.pagination.total / configured)));
    });

    test('the ledger tab shows debits and credits in order', async ({ page }) => {
        await login(page);

        const customer = await firstCustomer(page);
        const ledger = await json(page, '/api/customers/' + customer.id + '/ledger') as {
            rows: Array<{ datetime: string; type: string; amount: number; balance: number }>;
            balance: number;
        };

        expect(ledger.rows.length).toBeGreaterThan(0);

        // Oldest first, and every row is either a debit or a credit.
        const datetimes = ledger.rows.map((row) => new Date(row.datetime.replace(/(\d{2})-(\d{2})-(\d{4})/, '$3-$2-$1')).getTime());

        expect([...datetimes].sort((a, b) => a - b)).toEqual(datetimes);

        for (const row of ledger.rows) {
            expect(['debit', 'credit']).toContain(row.type);
            expect(row.amount).toBeGreaterThan(0);
        }

        // The running balance ends exactly on the account's balance.
        const last = ledger.rows[ledger.rows.length - 1];

        expect(Number(last.balance.toFixed(2))).toBe(Number(ledger.balance.toFixed(2)));

        // The page agrees: the ledger tab renders the same rows.
        await goto(page, '/customers/customer_history?cust_id=' + customer.id + '&tab=ledger');
        await expect(page.getByTestId('ledger-row')).toHaveCount(ledger.rows.length);
    });
});
