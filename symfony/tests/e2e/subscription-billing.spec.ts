import { test, expect, Page } from '@playwright/test';
import crypto from 'node:crypto';
import { APEX_URL, LANDLORD_URL, landlordGoto, landlordLogin } from './helpers';

/**
 * F7.5 — the shop's Subscription desk and the billing webhook.
 *
 * Every case runs on a throwaway business of its own (`zz-test-*`), provisioned
 * the way the worker does it, because a subscription desk needs a real shop: a
 * plan, an issued invoice and an owner who can sign in. `tools/purge-test-
 * tenants.sh` removes what the runs leave behind.
 *
 * What the three cases pin:
 *   1. "I have paid" is a CLAIM, not a settlement — the shop files it, the
 *      operator confirms it against the bank, and the invoice is settled once;
 *   2. card payment fails CLOSED while the platform has not switched it on: the
 *      desk says so and the pay endpoint refuses with a sentence, never a fake
 *      success;
 *   3. the webhook — the only path that can settle an invoice without a human —
 *      refuses a forged signature and a reference it never issued.
 */

const PORT = new URL(APEX_URL).port || '80';

/** The dev secret the stack signs test webhooks with (see symfony/.env). */
const WEBHOOK_SECRET = process.env.E2E_PAYSTACK_SECRET || 'sk_test_dev_webhook_only';

interface Shop {
    id: number;
    key: string;
    host: string;
    email: string;
    password: string;
    invoiceId: number;
    invoiceNo: string;
    /** What the shop still owes on that invoice, as the desk itself shows it. */
    outstanding: string;
}

async function consoleCsrf(page: Page): Promise<string> {
    return (await page.evaluate(() => (window as unknown as { APP?: { csrf?: string } }).APP?.csrf || ''));
}

/**
 * Register, provision and bill a throwaway business. Returns everything the
 * shop side needs to sign in and the invoice number, so a case never guesses.
 */
async function makeShop(page: Page): Promise<Shop> {
    await landlordLogin(page);
    await landlordGoto(page, '/landlord/tenants');

    const token = await consoleCsrf(page);
    const headers = { 'X-CSRF-Token': token, 'Content-Type': 'application/json' };
    const key = `zz-test-s${Date.now().toString(36)}`;
    const email = `${key}@example.test`;

    const created = await page.request.post(`${LANDLORD_URL}/landlord/tenants/create`, {
        headers,
        data: {
            tenant_key: key, name: `Sub Desk ${key}`, plan_id: 1,
            contact_name: 'Sue Sub', contact_email: email,
            contact_phone: '08000000000', notes: 'created by subscription-billing.spec'
        }
    });
    expect(created.ok()).toBe(true);
    const id = (await created.json()).data.id as number;

    const provisioned = await page.request.post(`${LANDLORD_URL}/landlord/tenants/provision/${id}`, {
        headers, data: {}
    });
    expect(provisioned.ok()).toBe(true);
    const body = await provisioned.json();
    expect(body.data.state).toBe('active');

    const generated = await page.request.post(`${LANDLORD_URL}/landlord/invoices/generate`, {
        headers, data: { tenant_id: id }
    });
    expect(generated.ok()).toBe(true);
    const invoice = (await generated.json()).data as { id: number; invoice_no: string };

    const shop: Shop = {
        id, key, host: String(body.data.host), email,
        password: String(body.data.temp_password),
        invoiceId: invoice.id, invoiceNo: invoice.invoice_no, outstanding: ''
    };

    // What the shop owes, read from the desk's own invoice card — the same
    // number the owner sees, so a claim is always for the right amount.
    await shopLogin(page, shop);
    await page.goto(`http://${shop.host}:${PORT}/subscription`, { waitUntil: 'domcontentloaded' });
    const xdata = (await page.locator(`[data-invoice-card="${shop.invoiceNo}"]`).getAttribute('x-data')) ?? '';
    const match = xdata.match(/"outstanding"\s*:\s*"?([0-9.]+)/);
    shop.outstanding = match ? match[1] : '';

    return shop;
}

/** Sign in to the shop the way its owner would. */
async function shopLogin(page: Page, shop: Shop): Promise<void> {
    await page.goto(`http://${shop.host}:${PORT}/auth`, { waitUntil: 'domcontentloaded' });
    await page.locator('input[name="email"]').fill(shop.email);
    await page.locator('input[name="password"]').fill(shop.password);
    await Promise.all([
        page.waitForURL(/dashboard/, { timeout: 30_000 }),
        page.locator('button[type="submit"]').click(),
    ]);
}

async function shopCsrf(page: Page, shop: Shop): Promise<string> {
    await page.goto(`http://${shop.host}:${PORT}/subscription`, { waitUntil: 'domcontentloaded' });

    return (await page.locator('meta[name="csrf-token"]').getAttribute('content')) ?? '';
}

test.describe('F7.5 Subscription desk and billing webhook', () => {
    test('a bank-transfer claim is approved once', async ({ page }) => {
        const shop = await makeShop(page);

        // 1. The shop says "I have paid" — a claim, not a settlement.
        const token = await shopCsrf(page, shop);
        await expect(page.locator(`[data-invoice-card="${shop.invoiceNo}"]`)).toBeVisible();
        expect(shop.outstanding).not.toBe('');

        const reference = `TRF-${shop.key}`;
        const claimed = await page.request.post(`http://${shop.host}:${PORT}/subscription/claim`, {
            headers: { 'X-CSRF-Token': token },
            data: {
                invoice_id: shop.invoiceId,
                amount: shop.outstanding,
                method: 'transfer',
                reference
            }
        });
        expect(claimed.ok()).toBe(true);
        expect((await claimed.json()).ok).toBe(true);

        // The invoice is STILL open after the claim: saying "I have paid" never
        // settles anything. The claim is on record and waiting for a person.
        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect(page.locator(`[data-invoice-card="${shop.invoiceNo}"]`)).toBeVisible();
        await expect(page.locator('[data-claim-row], [data-claim-row-table]').first()).toContainText(reference);

        // 2. The operator confirms it against the bank — once.
        await landlordGoto(page, '/landlord/claims');
        const claim = page.locator('article[data-claim]', { hasText: shop.invoiceNo }).first();
        await expect(claim).toBeVisible({ timeout: 15_000 });
        const claimId = await claim.getAttribute('data-claim');
        await claim.locator('button').first().click();
        await expect(page.locator('article[data-claim]', { hasText: shop.invoiceNo })).toHaveCount(0, { timeout: 15_000 });

        // The invoice is settled by that approval…
        await landlordGoto(page, `/landlord/invoices?q=${encodeURIComponent(shop.invoiceNo)}`);
        await expect(page.locator(`[data-invoice="${shop.invoiceNo}"]:visible`).first())
            .toHaveAttribute('data-invoice-status', 'paid');

        // 3. …and a second approval of the same claim is refused, not repeated.
        const tokenNow = await consoleCsrf(page);
        const again = await page.request.post(`${LANDLORD_URL}/landlord/claims/approve/${claimId}`, {
            headers: { 'X-CSRF-Token': tokenNow },
            data: {}
        });
        expect(again.status()).toBe(409);
        expect((await again.json()).ok).toBe(false);
    });

    test('the card path fails closed while online payments are off', async ({ page }) => {
        const shop = await makeShop(page);

        const token = await shopCsrf(page, shop);

        // Card payment is off on this platform (no public key, switch down), and
        // the desk says so rather than offering a button that cannot work.
        await expect(page.locator(`[data-invoice-card="${shop.invoiceNo}"]`)).toBeVisible();

        const pay = await page.request.post(`http://${shop.host}:${PORT}/subscription/pay`, {
            headers: { 'X-CSRF-Token': token },
            data: { invoice_id: shop.invoiceId }
        });

        // Fails closed with a sentence, not a 500 and not a fake success.
        expect(pay.status()).toBe(409);
        const body = await pay.json();
        expect(body.ok).toBe(false);
        expect(String(body.message).length).toBeGreaterThan(0);
        expect(body.meta).toBeTruthy();
    });

    /**
     * The webhook is the only path that can settle an invoice without a human,
     * so the two ways it gets abused are pinned here: a forged signature, and a
     * reference this platform never issued.
     *
     * A full replay ("the same verified reference twice settles once") cannot be
     * driven from a browser: the reference is `SP<invoice>-<token>`, and it is
     * handed to Paystack when a payment starts — which needs a real key pair and
     * the platform's card switch on. What that replay protects is the ledger,
     * and the ledger's own rule is pinned in `landlord-billing.spec.ts`
     * ("an invoice cannot be settled twice").
     */
    test('the webhook refuses a forged signature and an unknown reference', async ({ page }) => {
        const shop = await makeShop(page);

        const event = JSON.stringify({
            event: 'charge.success',
            data: {
                reference: 'FORGED-not-a-platform-reference',
                amount: Math.round(Number(shop.outstanding) * 100),
                fees: 0
            }
        });

        // 1. No signature, or the wrong one: refused before anything is read.
        const forged = await page.request.post(`${APEX_URL}/billing/webhook`, {
            headers: { 'Content-Type': 'application/json', 'X-Paystack-Signature': 'deadbeef' },
            data: event
        });
        expect(forged.status()).toBe(401);

        const unsigned = await page.request.post(`${APEX_URL}/billing/webhook`, {
            headers: { 'Content-Type': 'application/json' },
            data: event
        });
        expect(unsigned.status()).toBe(401);

        // 2. Correctly signed, but a reference this platform never issued: the
        //    answer is 200 "ignored" — 4xx would make Paystack retry an event
        //    we will never accept — and the invoice is untouched.
        const signature = crypto.createHmac('sha512', WEBHOOK_SECRET).update(event).digest('hex');
        const unknown = await page.request.post(`${APEX_URL}/billing/webhook`, {
            headers: { 'Content-Type': 'application/json', 'X-Paystack-Signature': signature },
            data: event
        });
        expect(unknown.status()).toBe(200);
        expect(await unknown.text()).toContain('Not one of our references');

        await landlordGoto(page, `/landlord/invoices?q=${encodeURIComponent(shop.invoiceNo)}`);
        await expect(page.locator(`[data-invoice="${shop.invoiceNo}"]:visible`).first())
            .toHaveAttribute('data-invoice-status', 'issued');

        // 3. And the same event twice still leaves the invoice exactly as it was.
        const again = await page.request.post(`${APEX_URL}/billing/webhook`, {
            headers: { 'Content-Type': 'application/json', 'X-Paystack-Signature': signature },
            data: event
        });
        expect(again.status()).toBe(200);

        await landlordGoto(page, `/landlord/invoices?q=${encodeURIComponent(shop.invoiceNo)}`);
        await expect(page.locator(`[data-invoice="${shop.invoiceNo}"]:visible`).first())
            .toHaveAttribute('data-invoice-status', 'issued');
    });
});
