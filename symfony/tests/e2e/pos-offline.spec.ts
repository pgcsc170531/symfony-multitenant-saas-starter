import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F4.3 — POS offline queue and devices.
 *
 * Legacy: `/pos/offline_bootstrap`, `/pos/device_ping`, `/pos/offline_sync`,
 * `/pos/devices`, `/pos/offline_queue`, `/pos/offline_imports`,
 * `/pos/offline_conflicts`, `/pos/device_save`.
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

async function fixture(page: Page, price = 500, qty = 3): Promise<Fixture> {
    const stamp = Date.now() + '-' + Math.random().toString(36).slice(2, 6);
    const customerName = 'E2E OFFLINE ' + stamp;
    const productName = 'Offline probe ' + stamp;

    const customer = await page.request.post('/api/customers', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: {
            fullname: customerName,
            email: `e2e.offline.${stamp}@example.test`,
            mobile: '08000000012',
        },
    });
    expect(customer.status(), await customer.text()).toBe(201);
    const customerId = Number((await customer.json()).data.customer.id);

    const products = await (await page.request.get('/api/products?q=', { headers: { Accept: 'application/json' } })).json();
    const template = (products.data.products || []).find((p: { category?: string }) => String(p.category || '').trim() !== '');
    const code = 'E2EOFF' + Date.now() + Math.random().toString(36).slice(2, 5).toUpperCase();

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

function offlineSale(f: Fixture, ref: string, qty = 1): Record<string, unknown> {
    const total = f.price * qty;
    const now = new Date().toISOString().slice(0, 19).replace('T', ' ');

    return {
        offline_ref: ref,
        client_ref: '',
        install_id: '',
        origin: 'http://demo.localhost:8091',
        created_datetime: now,
        outlet_id: 1,
        customer_id: String(f.customerId),
        customer_name: f.customerName,
        walk_in_name: '',
        cashier_name: '',
        payment_method: '1',
        cheque_number: '',
        card_number: '',
        gift_card: '',
        items: [{ pcode: f.code, name: f.productName, price: f.price, qty }],
        total_items: qty,
        gross_total: total,
        subtotal: total,
        discount_total: '0',
        discount_amt: 0,
        tax: 0,
        tax_amt: 0,
        grandtotal: total,
        paid: total,
        transfer_paid: 0,
        transfer_paid_bank: 0,
        deposit_used: 0,
        paid_total: total,
        returned_change: 0,
    };
}

async function installId(page: Page): Promise<string> {
    const boot = await page.request.get('/pos/offline_bootstrap?outlet_id=1', {
        headers: { Accept: 'application/json' },
    });
    const body = await boot.json();
    expect(boot.status(), JSON.stringify(body)).toBe(200);
    expect(body.ok).toBe(true);
    expect(body.success).toBe(true);

    return String(body.data.install_id || '');
}

test.describe('F4.3 POS offline queue and devices', () => {
    test('an offline sale replays exactly once', async ({ page }) => {
        await login(page);
        const f = await fixture(page, 500, 3);
        const ref = 'OFFE2E-' + Date.now() + '-A';
        let orderId = 0;

        try {
            const install = await installId(page);
            const payload = {
                install_id: install,
                device_uuid: 'e2e-device-a-' + Date.now(),
                device_label: '',
                device_time: new Date().toISOString(),
                sales: [offlineSale(f, ref)],
            };
            const headers = { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' };

            const first = await page.request.post('/pos/offline_sync', { headers, data: payload });
            expect(first.status(), await first.text()).toBe(200);
            const firstBody = await first.json();
            expect(firstBody.ok).toBe(true);
            expect(firstBody.success).toBe(true);
            expect(firstBody.data.results[0].status).toBe('imported');
            orderId = Number(firstBody.data.results[0].order_id);
            expect(orderId).toBeGreaterThan(0);
            expect(await stockOf(page, f.code)).toBe(2);

            // A retry of the same reference is a duplicate — no second sale, no
            // second stock deduction.
            const second = await page.request.post('/pos/offline_sync', { headers, data: payload });
            const secondBody = await second.json();
            expect(secondBody.data.results[0].status).toBe('duplicate');
            expect(Number(secondBody.data.results[0].order_id)).toBe(orderId);
            expect(await stockOf(page, f.code)).toBe(2);
        } finally {
            await cleanup(page, f, orderId ? [orderId] : []);
        }
    });

    test('a conflicting replay is listed, not silently dropped', async ({ page }) => {
        await login(page);
        // One unit on the shelf; the offline sale takes two, pushing stock negative.
        const f = await fixture(page, 500, 1);
        const ref = 'OFFE2E-' + Date.now() + '-B';
        let orderId = 0;

        try {
            const install = await installId(page);
            const payload = {
                install_id: install,
                device_uuid: 'e2e-device-b-' + Date.now(),
                device_label: '',
                device_time: new Date().toISOString(),
                sales: [offlineSale(f, ref, 2)],
            };
            const response = await page.request.post('/pos/offline_sync', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                data: payload,
            });
            const body = await response.json();
            expect(body.data.results[0].status).toBe('imported');
            expect(body.data.results[0].flags).toContain('negative_stock');
            orderId = Number(body.data.results[0].order_id);
            expect(await stockOf(page, f.code)).toBe(-1);

            await goto(page, '/pos/offline_conflicts');
            await expect(page.locator('body')).toContainText(f.code);
            await expect(page.locator('body')).toContainText(f.productName);
            await expect(page.locator('body')).toContainText(ref);

            await goto(page, '/pos/offline_imports?q=' + encodeURIComponent(ref));
            await expect(page.locator('body')).toContainText(ref);
            await expect(page.locator('body')).toContainText('Stock went negative');
        } finally {
            await cleanup(page, f, orderId ? [orderId] : []);
        }
    });

    test('the existing pos-offline.js still syncs', async ({ page }) => {
        await login(page);
        const f = await fixture(page, 500, 3);
        let orderId = 0;

        try {
            await goto(page, '/pos/offline_queue');
            await expect(page.locator('body')).toContainText('Pending Sync');

            await page.waitForFunction(
                () => !!(window as unknown as { PosOffline?: { isEnabled?: () => boolean } }).PosOffline?.isEnabled?.(),
                null,
                { timeout: 15_000 }
            );

            const ref = await page.evaluate((args) => {
                const engine = (window as unknown as {
                    PosOffline: {
                        buildSale: (ctx: Record<string, unknown>) => Record<string, unknown>;
                        queueSale: (sale: Record<string, unknown>) => Promise<string>;
                    };
                }).PosOffline;
                const sale = engine.buildSale({
                    outlet: 1,
                    clientRef: '',
                    customerId: String(args.customerId),
                    walkInName: '',
                    paidBy: '1',
                    paid: args.total,
                    transferPaid: 0,
                    transferPaidBank: 0,
                    depositUsed: 0,
                    cheque: '',
                    addiCardNumb: '',
                    cardNumb: '',
                    items: [{ pcode: args.code, name: args.name, price: args.price, qty: 1 }],
                    grossTotal: args.total,
                    subtotal: args.total,
                    discountRaw: '0',
                    discountAmt: 0,
                    taxPercent: 0,
                    taxAmt: 0,
                    grandTotal: args.total,
                    returnedChange: 0,
                });

                return engine.queueSale(sale).then(() => String(sale.offline_ref));
            }, { customerId: f.customerId, code: f.code, name: f.productName, price: f.price, total: f.price });

            await expect.poll(
                () => page.evaluate(() => (window as unknown as {
                    PosOffline: { allQueued: () => Promise<unknown[]> };
                }).PosOffline.allQueued().then((rows) => rows.length))
            ).toBeGreaterThan(0);

            const drained = await page.evaluate(() => {
                const engine = (window as unknown as {
                    PosOffline: {
                        syncNow: () => Promise<unknown>;
                        allQueued: () => Promise<unknown[]>;
                    };
                }).PosOffline;

                return engine.syncNow().then(() => engine.allQueued().then((rows) => rows.length));
            });
            expect(drained).toBe(0);

            // The engine's sale landed: stock moved, the audit knows the ref.
            expect(await stockOf(page, f.code)).toBe(2);
            const logs = await page.request.get('/pos/offline_imports?q=' + encodeURIComponent(ref));
            const html = await logs.text();
            expect(html).toContain(ref);
            const match = html.match(/\/pos\/view_invoice\?id=(\d+)/);
            expect(match).not.toBeNull();
            orderId = Number(match![1]);
        } finally {
            await cleanup(page, f, orderId ? [orderId] : []);
        }
    });

    test('the till queues a sale it could not send, then uploads it', async ({ page }) => {
        await login(page);
        const f = await fixture(page, 500, 3);
        let orderId = 0;

        try {
            await goto(page, '/pos?outlet=1');

            // The engine runs on the Symfony till too (F4.3) and has its catalogue.
            await page.waitForFunction(() => {
                const eng = (window as unknown as {
                    PosOffline?: { isEnabled?: () => boolean; config?: () => { products?: unknown[] } | null };
                }).PosOffline;

                return !!eng && eng.isEnabled?.() === true
                    && !!eng.config?.() && ((eng.config()?.products || []).length > 0);
            }, null, { timeout: 20_000 });

            await page.getByRole('textbox', { name: 'Customers' }).fill(f.customerName);
            await page.getByRole('button', { name: new RegExp(f.customerName) }).first().click();

            const barcode = page.getByRole('textbox', { name: 'Scan your barcode' });
            await barcode.fill(f.code);
            await barcode.press('Enter');

            await page.getByRole('button', { name: 'Payment', exact: true }).click();
            await expect(page.getByTestId('pos-pay-amount')).toBeVisible();

            // The sale request never leaves the browser.
            await page.route('**/api/pos/sale', (route) => route.abort());
            await page.getByRole('button', { name: 'Submit', exact: true }).click();

            await expect(page.locator('body')).toContainText('Saved on this till');

            const queued = await page.evaluate(() => (window as unknown as {
                PosOffline: { allQueued: () => Promise<Record<string, unknown>[]> };
            }).PosOffline.allQueued());

            expect(queued.length).toBe(1);
            expect(queued[0].grandtotal).toBe(f.price);
            expect((queued[0].items as Record<string, unknown>[])[0].pcode).toBe(f.code);
            expect(Number(queued[0].customer_id)).toBe(f.customerId);

            // The line returns: the queued sale uploads itself once and moves stock.
            await page.unroute('**/api/pos/sale');
            const drained = await page.evaluate(() => {
                const eng = (window as unknown as {
                    PosOffline: { syncNow: () => Promise<unknown>; allQueued: () => Promise<unknown[]> };
                }).PosOffline;

                return eng.syncNow().then(() => eng.allQueued().then((rows) => rows.length));
            });
            expect(drained).toBe(0);
            expect(await stockOf(page, f.code)).toBe(2);

            const html = await (await page.request.get(
                '/pos/offline_imports?q=' + encodeURIComponent(String(queued[0].offline_ref))
            )).text();
            expect(html).toContain(String(queued[0].offline_ref));
            const match = html.match(/\/pos\/view_invoice\?id=(\d+)/);
            orderId = match ? Number(match[1]) : 0;
        } finally {
            await page.unroute('**/api/pos/sale').catch(() => {});
            await cleanup(page, f, orderId ? [orderId] : []);
        }
    });

});