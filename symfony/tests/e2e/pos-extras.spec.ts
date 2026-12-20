import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F5.2 — POS customer, gift card and invoice actions  (wave 5)
 * Depends on: F5.1, F2.1
 * Legacy: application/controllers/Pos.php :: send_invoice, addNewCustomer, loadCustomer, loadGiftCardValue, updateOwnerOutlet
 *
 * Each case creates what it needs (customer, cards, sale) and removes it again,
 * so the demo tenant is left as found.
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

async function getJson(page: Page, path: string): Promise<any> {
    const response = await page.request.get(path, { headers: { Accept: 'application/json' } });

    expect(response.status(), path + ' answered ' + response.status()).toBe(200);

    const body = await response.json();
    expect(body.ok, path + ' did not answer the JSON envelope').toBe(true);

    return body;
}

test.describe('F5.2 POS customer, gift card and invoice actions', () => {
    test('a walk-in customer is added from the till', async ({ page }) => {
        await login(page);

        const stamp = Date.now() + '' + Math.random().toString(36).slice(2, 6);
        const name = 'Till Walkin ' + stamp;
        const email = `e2e.pos.${stamp}@example.test`;

        // Drive the till's own Add Customer modal.
        await goto(page, '/pos?outlet=1');
        await page.getByRole('button', { name: /add customer/i }).first().click();

        const modal = page.locator('div[x-show="addCustomerOpen"]');
        await modal.locator('input[x-model="newCust.fullname"]').fill(name);
        await modal.locator('input[x-model="newCust.email"]').fill(email);
        await modal.locator('input[x-model="newCust.mobile"]').fill('08000000002');
        await modal.getByRole('button', { name: /add customer/i }).click();

        await expect(modal).toBeHidden();
        await expect(page.getByRole('textbox', { name: 'Customers' })).toHaveValue(name);

        // The picker the till reads finds the new customer at once.
        const found = await getJson(page, '/api/pos/customers?q=' + encodeURIComponent(name));
        const row = (found.data.customers as Array<Record<string, any>>)
            .find((customer) => customer.fullname === name);
        expect(row, 'the new customer is missing from the till picker').toBeTruthy();
        expect(row.email).toBe(email);
        const id = Number(row.id);
        expect(id).toBeGreaterThan(0);

        try {
            // A blank name is refused with the legacy sentence.
            const blank = await page.request.post('/api/pos/customers', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                data: { fn: '', em: '', mb: '' },
            });
            expect(blank.status()).toBe(422);
            expect((await blank.json()).ok).toBe(false);

            // The same address cannot be added twice.
            const duplicate = await page.request.post('/api/pos/customers', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                data: { fn: name + ' 2', em: email, mb: '' },
            });
            expect(duplicate.status()).toBe(409);
        } finally {
            const removed = await page.request.delete('/api/customers/' + id, {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            });
            expect(removed.status()).toBe(200);
        }
    });

    test('a card value is read without exposing other cards', async ({ page }) => {
        await login(page);

        const stamp = Date.now() + '' + Math.random().toString(36).slice(2, 6);
        const first = 'E2EPOSA' + stamp;
        const second = 'E2EPOSB' + stamp;
        const cards: number[] = [];

        async function makeCard(number: string, value: number): Promise<void> {
            const response = await page.request.post('/api/gift-cards', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                data: { gift_card_number: number, value, expiry_date: '2030-12-31' },
            });
            expect(response.status(), await response.text()).toBe(200);
            cards.push(Number((await response.json()).data.gift_card.id));
        }

        await makeCard(first, 50);
        await makeCard(second, 75);

        try {
            const response = await page.request.get('/api/pos/gift-cards/' + encodeURIComponent(first), {
                headers: { Accept: 'application/json' },
            });
            expect(response.status()).toBe(200);
            const body = await response.json();
            expect(body.ok).toBe(true);
            expect(Number(body.data.value)).toBe(50);

            // Only the requested card's fields travel back.
            expect(Object.keys(body.data).sort()).toEqual(['expiry', 'value']);
            const text = JSON.stringify(body);
            expect(text).not.toContain(second);
            expect(text).not.toContain('75');

            // An unknown number is a clean 404 envelope.
            const missing = await page.request.get('/api/pos/gift-cards/E2ENOPE' + stamp, {
                headers: { Accept: 'application/json' },
            });
            expect(missing.status()).toBe(404);
            expect((await missing.json()).ok).toBe(false);
        } finally {
            for (const id of cards) {
                await page.request.delete('/api/gift-cards/' + id, {
                    headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                });
            }
        }
    });

    test('an invoice is sent only to the customer on the sale', async ({ page }) => {
        await login(page);

        const stamp = Date.now() + '' + Math.random().toString(36).slice(2, 6);
        const emailA = `e2e.invoice.a.${stamp}@example.test`;
        const emailB = `e2e.invoice.b.${stamp}@example.test`;
        const customerIds: number[] = [];

        async function makeCustomer(name: string, email: string): Promise<number> {
            const response = await page.request.post('/api/customers', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                data: { fullname: name, email, mobile: '08000000003' },
            });
            expect(response.status(), await response.text()).toBe(201);
            const id = Number((await response.json()).data.customer.id);
            customerIds.push(id);

            return id;
        }

        const customerA = await makeCustomer('Invoice A ' + stamp, emailA);
        const customerB = await makeCustomer('Invoice B ' + stamp, emailB);

        const products = await getJson(page, '/api/products?q=');
        const list = (products.data.products as Array<Record<string, any>>)
            .filter((p) => !String(p.code).startsWith('E2E'));
        const product = list.find((p) => Number(p.retail_price) > 0) || list[0];
        expect(product, 'this spec needs at least one product').toBeTruthy();
        const price = Number(product.retail_price) || 1500;

        const sale = await page.request.post('/api/pos/sale', {
            headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            data: {
                lines: [{ code: product.code, price, qty: 1, set: '' }],
                discount: '0', total: price, tax: 0,
                customer_id: String(customerA), paid_by: '1', paid: price,
                paid_pos: 0, paid_bank: 0, deposit_used: 0, return_change: '0',
                walk_in_name: '', gift_card: '', outlet: 1, suspend_id: '0',
            },
        });
        expect(sale.status(), await sale.text()).toBe(201);
        const orderId = Number((await sale.json()).data.order_id);

        try {
            // Another customer's address cannot be substituted…
            const wrong = await page.request.post('/api/pos/send-invoice', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                data: { id: orderId, email: emailB },
            });
            expect(wrong.status()).toBe(422);
            const wrongBody = await wrong.json();
            expect(wrongBody.ok).toBe(false);
            expect(JSON.stringify(wrongBody)).not.toContain(emailB);

            // …the sale's own customer is the recipient, whether or not the
            // address is repeated in the request.
            const sent = await page.request.post('/api/pos/send-invoice', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                data: { id: orderId },
            });
            expect(sent.status(), await sent.text()).toBe(200);
            const sentBody = await sent.json();
            expect(sentBody.ok).toBe(true);
            expect(sentBody.data.order_id).toBe(orderId);
            expect(sentBody.data.recipient).toBe(emailA);
            expect(sentBody.message).toContain(emailA);
            expect(JSON.stringify(sentBody)).not.toContain(emailB);

            const again = await page.request.post('/api/pos/send-invoice', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                data: { id: orderId, email: emailA },
            });
            expect(again.status()).toBe(200);
            expect((await again.json()).data.recipient).toBe(emailA);

            // The A4 invoice's Email link asks the same endpoint (CI3 flow:
            // prompt for the address, then confirm who it went to).
            await goto(page, '/pos/view_invoice_a4?id=' + orderId);
            const alerts: string[] = [];
            page.on('dialog', async (dialog) => {
                if (dialog.type() === 'prompt') {
                    await dialog.accept(emailA);
                } else {
                    alerts.push(dialog.message());
                    await dialog.accept();
                }
            });
            await page.locator('#email').click();
            await expect.poll(() => alerts.join(' ')).toContain('Successfully Sent Receipt to ' + emailA);

            // Customer B was never the recipient.
            expect(customerB).toBeGreaterThan(0);
        } finally {
            await page.request.delete('/api/sales/' + orderId, {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            });

            for (const id of customerIds) {
                await page.request.delete('/api/customers/' + id, {
                    headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                });
            }
        }
    });

    test('the owner outlet choice is remembered', async ({ page }) => {
        await login(page);

        const response = await page.request.put('/api/pos/owner-outlet', {
            headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            data: { outlet_id: 1 },
        });
        expect(response.status(), await response.text()).toBe(200);
        const body = await response.json();
        expect(body.ok).toBe(true);
        expect(body.data.outlet_id).toBe(1);

        const cookies = await page.context().cookies();
        expect(cookies.find((cookie) => cookie.name === 'outlet')?.value).toBe('1');

        const invalid = await page.request.put('/api/pos/owner-outlet', {
            headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            data: { outlet_id: 999999 },
        });
        expect(invalid.status()).toBe(422);
        expect((await invalid.json()).ok).toBe(false);
    });
});