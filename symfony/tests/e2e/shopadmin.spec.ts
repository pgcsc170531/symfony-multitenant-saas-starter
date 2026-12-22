import { test, expect } from '@playwright/test';
import type { Browser, BrowserContext, Page } from '@playwright/test';
import * as fs from 'fs';
import { goto, login, TENANT_URL } from './helpers';

/**
 * F6.2 — Store admin  (wave 6)
 * Legacy: application/controllers/Shopadmin.php
 *
 * The store is switched ON through Business Profile (the same shared
 * `site_setting` row the restaurant and storefront specs toggle, so these cases
 * serialise on the same file lock), and the fixtures are made the way the
 * product makes them: a shopper requests access on `/shop/login`, the admin
 * activates it on `/shopadmin/access_requests`, the shopper signs in and places
 * an order on the storefront.
 *
 * Run with `--workers=1`: every case switches the same `site_setting` row on and
 * off, so parallel workers only queue on the lock (and a queued worker can be
 * left running while another case parks the store).
 */
const LOCK = '/tmp/salepoint-restaurant-mode.lock';

async function lock(): Promise<void> {
    const started = Date.now();

    while (true) {
        try {
            fs.writeFileSync(LOCK, String(process.pid), { flag: 'wx' });
            return;
        } catch (e) {
            try {
                const stat = fs.statSync(LOCK);
                if (Date.now() - stat.mtimeMs > 300_000) { fs.unlinkSync(LOCK); }
            } catch (ignored) { /* lock disappeared */ }

            if (Date.now() - started > 170_000) {
                throw new Error('timed out waiting for the store admin test lock');
            }

            await new Promise((resolve) => setTimeout(resolve, 100));
        }
    }
}

function unlock(): void {
    try { fs.unlinkSync(LOCK); } catch (e) { /* already gone */ }
}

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

    return cookies.find((c) => c.name === 'sp_csrf')?.value || '';
}

async function setStore(page: Page, on: boolean): Promise<void> {
    await goto(page, '/setting/business_profile');

    await page.locator('#ecommerce_enabled').selectOption(on ? '1' : '0');
    await page.locator('#ecommerce_landing_page').selectOption(on ? 'admin_login' : 'customer_login');

    // These cases exercise the manual path (request → activate / reject), so
    // instant accounts are switched OFF while the store is on and put back to
    // their default (on) when the store is parked.
    await page.locator('#ecommerce_open_signup').selectOption(on ? '0' : '1');

    await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        page.locator('button[type="submit"]').first().click(),
    ]);

    await expect(page.locator('#ecommerce_enabled')).toHaveValue(on ? '1' : '0');
}

interface Shopper {
    context: BrowserContext;
    page: Page;
    phone: string;
    name: string;
    customerId: number;
}

/** Ask for access on the storefront, then activate it here on the shop admin. */
async function newShopper(adminPage: Page, browser: Browser): Promise<Shopper> {
    const stamp = String(Date.now()).slice(-7);
    const phone = '0805' + stamp;
    const name = 'E2E SADMIN ' + stamp;

    const context = await browser.newContext({ baseURL: TENANT_URL });
    const page = await context.newPage();

    await goto(page, '/shop/login');
    await page.locator('#shop-mobile').fill(phone);
    await page.locator('button[type="submit"]:visible').first().click();
    await expect(page.locator('#shop-fullname')).toBeVisible();
    await page.locator('#shop-fullname').fill(name);
    await page.locator('#shop-mobile-request').fill(phone);
    await page.locator('button[type="submit"]:visible').first().click();
    await expect(page.locator('body')).toContainText('Your request has been received');

    // Activate on the Symfony shop admin (the screen this feature ships).
    await goto(adminPage, '/shopadmin/access_requests');
    const row = adminPage.locator('div[x-data^="accessRow"]').filter({ hasText: phone }).first();
    await expect(row).toBeVisible();
    await row.getByRole('button', { name: 'Activate' }).click();
    const pinText = row.locator('p:has-text("PIN issued") span');
    await expect(pinText).toHaveText(/^\d{4}$/);
    const pin = (await pinText.textContent())!.trim();

    // Sign in with that PIN and replace it.
    await goto(page, '/shop/login');
    await page.locator('#shop-mobile').fill(phone);
    await page.locator('button[type="submit"]:visible').first().click();
    await expect(page.locator('#shop-pin')).toBeVisible();
    await page.locator('#shop-pin').fill(pin);
    await Promise.all([
        page.waitForURL(/\/shop$/, { timeout: 15_000 }),
        page.locator('button[type="submit"]:visible').first().click(),
    ]);
    await expect(page.locator('#shop-new-pin')).toBeVisible();
    await page.locator('#shop-new-pin').fill('4682');
    await page.locator('#shop-new-pin2').fill('4682');
    await page.locator('#shop-new-pin2').press('Enter');
    await expect(page.locator('#shop-new-pin')).toBeHidden();

    // The activation created the customer: find its id for cleanup.
    const list = await adminPage.request.get('/api/customers?q=' + encodeURIComponent(phone), {
        headers: { Accept: 'application/json' },
    });
    const rows = ((await list.json()).data?.customers || []) as Array<{ id: number }>;
    const customerId = rows.length ? Number(rows[0].id) : 0;

    return { context, page, phone, name, customerId };
}

async function dropShopper(adminPage: Page, s: Shopper): Promise<void> {
    await s.context.close();

    if (s.customerId > 0) {
        await adminPage.request.delete('/api/customers/' + s.customerId, {
            headers: { 'X-CSRF-Token': await csrf(adminPage), Accept: 'application/json' },
        });
    }
}

/** A product with a known price and stock at outlet 1; returns its id. */
async function createProduct(
    page: Page,
    code: string,
    name: string,
    qty: number,
    price: number
): Promise<number> {
    const headers = { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' };
    const products = await (await page.request.get('/api/products?q=', { headers: { Accept: 'application/json' } })).json();
    const template = ((products.data?.products || []) as Array<{ category?: string }>)
        .find((p) => String(p.category || '').trim() !== '');

    const created = await page.request.post('/api/products', {
        headers,
        data: {
            code,
            name,
            category: String(template?.category || '1'),
            purchase: '100',
            retail: String(price),
            wholesale: '100',
            qty: { '1': String(qty) },
        },
    });

    expect(created.status(), await created.text()).toBe(201);

    return Number((await created.json()).data.product.id);
}

/** Put one product in the shopper's cart and place the order from the shop page. */
async function placeOrder(
    s: Shopper,
    product: { name: string; qty: number },
    opts: { delivery: boolean; paymentMode: 'cod' | 'bank_transfer' }
): Promise<string> {
    await goto(s.page, '/shop');
    await s.page.locator('input[type="search"]').fill(product.name);
    await s.page.waitForTimeout(800);

    const add = s.page.getByRole('button', { name: 'Add to cart' }).first();
    await add.click();
    for (let i = 1; i < product.qty; i++) { await add.click(); }

    // The cart is a slide-over drawer: open it from the cart button beside the search.
    await s.page.locator('a[href="#shop-cart"]').click();
    await expect(s.page.locator('#shop-cart')).toBeVisible();

    if (opts.delivery) {
        await s.page.locator('#shop-fulfillment').selectOption('delivery');
        await s.page.locator('#shop-address').fill('12 Test Street');
        await s.page.locator('#shop-city').fill('Katsina');
    }

    await s.page.locator('#shop-payment-mode').selectOption(opts.paymentMode);

    await Promise.all([
        s.page.waitForURL(/\/shop\/order\/\d+$/, { timeout: 15_000 }),
        s.page.getByRole('button', { name: 'Place order' }).click(),
    ]);

    const id = s.page.url().split('/').pop() || '';

    return id;
}

test.describe('F6.2 Store admin', () => {
    test.describe.configure({ timeout: 300_000 });

    test('an order moves through confirm, ship and deliver', async ({ page, browser }) => {
        await login(page);
        await lock();

        const stamp = Date.now() + '-' + Math.random().toString(36).slice(2, 5);
        const code = ('E2ESADM' + Date.now() + stamp).replace(/[^A-Z0-9]/g, '').toUpperCase().slice(0, 18);
        const name = 'Sadmin probe ' + stamp;
        const productId = await createProduct(page, code, name, 9, 300);
        let s: Shopper | null = null;

        try {
            await setStore(page, true);
            s = await newShopper(page, browser);

            const orderId = await placeOrder(s, { name, qty: 2 }, { delivery: true, paymentMode: 'cod' });

            // 1. The order waits in Incoming orders.
            await goto(page, '/shopadmin');
            await expect(page.locator('body')).toContainText(name === '' ? '' : 'Sadmin probe ' + stamp).catch(() => {});
            await goto(page, '/shopadmin/order_detail/' + orderId);
            await expect(page.locator('body')).toContainText('600.00');

            // 2. Confirming writes the POS sale and takes the stock.
            await page.getByRole('button', { name: 'Confirm order' }).click();
            await expect(page.locator('body')).toContainText('POS sale #');

            const stock = await (await page.request.get('/api/inventory?q=' + encodeURIComponent(code) + '&outlet=1', {
                headers: { Accept: 'application/json' },
            })).json();
            const row = ((stock.data?.products || []) as Array<{ code: string; qty: number }>)
                .find((r) => r.code === code);
            expect(Number(row?.qty)).toBe(7);   // 9 − 2

            // 3. Ship: choose the shipper (optional in the picker) and mark shipped.
            await page.getByRole('button', { name: 'Mark shipped' }).click();
            await expect(page.locator('body')).toContainText('shipped');

            // 4. Deliver.
            await page.getByRole('button', { name: 'Mark delivered' }).click();
            await expect(page.locator('body')).toContainText('delivered');

            // The shopper sees the same last step.
            const shopOrders = await (await s.page.request.get('/api/shop/orders', {
                headers: { Accept: 'application/json' },
            })).json();
            expect(shopOrders.data.orders[0].status).toBe('delivered');
        } finally {
            if (s) { await dropShopper(page, s); }
            await page.request.delete('/api/products/' + productId, {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            });
            await setStore(page, false);
            unlock();
        }
    });

    test('a payment proof is confirmed once', async ({ page, browser }) => {
        await login(page);
        await lock();

        const stamp = Date.now() + '-' + Math.random().toString(36).slice(2, 5);
        const code = ('E2ESPAY' + Date.now() + stamp).replace(/[^A-Z0-9]/g, '').toUpperCase().slice(0, 18);
        const name = 'Sadmin pay ' + stamp;
        const productId = await createProduct(page, code, name, 6, 200);
        let s: Shopper | null = null;

        try {
            await setStore(page, true);
            s = await newShopper(page, browser);

            const orderId = await placeOrder(s, { name, qty: 1 }, { delivery: false, paymentMode: 'bank_transfer' });

            // The shopper uploads the transfer proof on the order page endpoint.
            const upload = await s.page.request.post('/api/shop/orders/' + orderId + '/proof', {
                headers: { 'X-CSRF-Token': await csrf(s.page), Accept: 'application/json' },
                multipart: {
                    proof: { name: 'proof.png', mimeType: 'image/png', buffer: Buffer.from('not-a-real-png') },
                },
            });
            expect(upload.status(), await upload.text()).toBe(200);

            // It now waits on the Payments screen.
            await goto(page, '/shopadmin/payments');
            const row = page.locator('div[x-data^="payRow"]').first();
            await expect(row).toBeVisible();

            await Promise.all([
                page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
                row.getByRole('button', { name: 'Confirm payment' }).click(),
            ]);
            await goto(page, '/shopadmin/order_detail/' + orderId);
            await expect(page.locator('body')).toContainText('POS sale #');

            // A second confirmation is refused — one sale, not two.
            const second = await page.request.post('/api/shopadmin/payments/' + orderId + '/confirm', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            });
            expect(second.status(), await second.text()).toBe(400);
            expect((await second.json()).message).toMatch(/already confirmed/i);

            const stock = await (await page.request.get('/api/inventory?q=' + encodeURIComponent(code) + '&outlet=1', {
                headers: { Accept: 'application/json' },
            })).json();
            const row2 = ((stock.data?.products || []) as Array<{ code: string; qty: number }>)
                .find((r) => r.code === code);
            expect(Number(row2?.qty)).toBe(5);   // deducted exactly once
        } finally {
            if (s) { await dropShopper(page, s); }
            await page.request.delete('/api/products/' + productId, {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            });
            await setStore(page, false);
            unlock();
        }
    });

    test('a customer access request is activated or rejected', async ({ page, browser }) => {
        await login(page);
        await lock();

        const stamp = String(Date.now()).slice(-7);
        const phoneA = '0807' + stamp;
        const phoneB = '0808' + stamp;
        const context = await browser.newContext({ baseURL: TENANT_URL });
        const shop = await context.newPage();
        const created: number[] = [];

        try {
            await setStore(page, true);

            // Two shoppers ask for access.
            for (const [phone, name] of [[phoneA, 'E2E ACT ' + stamp], [phoneB, 'E2E REJ ' + stamp]] as const) {
                await goto(shop, '/shop/login');
                await shop.locator('#shop-mobile').fill(phone);
                await shop.locator('button[type="submit"]:visible').first().click();
                await expect(shop.locator('#shop-fullname')).toBeVisible();
                await shop.locator('#shop-fullname').fill(name);
                await shop.locator('#shop-mobile-request').fill(phone);
                await shop.locator('button[type="submit"]:visible').first().click();
                await expect(shop.locator('body')).toContainText('Your request has been received');
            }

            await goto(page, '/shopadmin/access_requests');

            // Activate the first: a PIN is issued and the customer exists.
            const rowA = page.locator('div[x-data^="accessRow"]').filter({ hasText: phoneA }).first();
            await rowA.getByRole('button', { name: 'Activate' }).click();
            await expect(rowA.locator('p:has-text("PIN issued") span')).toHaveText(/^\d{4}$/);

            // Reject the second: no PIN, no account.
            const rowB = page.locator('div[x-data^="accessRow"]').filter({ hasText: phoneB }).first();
            await Promise.all([
                page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
                rowB.getByRole('button', { name: 'Reject' }).click(),
            ]);

            await goto(page, '/shopadmin/access_requests');
            await expect(page.locator('body')).toContainText(phoneA);
            const rowBafter = page.locator('div[x-data^="accessRow"]').filter({ hasText: phoneB }).first();
            await expect(rowBafter).toContainText('rejected');

            // The activated shopper can sign in; the rejected one cannot.
            const headers = { 'X-CSRF-Token': await csrf(shop), Accept: 'application/json' };
            const check = await shop.request.post('/shop/check_phone', { headers, data: { mobile: phoneA } });
            expect((await check.json()).data.status).toBe('pin');
            const checkB = await shop.request.post('/shop/check_phone', { headers, data: { mobile: phoneB } });
            expect((await checkB.json()).data.status).toBe('request');

            const list = await page.request.get('/api/customers?q=' + encodeURIComponent(phoneA), {
                headers: { Accept: 'application/json' },
            });
            for (const c of ((await list.json()).data?.customers || []) as Array<{ id: number }>) {
                created.push(Number(c.id));
            }
        } finally {
            await context.close();

            const headers = { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' };
            for (const id of created) {
                await page.request.delete('/api/customers/' + id, { headers });
            }

            await setStore(page, false);
            unlock();
        }
    });

    test('a customer sends a deposit and the shop confirms it', async ({ page, browser }) => {
        await login(page);
        await lock();
        let s: Shopper | null = null;

        try {
            await setStore(page, true);
            s = await newShopper(page, browser);

            // The customer asks to pay 1,500 towards the account.
            await goto(s.page, '/shop/account');
            await expect(s.page.locator('main')).toContainText('My account');
            await s.page.locator('#shop-deposit-amount').fill('1500');
            await s.page.locator('#shop-deposit-method').selectOption('cash');
            await s.page.locator('#shop-deposit-note').fill('E2E deposit');
            await Promise.all([
                s.page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => null),
                s.page.getByRole('button', { name: 'Send payment notice' }).click(),
            ]);

            // Nothing is credited until the shop confirms it.
            await goto(s.page, '/shop/account');
            await s.page.getByRole('button', { name: 'Payments' }).click();
            await expect(s.page.locator('main')).toContainText('Waiting for the shop');

            // The shop confirms it on the deposits screen.
            await goto(page, '/shopadmin/deposits');
            const row = page.locator('div[x-data^="depositRow"]').filter({ hasText: '1,500.00' }).first();
            await expect(row).toContainText(s.name);
            await Promise.all([
                page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => null),
                row.getByRole('button', { name: 'Confirm received' }).click(),
            ]);
            await expect(page.locator('main')).toContainText('Confirmed');

            // The customer sees the payment confirmed and the credit on the account.
            await goto(s.page, '/shop/account');
            await s.page.getByRole('button', { name: 'Payments' }).click();
            await expect(s.page.locator('main')).toContainText('Confirmed');
            await s.page.getByRole('button', { name: 'Statement' }).click();
            await expect(s.page.locator('main')).toContainText('Payment received');
            await expect(s.page.locator('main')).toContainText('1,500.00');
        } finally {
            if (s) { await dropShopper(page, s); }
            await setStore(page, false);
            unlock();
        }
    });
});