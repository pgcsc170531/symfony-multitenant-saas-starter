import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * The walk-in account carries NO balance — the rule, end to end.
 *
 * "Walk-in Customer" is the counter name the till falls back to
 * (`site_setting.default_customer_id`). It is not a person: nobody is chased for
 * it and nobody pays it off. So it may have neither side of the ledger:
 *
 *   • no CREDIT — a sale to it is paid in full at the counter; short of the
 *     total is refused instead of carrying a debt nobody can collect;
 *   • no DEPOSIT — Receive Payment refuses it (and the picker never offers it),
 *     because there is no balance to receive against;
 *   • nothing to show — its history reads ₦0.00 settled, with no Receive
 *     Payment button.
 *
 * Each case cleans up after itself (its own probe product, its own sale) so the
 * tenant's books are exactly as they were found.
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

/** The walk-in row as the picker API reports it. */
async function walkIn(page: Page): Promise<{ id: number; fullname: string; is_walk_in: boolean }> {
    const response = await page.request.get('/api/debit/customers?q=', {
        headers: { Accept: 'application/json' },
    });

    expect(response.ok()).toBeTruthy();

    const rows = ((await response.json()).data.customers || []) as Array<{
        id: number;
        fullname: string;
        is_walk_in?: boolean;
    }>;
    const customer = rows.find((row) => row.is_walk_in === true);

    expect(customer, 'this tenant has no walk-in customer configured').toBeTruthy();

    return { id: Number(customer!.id), fullname: customer!.fullname, is_walk_in: true };
}

/** A probe product the sale can use; removed again by the caller. */
async function probeProduct(page: Page, price: number): Promise<{ id: number; code: string }> {
    const stamp = Date.now() + Math.random().toString(36).slice(2, 5).toUpperCase();
    const code = 'E2EWLK' + stamp;

    const created = await page.request.post('/api/products', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: {
            code,
            name: 'Walk-in probe ' + stamp,
            category: '1',
            purchase: '100',
            retail: String(price),
            wholesale: '100',
            qty: { '1': '3' },
        },
    });

    expect(created.status(), await created.text()).toBe(201);

    return { id: Number((await created.json()).data.product.id), code };
}

test.describe('The walk-in account carries no balance', () => {
    test('no payment can be recorded against it, and the picker never offers it', async ({ page }) => {
        await login(page);

        const customer = await walkIn(page);

        // The API says which row it is, so the picker hides it…
        expect(customer.is_walk_in).toBe(true);

        // …and the server refuses it even when a stale page posts it anyway.
        const posted = await page.request.post('/api/ledger/payments', {
            headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            data: { customer_id: customer.id, amount: 100, payment_method_id: 1, note: 'walk-in probe' },
        });

        expect(posted.status(), 'a deposit on the walk-in account must be refused').toBe(400);
        const body = await posted.json();
        expect(body.ok).toBe(false);
        expect(body.message).toContain('walk-in account has no balance');

        // The receive-payment picker does not offer it either: searching for the
        // walk-in by name finds nothing to pick.
        await goto(page, '/debit/receive_payment');
        await page.locator('#customer-search').fill(customer.fullname);
        await expect(page.locator('main')).toContainText('No matching records found');
    });

    test('a sale to the walk-in must be paid in full', async ({ page }) => {
        await login(page);

        const customer = await walkIn(page);
        const product = await probeProduct(page, 500);
        let orderId = 0;

        try {
            const token = await csrf(page);
            const sale = (paid: number) => page.request.post('/api/pos/sale', {
                headers: { 'X-CSRF-Token': token, Accept: 'application/json' },
                data: {
                    lines: [{ code: product.code, price: 500, qty: 1, set: '' }],
                    discount: '0', total: 500, tax: 0,
                    customer_id: String(customer.id), paid_by: '1', paid,
                    paid_pos: 0, paid_bank: 0, deposit_used: 0, return_change: '0',
                    walk_in_name: '', gift_card: '', outlet: 1, suspend_id: '0',
                },
            });

            // Short of the total: the remainder would be a debt nobody can collect.
            const short = await sale(0);
            expect(short.status(), 'a part-paid walk-in sale must be refused').toBe(422);
            const refused = await short.json();
            expect(refused.message).toContain('walk-in account cannot carry a balance');

            // Paid in full: it goes through, and leaves no balance behind.
            const full = await sale(500);
            expect(full.status(), await full.text()).toBe(201);
            orderId = Number((await full.json()).data.order_id);

            const balance = await page.request.get('/api/customers/' + customer.id + '/balance', {
                headers: { Accept: 'application/json' },
            });
            expect(Number((await balance.json()).data.balance)).toBe(0);
        } finally {
            const headers = { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' };

            if (orderId > 0) {
                await page.request.delete('/api/sales/' + orderId, { headers });
            }

            await page.request.delete('/api/products/' + product.id, { headers });
        }
    });

    test('its history reads settled, with no Receive Payment button', async ({ page }) => {
        await login(page);

        const customer = await walkIn(page);

        await goto(page, '/customers/customer_history?cust_id=' + customer.id);

        // Zero, and said in words — never "In credit" and never an amount owed.
        await expect(page.getByTestId('statement-balance')).toContainText('0.00');
        await expect(page.locator('main')).toContainText('Account settled');

        // The action is gone from the page and the reason is on it instead.
        // (Scoped to `main`: the rail's own menu keeps its Receipt menu entry.)
        await expect(page.locator('main a[href*="receive_payment"]')).toHaveCount(0);
        await expect(page.getByTestId('walk-in-note')).toBeVisible();
    });
});
