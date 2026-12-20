import { test, expect } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * The payment dialog carries the legacy fields: Amount, POS Amount, Transfer
 * Amount and — for a customer the shop holds money for — the deposit amount,
 * including the Debit method.
 */
test.describe('POS payment fields', () => {
    test('shows deposit and Debit for a customer with credit', async ({ page }) => {
        await login(page);

        const csrf = await page.evaluate(() => {
            const app = (window as unknown as { APP?: { csrf?: string } }).APP;

            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                || (app && app.csrf) || '';
        });

        const customersResponse = await page.request.get('/api/pos/customers?q=', {
            headers: { Accept: 'application/json' },
        });
        const customersBody = await customersResponse.json();
        const customers = (customersBody.data && customersBody.data.customers) || [];
        const customer = customers.find((c: { is_walk_in?: boolean; balance?: number }) =>
            !c.is_walk_in && Number(c.balance || 0) <= 0);

        test.skip(!customer, 'needs a named customer with no outstanding balance');

        const productsResponse = await page.request.get('/api/products?q=', {
            headers: { Accept: 'application/json' },
        });
        const productsBody = await productsResponse.json();
        const product = ((productsBody.data && productsBody.data.products) || [])[0];
        expect(product, 'this spec needs at least one product in the tenant').toBeTruthy();

        const paymentResponse = await page.request.post('/api/ledger/payments', {
            headers: { 'X-CSRF-Token': csrf, Accept: 'application/json' },
            data: { customer_id: customer.id, amount: 100, payment_method_id: 1, note: 'e2e deposit probe' },
        });
        expect(paymentResponse.status()).toBe(200);
        const receipt = (await paymentResponse.json()).data.receipt;

        try {
            await goto(page, '/pos?outlet=1');

            await page.getByRole('textbox', { name: 'Customers' }).fill(customer.fullname);
            await page.getByRole('button', { name: new RegExp(customer.fullname) }).first().click();

            const barcode = page.getByRole('textbox', { name: 'Scan your barcode' });
            await barcode.fill(product.code);
            await barcode.press('Enter');

            await page.getByRole('button', { name: 'Payment', exact: true }).click();

            await expect(page.getByTestId('pos-pay-amount')).toBeVisible();
            await expect(page.getByTestId('pos-pay-pos')).toBeVisible();
            await expect(page.getByTestId('pos-pay-transfer')).toBeVisible();
            await expect(page.getByTestId('pos-pay-deposit')).toBeVisible();

            const deposit = Number(await page.getByTestId('pos-pay-deposit').inputValue());
            expect(deposit).toBeGreaterThanOrEqual(100);

            await page.locator('#pf-method').selectOption('6');

            // Debit is credit, not a tender: the amount box goes away, the on-credit
            // figure takes its place, and the button names the act it will perform.
            await expect(page.getByTestId('pos-pay-amount')).toBeHidden();
            await expect(page.getByTestId('pos-pay-on-credit')).toBeVisible();
            await expect(page.getByRole('button', { name: 'Complete credit sale' })).toBeVisible();
            await expect(page.getByTestId('pos-pay-change')).toHaveText('0.00');
        } finally {
            await page.request.delete('/api/ledger/payments/' + receipt.id, {
                headers: { 'X-CSRF-Token': csrf, Accept: 'application/json' },
            });
        }
    });
});
