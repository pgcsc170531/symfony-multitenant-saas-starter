import { test, expect } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * The till's payment dialog must show the customer chosen in the cart — a named
 * customer is not a walk-in, so the editable "Walk-in account" input is replaced
 * by a locked row carrying their name.
 */
test.describe('POS payment dialog customer', () => {
    test('shows the selected customer instead of the walk-in placeholder', async ({ page }) => {
        await login(page);

        const response = await page.request.get('/api/pos/customers?q=', {
            headers: { Accept: 'application/json' },
        });
        const body = await response.json();
        const customers = (body.data && body.data.customers) || [];
        const customer = customers.find((c: { is_walk_in?: boolean }) => !c.is_walk_in);

        expect(customer, 'this spec needs at least one named customer in the tenant').toBeTruthy();

        const productsResponse = await page.request.get('/api/products?q=', {
            headers: { Accept: 'application/json' },
        });
        const productsBody = await productsResponse.json();
        const product = ((productsBody.data && productsBody.data.products) || [])[0];

        expect(product, 'this spec needs at least one product in the tenant').toBeTruthy();

        await goto(page, '/pos?outlet=1');

        await page.getByRole('textbox', { name: 'Customers' }).fill(customer.fullname);
        await page.getByRole('button', { name: new RegExp(customer.fullname) }).first().click();

        // Add a product by code (the product grid is desktop-only) so Payment unlocks;
        // do not submit the sale.
        const barcode = page.getByRole('textbox', { name: 'Scan your barcode' });
        await barcode.fill(product.code);
        await barcode.press('Enter');
        await page.getByRole('button', { name: 'Payment', exact: true }).click();

        const selected = page.getByTestId('pos-pay-customer');
        await expect(selected).toBeVisible();
        await expect(selected).toContainText(customer.fullname);

        // The walk-in name field must not be offered while a named customer owns the sale.
        await expect(page.getByTestId('pos-pay-walkin-name')).toBeHidden();
    });
});
