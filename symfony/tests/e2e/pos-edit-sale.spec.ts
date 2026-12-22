import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F4.2 — POS edit sale and audit.
 *
 * Legacy: `/pos/edit_sale?id=` (owner only), `Pos::updateSale` (now
 * `PUT /api/sales/{id}`), `/pos/sale_edits` (the audit list), plus
 * `GET /api/sales/{id}/edits` for one sale's audit rows.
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

async function balanceOf(page: Page, id: number): Promise<number> {
    const response = await page.request.get('/api/customers/' + id + '/balance', {
        headers: { Accept: 'application/json' },
    });

    return Number((await response.json()).data.balance);
}

async function stockOf(page: Page, code: string): Promise<number> {
    const response = await page.request.get('/api/inventory?q=' + encodeURIComponent(code) + '&outlet=1', {
        headers: { Accept: 'application/json' },
    });
    const body = await response.json();
    const row = (body.data.products || []).find((p: { code: string }) => p.code === code);

    return row ? Number(row.qty) : 0;
}

interface Fixture {
    customerId: number;
    customerName: string;
    productId: number;
    productName: string;
    code: string;
    price: number;
}

async function fixture(page: Page, price = 500, qty = 5): Promise<Fixture> {
    const stamp = Date.now() + '-' + Math.random().toString(36).slice(2, 6);
    const customerName = 'E2E EDIT ' + stamp;
    const productName = 'Edit probe ' + stamp;

    const customer = await page.request.post('/api/customers', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: {
            fullname: customerName,
            email: `e2e.edit.${stamp}@example.test`,
            mobile: '08000000011',
        },
    });
    expect(customer.status(), await customer.text()).toBe(201);
    const customerId = Number((await customer.json()).data.customer.id);

    const products = await (await page.request.get('/api/products?q=', { headers: { Accept: 'application/json' } })).json();
    const template = (products.data.products || []).find((p: { category?: string }) => String(p.category || '').trim() !== '');
    const code = 'E2EEDT' + Date.now() + Math.random().toString(36).slice(2, 5).toUpperCase();

    const created = await page.request.post('/api/products', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: {
            code,
            name: productName,
            category: String(template ? template.category : '1'),
            purchase: '100',
            retail: String(price),
            wholesale: '100',
            qty: { '1': String(qty) },
        },
    });
    expect(created.status(), await created.text()).toBe(201);
    const productId = Number((await created.json()).data.product.id);

    return { customerId, customerName, productId, productName, code, price };
}

async function cleanup(page: Page, f: Fixture, orderIds: number[] = []): Promise<void> {
    const headers = { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' };

    for (const id of orderIds) {
        await page.request.delete('/api/sales/' + id, { headers });
    }

    await page.request.delete('/api/products/' + f.productId, { headers });
    await page.request.delete('/api/customers/' + f.customerId, { headers });
}

async function sell(page: Page, f: Fixture, qty = 1): Promise<number> {
    const total = f.price * qty;
    const sale = await page.request.post('/api/pos/sale', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: {
            lines: [{ code: f.code, price: f.price, qty, set: '' }],
            discount: '0', total, tax: 0,
            customer_id: String(f.customerId), paid_by: '1', paid: total,
            paid_pos: 0, paid_bank: 0, deposit_used: 0, return_change: '0',
            walk_in_name: '', gift_card: '', outlet: 1, suspend_id: '0',
        },
    });
    expect(sale.status(), await sale.text()).toBe(201);

    return Number((await sale.json()).data.order_id);
}

async function editSale(
    page: Page,
    orderId: number,
    body: Record<string, unknown>
): Promise<{ status: number; json: Record<string, any>; text: string }> {
    const response = await page.request.put('/api/sales/' + orderId, {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: body,
    });
    const text = await response.text();
    let json: Record<string, any> = {};

    try {
        json = JSON.parse(text);
    } catch {
        // leave empty: the assertion below prints the raw text
    }

    return { status: response.status(), json, text };
}

test.describe('F4.2 POS edit sale and audit', () => {
    test('editing a sale rewrites the totals and stock', async ({ page }) => {
        await login(page);
        const f = await fixture(page, 500, 5);
        let orderId = 0;

        try {
            orderId = await sell(page, f, 1);
            expect(await stockOf(page, f.code)).toBe(4);

            const res = await editSale(page, orderId, {
                items: [{ code: f.code, price: f.price, qty: 2 }],
                settle_mode: 'account',
                settle_payment_method: 1,
            });
            expect(res.status, res.text).toBe(200);
            expect(res.json.ok).toBe(true);
            expect(res.json.data.grand_total).toBeCloseTo(1000, 2);
            expect(res.json.data.paid_amt).toBeCloseTo(500, 2);
            expect(res.json.data.difference).toBeCloseTo(500, 2);

            // Restore 1 and take 2 → stock moves 4 → 3.
            expect(await stockOf(page, f.code)).toBe(3);
            // The 500 difference is now owed by the customer.
            expect(await balanceOf(page, f.customerId)).toBeCloseTo(500, 2);

            const invoice = await page.goto('/pos/view_invoice_a4?id=' + orderId, { waitUntil: 'domcontentloaded' });
            expect(invoice!.status()).toBe(200);
            await expect(page.locator('#sheet')).toContainText('1,000.00');
            await expect(page.locator('#sheet')).toContainText('500.00');
        } finally {
            await cleanup(page, f, orderId ? [orderId] : []);
        }
    });

    test('every edit writes a sale_edits row', async ({ page }) => {
        await login(page);
        const f = await fixture(page, 500, 5);
        let orderId = 0;

        try {
            orderId = await sell(page, f, 1);

            const editPage = await page.goto('/pos/edit_sale?id=' + orderId, { waitUntil: 'domcontentloaded' });
            expect(editPage!.status()).toBe(200);
            await expect(page.locator('body')).toContainText('Edit Sale #' + orderId);
            await expect(page.locator('body')).toContainText(f.productName);

            const res = await editSale(page, orderId, {
                items: [{ code: f.code, price: f.price, qty: 2 }],
                settle_mode: 'account',
                settle_payment_method: 1,
            });
            expect(res.status, res.text).toBe(200);

            const audit = await page.request.get('/api/sales/' + orderId + '/edits', {
                headers: { Accept: 'application/json' },
            });
            expect(audit.status()).toBe(200);
            const body = await audit.json();
            expect(body.data.edits.length).toBe(1);

            const row = body.data.edits[0];
            expect(Number(row.old_grandtotal)).toBeCloseTo(500, 2);
            expect(Number(row.new_grandtotal)).toBeCloseTo(1000, 2);
            expect(row.before_json).toContain(f.code);
            expect(row.after_json).toContain(f.code);
            expect(row.note).toContain('Diff added to customer balance');
            expect(row.settle_mode).toBe('account');
            expect(typeof row.edited_by).toBe('string');
            expect(row.edited_by.length).toBeGreaterThan(0);

            const list = await page.goto('/pos/sale_edits', { waitUntil: 'domcontentloaded' });
            expect(list!.status()).toBe(200);
            await expect(page.locator('body')).toContainText('Sale Edit Audit');
            await expect(page.locator('body')).toContainText('#' + orderId);
            await expect(page.locator('body')).toContainText(f.productName);
        } finally {
            await cleanup(page, f, orderId ? [orderId] : []);
        }
    });

    test('a paid sale cannot be reduced below what was tendered', async ({ page }) => {
        await login(page);
        const f = await fixture(page, 500, 8);
        const orderIds: number[] = [];

        try {
            // 2 × 500 = 1,000 paid in full.
            const refundOrder = await sell(page, f, 2);
            orderIds.push(refundOrder);

            // Reduce to 1 item and refund the 500 difference in cash.
            const refund = await editSale(page, refundOrder, {
                items: [{ code: f.code, price: f.price, qty: 1 }],
                settle_mode: 'refund',
                settle_payment_method: 1,
            });
            expect(refund.status, refund.text).toBe(200);
            expect(refund.json.data.grand_total).toBeCloseTo(500, 2);
            // The refund takes paid down to the new total, never below it.
            expect(refund.json.data.paid_amt).toBeGreaterThanOrEqual(500 - 0.001);
            expect(refund.json.data.paid_amt).toBeCloseTo(500, 2);
            expect(refund.json.data.settle_mode).toBe('refund');
            expect(await balanceOf(page, f.customerId)).toBeCloseTo(0, 2);

            // A second paid sale reduced the same way but kept as credit: the full
            // tender stays recorded as paid (never silently reduced).
            const creditOrder = await sell(page, f, 2);
            orderIds.push(creditOrder);

            const credit = await editSale(page, creditOrder, {
                items: [{ code: f.code, price: f.price, qty: 1 }],
                settle_mode: 'credit',
                settle_payment_method: 1,
            });
            expect(credit.status, credit.text).toBe(200);
            expect(credit.json.data.grand_total).toBeCloseTo(500, 2);
            expect(credit.json.data.paid_amt).toBeCloseTo(1000, 2);
            expect(credit.json.data.settle_mode).toBe('credit');

            const invoice = await page.goto('/pos/view_invoice_a4?id=' + refundOrder, { waitUntil: 'domcontentloaded' });
            expect(invoice!.status()).toBe(200);
            await expect(page.locator('#sheet')).toContainText('500.00');
        } finally {
            await cleanup(page, f, orderIds);
        }
    });
});