import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * Debit at the till and the "Take a deposit first" round trip.
 *
 * Debit (method 6) is credit, never a tender: an amount typed against it must not
 * shrink the customer's debt, and the payment dialog does not even offer the
 * field. When the customer wants to pay something now, the cashier goes through
 * Receive Payment (one ledger credit, its own receipt) and returns to the till
 * with the basket intact and the deposit already applied to the sale.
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
    code: string;
    price: number;
}

async function fixture(page: Page, price = 500): Promise<Fixture> {
    const stamp = Date.now() + '-' + Math.random().toString(36).slice(2, 6);
    const customerName = 'E2E DEBIT ' + stamp;

    const customer = await page.request.post('/api/customers', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: {
            fullname: customerName,
            email: `e2e.debit.${stamp}@example.test`,
            mobile: '08000000009',
        },
    });
    expect(customer.status(), await customer.text()).toBe(201);
    const customerId = Number((await customer.json()).data.customer.id);

    const products = await (await page.request.get('/api/products?q=', { headers: { Accept: 'application/json' } })).json();
    const template = (products.data.products || []).find((p: { category?: string }) => String(p.category || '').trim() !== '');
    const code = 'E2EDBT' + Date.now() + Math.random().toString(36).slice(2, 5).toUpperCase();

    const created = await page.request.post('/api/products', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: {
            code,
            name: 'Debit probe ' + stamp,
            category: String(template ? template.category : '1'),
            purchase: '100',
            retail: String(price),
            wholesale: '100',
            qty: { '1': '3' },
        },
    });
    expect(created.status(), await created.text()).toBe(201);
    const productId = Number((await created.json()).data.product.id);

    return { customerId, customerName, productId, code, price };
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

test.describe('POS Debit and deposit-first', () => {
    test('a typed amount on Debit does not shrink the debt', async ({ page }) => {
        await login(page);
        const f = await fixture(page);
        let orderId = 0;

        try {
            const before = await balanceOf(page, f.customerId);

            // The old loophole: post the full total as "paid" while the method is Debit.
            const sale = await page.request.post('/api/pos/sale', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                data: {
                    lines: [{ code: f.code, price: f.price, qty: 1, set: '' }],
                    discount: '0', total: f.price, tax: 0,
                    customer_id: String(f.customerId), paid_by: '6', paid: f.price,
                    paid_pos: 0, paid_bank: 0, deposit_used: 0, return_change: '0',
                    walk_in_name: '', gift_card: '', outlet: 1, suspend_id: '0',
                },
            });
            expect(sale.status(), await sale.text()).toBe(201);
            orderId = Number((await sale.json()).data.order_id);

            // Debit is not money: the whole sale is owed.
            expect(await balanceOf(page, f.customerId)).toBeCloseTo(before + f.price, 2);
        } finally {
            await cleanup(page, f, orderId);
        }
    });

    test('take a deposit first and come back to finish the sale', async ({ page }) => {
        await login(page);
        const f = await fixture(page, 500);
        const deposit = 200;
        let paymentId = 0;

        try {
            await goto(page, '/pos?outlet=1');

            await page.getByRole('textbox', { name: 'Customers' }).fill(f.customerName);
            await page.getByRole('button', { name: new RegExp(f.customerName) }).first().click();

            const barcode = page.getByRole('textbox', { name: 'Scan your barcode' });
            await barcode.fill(f.code);
            await barcode.press('Enter');

            await page.getByRole('button', { name: 'Payment', exact: true }).click();
            await page.locator('#pf-method').selectOption('6');

            // Debit: no tender field, the whole total is on credit, and the deposit option.
            await expect(page.getByTestId('pos-pay-amount')).toBeHidden();
            await expect(page.getByTestId('pos-pay-on-credit')).toContainText('500.00');
            await page.getByTestId('pos-take-deposit-first').click();

            // Receive Payment opens with the customer chosen and the credit amount prefilled.
            await expect(page).toHaveURL(/\/debit\/receive_payment/);
            await expect(page.locator('main')).toContainText(f.customerName);
            await expect(page.locator('#amount')).toHaveValue('500');

            // Take a smaller deposit: part now, the rest on credit.
            await page.locator('#amount').fill(String(deposit));
            await page.locator('#payment_method_id').selectOption({ label: 'Cash' });

            const paid = page.waitForResponse((r) => r.url().includes('/api/ledger/payments')
                && r.request().method() === 'POST');
            await page.getByRole('button', { name: /submit payment/i }).click();
            const paidBody = await (await paid).json();
            paymentId = Number(paidBody.data.receipt.id);

            await expect(page.getByTestId('receipt-panel')).toBeVisible();
            await page.getByTestId('proceed-to-sale').click();

            // Back at the till: the basket is intact, the dialog is open on Debit and
            // the deposit just taken is already applied to the sale.
            await expect(page).toHaveURL(/\/pos(\?|$)/);
            await expect(page.getByRole('textbox', { name: 'Customers' })).toHaveValue(f.customerName);
            await expect(page.getByTestId('pos-pay-deposit')).toBeVisible();
            await expect(page.getByTestId('pos-pay-deposit')).toHaveValue(String(deposit));
            await expect(page.getByTestId('pos-pay-on-credit')).toContainText('300.00');
            await expect(page.getByRole('button', { name: 'Complete credit sale' })).toBeVisible();
        } finally {
            // The final sale is not submitted: reversing the deposit receipt and
            // removing the probe leaves the tenant exactly as it was found.
            await cleanup(page, f, 0, paymentId);
        }
    });
});
