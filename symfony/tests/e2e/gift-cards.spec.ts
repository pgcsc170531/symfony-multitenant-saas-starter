import { test, expect, type Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F5.1 — Gift cards (port of application/controllers/Gift_card.php).
 *
 * Each test creates its own card and removes it (or leaves the used card for the
 * POS/redeem history, which is the point of the "used cannot be deleted" rule).
 */
async function csrf(page: Page): Promise<string> {
    return page.evaluate(() => {
        const app = (window as unknown as { APP?: { csrf?: string } }).APP;

        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
            || (app && app.csrf) || '';
    });
}

function uniqueNumber(): string {
    return ('E2E' + Date.now()).slice(0, 20);
}

test.describe('F5.1 Gift cards', () => {
    test('a gift card is created with a unique code', async ({ page }) => {
        await login(page);

        const number = uniqueNumber();
        await goto(page, '/gift_card/add_gift_card');

        await page.locator('#gift-card-number').fill(number);
        await page.locator('#gift-card-value').fill('50');
        await page.locator('#gift-card-expiry').fill('2030-12-31');
        await page.getByRole('button', { name: 'Submit' }).click();

        await page.waitForURL(/\/gift_card\/list_gift_card/);
        const row = page.locator('tbody tr', { hasText: number });
        await expect(row).toBeVisible();
        await expect(row).toContainText(/not in use/i);

        // The same code cannot be created twice.
        const duplicate = await page.request.post('/api/gift-cards', {
            headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            data: { gift_card_number: number, value: 50, expiry_date: '2030-12-31' },
        });
        expect(duplicate.status()).toBe(409);

        // Delete the unused card from the list.
        page.once('dialog', (dialog) => dialog.accept());
        await row.getByRole('button', { name: 'Delete' }).click();
        await expect(page.locator('tbody tr', { hasText: number })).toHaveCount(0);
    });

    test('the list pages like the legacy screen', async ({ page }) => {
        await login(page);
        await goto(page, '/gift_card/list_gift_card');

        await expect(page.getByRole('heading', { name: 'List Gift Card' })).toBeVisible();
        await expect(page.getByRole('columnheader', { name: 'Gift Card Number' })).toBeVisible();
        await expect(page.getByRole('columnheader', { name: /Value/ })).toBeVisible();
        await expect(page.getByRole('columnheader', { name: 'Expiry Date' })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Add Gift Card' })).toBeVisible();
    });

    test('a used card cannot be deleted', async ({ page }) => {
        await login(page);

        const productsResponse = await page.request.get('/api/products?q=', {
            headers: { Accept: 'application/json' },
        });
        const productsBody = await productsResponse.json();
        const product = ((productsBody.data && productsBody.data.products) || [])[0];
        expect(product, 'this spec needs at least one product in the tenant').toBeTruthy();

        const customersResponse = await page.request.get('/api/pos/customers?q=', {
            headers: { Accept: 'application/json' },
        });
        const customersBody = await customersResponse.json();
        const customers = (customersBody.data && customersBody.data.customers) || [];
        const walkIn = customers.find((c: { is_walk_in?: boolean }) => c.is_walk_in) || customers[0];
        expect(walkIn, 'this spec needs the walk-in customer').toBeTruthy();

        const token = await csrf(page);
        const number = uniqueNumber();
        const price = Number(product.retail_price) || 1500;

        const create = await page.request.post('/api/gift-cards', {
            headers: { 'X-CSRF-Token': token, Accept: 'application/json' },
            data: { gift_card_number: number, value: price, expiry_date: '2030-12-31' },
        });
        expect(create.status()).toBe(200);
        const card = (await create.json()).data.gift_card;

        const sale = await page.request.post('/api/pos/sale', {
            headers: { 'X-CSRF-Token': token, Accept: 'application/json' },
            data: {
                lines: [{ code: product.code, price: price, qty: 1, set: '' }],
                discount: '0', total: price, tax: 0,
                customer_id: String(walkIn.id), paid_by: '7', paid: price,
                paid_pos: 0, paid_bank: 0, deposit_used: 0, return_change: '0',
                walk_in_name: '', gift_card: number, outlet: 1, suspend_id: '0',
            },
        });
        expect(sale.status(), await sale.text()).toBe(201);
        const orderId = (await sale.json()).data.order_id;

        try {
            const remove = await page.request.delete('/api/gift-cards/' + card.id, {
                headers: { 'X-CSRF-Token': token, Accept: 'application/json' },
            });
            expect(remove.status()).toBe(409);
        } finally {
            await page.request.delete('/api/sales/' + orderId, {
                headers: { 'X-CSRF-Token': token, Accept: 'application/json' },
            });
        }
    });
});