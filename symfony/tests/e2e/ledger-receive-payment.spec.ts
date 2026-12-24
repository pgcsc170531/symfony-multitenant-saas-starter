import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F2.1 — the customer ledger: receive a payment.
 *
 * Every case creates its own credit and reverses it again, so a run leaves the
 * tenant's balances exactly as it found them. The customer comes from the picker
 * (the first one the API returns), never from an assumption about seeding.
 */
async function csrf(page: Page): Promise<string> {
    // Print windows carry no APP payload, but the double-submit cookie survives
    // navigation, so fall back to `sp_csrf` when the page has no token.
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

async function firstCustomer(page: Page): Promise<{ id: number; fullname: string; balance: number }> {
    const response = await page.request.get('/api/debit/customers?q=', {
        headers: { Accept: 'application/json' },
    });

    expect(response.ok()).toBeTruthy();

    const body = await response.json();
    // Never the walk-in account: it carries no balance, so a payment against it
    // is refused (see tests/e2e/walkin-ledger.spec.ts) — this spec needs a
    // customer who can actually owe money.
    const customers = (body.data && body.data.customers) || [];
    const customer = customers.find((c: { is_walk_in?: boolean }) => !c.is_walk_in) || null;

    expect(customer, 'this spec needs at least one customer besides the walk-in').toBeTruthy();

    return customer;
}

async function balanceOf(page: Page, id: number): Promise<number> {
    const response = await page.request.get('/api/customers/' + id + '/balance', {
        headers: { Accept: 'application/json' },
    });

    return Number((await response.json()).data.balance);
}

async function postPayment(page: Page, customerId: number, amount: number): Promise<{ id: number; outstanding: number }> {
    const response = await page.request.post('/api/ledger/payments', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: { customer_id: customerId, amount, payment_method_id: 1, note: 'e2e probe' },
    });

    expect(response.status()).toBe(200);

    const receipt = (await response.json()).data.receipt;

    return { id: receipt.id, outstanding: Number(receipt.outstanding) };
}

async function reverse(page: Page, id: number): Promise<void> {
    const response = await page.request.delete('/api/ledger/payments/' + id, {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
    });

    expect(response.status()).toBe(200);
}

test.describe('F2.1 Ledger — receive payment', () => {
    test('receiving a payment lowers the balance', async ({ page }) => {
        await login(page);

        const customer = await firstCustomer(page);
        const before = await balanceOf(page, customer.id);

        await goto(page, '/debit/receive_payment');
        await page.locator('#customer-search').fill(customer.fullname);
        await expect(page.getByRole('button', { name: new RegExp(customer.fullname) })).toBeVisible();
        await page.getByRole('button', { name: new RegExp(customer.fullname) }).first().click();

        await page.locator('#amount').fill('250');
        await page.locator('button[type="submit"]').click();

        await expect(page.getByTestId('receipt-panel')).toBeVisible();
        await expect(page.getByTestId('receipt-panel')).toContainText('250.00');

        // The server's figure, not a guess: a 250 credit moves the balance by 250.
        const after = await balanceOf(page, customer.id);
        expect(Number((after - before).toFixed(2))).toBe(-250);

        // Clean up: reverse the probe so the balance is where it started.
        const href = await page.getByRole('link', { name: /print/i }).getAttribute('href');
        const id = Number((href || '').split('id=')[1] || 0);

        expect(id).toBeGreaterThan(0);

        await reverse(page, id);
        expect(await balanceOf(page, customer.id)).toBe(before);
    });

    test('the receipt shows the stored balance after', async ({ page }) => {
        await login(page);

        const customer = await firstCustomer(page);
        const created = await postPayment(page, customer.id, 100);

        // The printed slip carries the balance the row recorded…
        await goto(page, '/debit/print_receipt?id=' + created.id);
        const slip = page.locator('#receipt');

        await expect(slip).toContainText('Account Balance');
        await expect(slip).toContainText('100.00');
        const firstPrint = await slip.innerText();

        // …and a later movement does not rewrite it: a second credit, then a
        // reprint, must still show the figure the customer was handed.
        const second = await postPayment(page, customer.id, 50);

        await page.reload({ waitUntil: 'domcontentloaded' });
        expect(await slip.innerText()).toBe(firstPrint);

        await reverse(page, second.id);
        await reverse(page, created.id);
    });

    test('a soft-deleted entry is restored with its audit trail', async ({ page }) => {
        await login(page);

        const customer = await firstCustomer(page);
        const before = await balanceOf(page, customer.id);
        const created = await postPayment(page, customer.id, 75);
        const token = await csrf(page);

        await reverse(page, created.id);
        expect(await balanceOf(page, customer.id)).toBe(before);

        // Restoring puts the money back and writes the restoration down.
        const restored = await page.request.post('/api/ledger/payments/' + created.id + '/restore', {
            headers: { 'X-CSRF-Token': token, Accept: 'application/json' },
        });

        expect(restored.status()).toBe(200);
        expect(await balanceOf(page, customer.id)).toBe(created.outstanding);

        // The slip names the restoration; the row itself was never destroyed.
        await goto(page, '/debit/print_receipt?id=' + created.id);
        await expect(page.locator('#receipt')).toContainText('Restored');

        // Restoring twice is refused with a sentence, not a stack trace.
        const twice = await page.request.post('/api/ledger/payments/' + created.id + '/restore', {
            headers: { 'X-CSRF-Token': token, Accept: 'application/json' },
        });

        expect(twice.status()).toBe(409);
        expect((await twice.json()).message).toMatch(/not reversed/i);

        // Leave the tenant as we found it.
        await reverse(page, created.id);
        expect(await balanceOf(page, customer.id)).toBe(before);
    });
});
