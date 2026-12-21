import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F4.1 — POS deposit slip and the sale documents.
 *
 * Legacy: `/pos/deposit?id=` (print_deposit.php), `/pos/view_invoice?id=`
 * (print_invoice.php) and `/pos/view_invoice_a4?id=` (print_invoice_a4.php).
 *
 * The deposit slip reprints the order's LAST payment and the balance frozen on
 * the sale; the A4 document prints the stored totals. Everything below creates
 * its own probe rows and removes them again.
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

interface Fixture {
    customerId: number;
    customerName: string;
    productId: number;
    productName: string;
    code: string;
    price: number;
}

async function fixture(page: Page, price = 500): Promise<Fixture> {
    const stamp = Date.now() + '-' + Math.random().toString(36).slice(2, 6);
    const customerName = 'E2E DEPOSIT ' + stamp;
    const productName = 'Deposit probe ' + stamp;

    const customer = await page.request.post('/api/customers', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: {
            fullname: customerName,
            email: `e2e.deposit.${stamp}@example.test`,
            mobile: '08000000010',
        },
    });
    expect(customer.status(), await customer.text()).toBe(201);
    const customerId = Number((await customer.json()).data.customer.id);

    const products = await (await page.request.get('/api/products?q=', { headers: { Accept: 'application/json' } })).json();
    const template = (products.data.products || []).find((p: { category?: string }) => String(p.category || '').trim() !== '');
    const code = 'E2EDEP' + Date.now() + Math.random().toString(36).slice(2, 5).toUpperCase();

    const created = await page.request.post('/api/products', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: {
            code,
            name: productName,
            category: String(template ? template.category : '1'),
            purchase: '100',
            retail: String(price),
            wholesale: '100',
            qty: { '1': '3' },
        },
    });
    expect(created.status(), await created.text()).toBe(201);
    const productId = Number((await created.json()).data.product.id);

    return { customerId, customerName, productId, productName, code, price };
}

async function cleanup(page: Page, f: Fixture, orderId = 0, paymentId = 0): Promise<void> {
    const headers = { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' };

    if (orderId > 0) {
        await page.request.delete('/api/sales/' + orderId, { headers });
    }

    if (paymentId > 0) {
        await page.request.delete('/api/ledger/payments/' + paymentId, { headers });
    }

    await page.request.delete('/api/products/' + f.productId, { headers });
    await page.request.delete('/api/customers/' + f.customerId, { headers });
}

async function sell(
    page: Page,
    f: Fixture,
    extra: Record<string, unknown> = {}
): Promise<number> {
    const sale = await page.request.post('/api/pos/sale', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: {
            lines: [{ code: f.code, price: f.price, qty: 1, set: '' }],
            discount: '0', total: f.price, tax: 0,
            customer_id: String(f.customerId), paid_by: '1', paid: f.price,
            paid_pos: 0, paid_bank: 0, deposit_used: 0, return_change: '0',
            walk_in_name: '', gift_card: '', outlet: 1, suspend_id: '0',
            ...extra,
        },
    });
    expect(sale.status(), await sale.text()).toBe(201);

    return Number((await sale.json()).data.order_id);
}

test.describe('F4.1 POS deposit slip and A4 invoice', () => {
    test('a deposit is clamped to the credit left', async ({ page }) => {
        await login(page);
        const f = await fixture(page, 500);
        let paymentId = 0;
        let orderId = 0;

        try {
            // The shop holds 200 of the customer's money.
            const deposit = await page.request.post('/api/ledger/payments', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                data: { customer_id: f.customerId, amount: 200, payment_method_id: 1, note: 'e2e deposit clamp' },
            });
            expect(deposit.status(), await deposit.text()).toBe(200);
            paymentId = Number((await deposit.json()).data.receipt.id);
            expect(await balanceOf(page, f.customerId)).toBeCloseTo(-200, 2);

            // The till asks for 400 of deposit against a 500 sale; only 200 exists.
            orderId = await sell(page, f, { paid: 0, deposit_used: 400 });

            // 500 − 200 deposit = 300 owed; the request for 400 was not honoured.
            expect(await balanceOf(page, f.customerId)).toBeCloseTo(300, 2);

            await goto(page, '/pos/deposit?id=' + orderId);
            const slip = page.locator('#receipt');
            await expect(slip).toContainText('Cash Deposit Slip');
            await expect(slip).toContainText('DEPOSIT');
            await expect(slip).toContainText('200.00');
            await expect(slip).toContainText('300.00');
        } finally {
            await cleanup(page, f, orderId, paymentId);
        }
    });

    test('the deposit slip prints the same figures', async ({ page }) => {
        await login(page);
        const f = await fixture(page, 500);
        let orderId = 0;

        try {
            orderId = await sell(page, f);

            const response = await page.goto('/pos/deposit?id=' + orderId, { waitUntil: 'domcontentloaded' });
            expect(response!.status()).toBe(200);

            await expect(page.locator('#receipt')).toContainText('Cash Deposit Slip');
            await expect(page.locator('#receipt')).toContainText(f.customerName);
            await expect(page.locator('#receipt')).toContainText('Cash');
            await expect(page.locator('#receipt')).toContainText('500.00');
            await expect(page.locator('#receipt')).toContainText('Account Balance');
            await expect(page.locator('#receipt')).toContainText('Sign & Company Stamp');
            await expect(page.locator('#receipt')).toContainText('Salepoint.ng | 08066620283');
            await expect(page.locator('#receipt')).toContainText('0.00');
        } finally {
            await cleanup(page, f, orderId);
        }
    });

    test('the A4 invoice prints the stored totals', async ({ page }) => {
        await login(page);
        const f = await fixture(page, 500);
        let orderId = 0;

        try {
            orderId = await sell(page, f);

            const response = await page.goto('/pos/view_invoice_a4?id=' + orderId, { waitUntil: 'domcontentloaded' });
            expect(response!.status()).toBe(200);

            const sheet = page.locator('#sheet');
            await expect(sheet).toContainText(f.customerName);
            await expect(sheet).toContainText(f.productName);
            await expect(sheet).toContainText('500.00');
            await expect(sheet).toContainText(String(orderId));
        } finally {
            await cleanup(page, f, orderId);
        }
    });
});