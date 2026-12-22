import { test, expect } from '@playwright/test';
import type { Browser, BrowserContext, Page } from '@playwright/test';
import * as fs from 'fs';
import { goto, login, TENANT_URL } from './helpers';

/**
 * F6.1 — Customer storefront  (wave 6)
 * Legacy: application/controllers/Shop.php
 *
 * The store is switched ON through Business Profile (`ecommerce_enabled`) — the
 * same shared `site_setting` row the restaurant spec toggles, so these cases
 * serialise on the same file lock and put the shop back as they found it.
 *
 * A shopper's access is granted the way the product grants it now (F6.1
 * friction batch): the customer types their phone and name on the storefront,
 * the account is ACTIVE on the spot and a 4-digit PIN is issued for the other
 * devices. No admin approval step is needed while `ecommerce_open_signup` is
 * on — the request/approve path is covered in `shopadmin.spec.ts` with the
 * switch turned off.
 *
 * Run with `--workers=1`: every case switches the same `site_setting` row on and
 * off, so parallel workers only queue on the lock.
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

            if (Date.now() - started > 240_000) {
                throw new Error('timed out waiting for the shop test lock');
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

/** Enable/disable the store, and park the landing page so /auth stays the admin door. */
async function setStore(page: Page, on: boolean): Promise<void> {
    await goto(page, '/setting/business_profile');

    await page.locator('#ecommerce_enabled').selectOption(on ? '1' : '0');
    await page.locator('#ecommerce_landing_page').selectOption(on ? 'admin_login' : 'customer_login');

    // Instant accounts are the storefront's default: these cases sign a new
    // customer up with phone + name and never wait for the shop.
    await page.locator('#ecommerce_open_signup').selectOption('1');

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
    pin: string;
    name: string;
}

/**
 * A signed-in shopper, created the way a real customer is: phone → name → the
 * account is live immediately, the storefront shows the issued PIN once and the
 * “set your own PIN” prompt is open (it can be put off, never blocks an order).
 */
async function shopper(adminPage: Page, browser: Browser): Promise<Shopper> {
    const stamp = String(Date.now()).slice(-7);
    const phone = '0803' + stamp;
    const name = 'E2E SHOP ' + stamp;

    const context = await browser.newContext({ baseURL: TENANT_URL });
    const page = await context.newPage();

    await goto(page, '/shop/login');
    await page.locator('#shop-mobile').fill(phone);
    await page.locator('button[type="submit"]:visible').first().click();

    // A brand-new number: one field (the name) stands between them and an order.
    await expect(page.locator('#shop-fullname-new')).toBeVisible();
    await page.locator('#shop-fullname-new').fill(name);
    await Promise.all([
        page.waitForURL(/\/shop\?joined=1/, { timeout: 15_000 }),
        page.locator('button[type="submit"]:visible').first().click(),
    ]);

    await expect(page.locator('body')).toContainText(name);

    // The issued PIN is shown once, on the “account ready” notice.
    const banner = page.locator('main').getByText(/Your PIN is/).first();
    await expect(banner).toBeVisible();
    const m = (await banner.textContent())!.match(/(\d{4})/);
    const pin = m ? m[1] : '';
    expect(pin).toMatch(/^\d{4}$/);

    await adminPage.bringToFront();

    return { context, page, phone, pin, name };
}

/** Put off the “set your own PIN” prompt — it must never stand before an order. */
async function laterPin(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Not now' }).click();
    await expect(page.locator('#shop-new-pin')).toBeHidden();
}

/** Remove the customer the activation created, so the demo list stays clean. */
async function dropShopper(adminPage: Page, s: Shopper): Promise<void> {
    await s.context.close();

    const list = await adminPage.request.get('/api/customers?q=' + encodeURIComponent(s.phone), {
        headers: { Accept: 'application/json' },
    });

    if (!list.ok()) {
        return;
    }

    const rows = ((await list.json()).data?.customers || []) as Array<{ id: number; mobile?: string }>;

    for (const row of rows) {
        if (String(row.mobile || '').endsWith(s.phone.slice(-10))) {
            await adminPage.request.delete('/api/customers/' + row.id, {
                headers: { 'X-CSRF-Token': await csrf(adminPage), Accept: 'application/json' },
            });
        }
    }
}

/** A product with a known price and stock at outlet 1; returns its id. */
async function createProduct(
    page: Page,
    headers: Record<string, string>,
    code: string,
    name: string,
    category: string | undefined,
    qty: number,
    price: number
): Promise<number> {
    const created = await page.request.post('/api/products', {
        headers,
        data: {
            code,
            name,
            category: String(category || '1'),
            purchase: '100',
            retail: String(price),
            wholesale: '100',
            qty: { '1': String(qty) },
        },
    });

    expect(created.status(), await created.text()).toBe(201);

    return Number((await created.json()).data.product.id);
}

test.describe('F6.1 Customer storefront', () => {
    // The three cases serialise on the shared profile row (the lock), so a
    // worker may wait for the one ahead of it before it starts its own work.
    test.describe.configure({ timeout: 300_000 });

    test('a new customer creates their account and signs in with their PIN', async ({ page, browser }) => {
        await login(page);
        await lock();
        let s: Shopper | null = null;

        try {
            await setStore(page, true);
            s = await shopper(page, browser);

            // Signed in on the spot: the name is on the shop, and the issued PIN
            // is offered as a replacement (which may be put off, never forced).
            await expect(s.page.locator('body')).toContainText(s.name);
            await expect(s.page.locator('#shop-new-pin')).toBeVisible();

            await s.page.locator('#shop-new-pin').fill('2468');
            await s.page.locator('#shop-new-pin2').fill('2468');
            await s.page.locator('#shop-new-pin2').press('Enter');
            await expect(s.page.locator('#shop-new-pin')).toBeHidden();

            // The device was remembered: after a sign-out the customer is asked
            // for the phone only, and the NEW PIN signs them back in.
            await goto(s.page, '/shop/logout');
            await goto(s.page, '/shop/login');
            await expect(s.page.locator('#shop-mobile')).toHaveValue(s.phone);
            await s.page.locator('button[type="submit"]:visible').first().click();
            await s.page.locator('#shop-pin').fill('2468');
            await Promise.all([
                s.page.waitForURL(/\/shop$/, { timeout: 15_000 }),
                s.page.locator('button[type="submit"]:visible').first().click(),
            ]);
            await expect(s.page.locator('body')).toContainText(s.name);
        } finally {
            if (s) { await dropShopper(page, s); }
            await setStore(page, false);
            unlock();
        }
    });

    test('the catalog hides out-of-stock products', async ({ page, browser }) => {
        await login(page);
        await lock();

        const stamp = Date.now() + '-' + Math.random().toString(36).slice(2, 5);
        const headers = { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' };
        const products = await (await page.request.get('/api/products?q=', { headers: { Accept: 'application/json' } })).json();
        const template = ((products.data?.products || []) as Array<{ category?: string }>)
            .find((p) => String(p.category || '').trim() !== '');

        const inCode = ('E2ESHOPA' + Date.now() + stamp).replace(/[^A-Z0-9]/g, '').toUpperCase().slice(0, 18);
        const outCode = ('E2ESHOPB' + Date.now() + stamp).replace(/[^A-Z0-9]/g, '').toUpperCase().slice(0, 18);
        const inName = 'Shop probe in ' + stamp;
        const outName = 'Shop probe out ' + stamp;
        const inId = await createProduct(page, headers, inCode, inName, template?.category, 12, 120);
        const outId = await createProduct(page, headers, outCode, outName, template?.category, 0, 120);

        try {
            await setStore(page, true);

            const catalogue = await (await page.request.get('/api/shop/catalog?search=' + encodeURIComponent(stamp), {
                headers: { Accept: 'application/json' },
            })).json();
            const items = (catalogue.data?.items || []) as Array<{ code: string; availability: string }>;

            expect(items.find((i) => i.code === inCode)?.availability).toBe('available');
            expect(items.find((i) => i.code === outCode)?.availability).toBe('out_of_stock');

            // On the page the out-of-stock tile is still listed (the shop does
            // carry it) but its Add-to-cart is DISABLED, so it cannot be sold.
            const shopContext = await browser.newContext({ baseURL: TENANT_URL });
            const shop = await shopContext.newPage();

            try {
                await goto(shop, '/shop');
                await shop.locator('input[type="search"]').fill(stamp);
                await shop.waitForTimeout(800);   // the field debounces 400 ms

                const outTile = shop.locator('div.rounded-xl', { hasText: outName }).first();
                const inTile = shop.locator('div.rounded-xl', { hasText: inName }).first();
                await expect(outTile).toContainText('Out of Stock');
                await expect(outTile.getByRole('button', { name: 'Add to cart' })).toBeDisabled();
                await expect(inTile.getByRole('button', { name: 'Add to cart' })).toBeEnabled();
            } finally {
                await shopContext.close();
            }
        } finally {
            await page.request.delete('/api/products/' + inId, { headers });
            await page.request.delete('/api/products/' + outId, { headers });
            await setStore(page, false);
            unlock();
        }
    });

    test('an order stores the same totals as the till', async ({ page, browser }) => {
        await login(page);
        await lock();

        const stamp = Date.now() + '-' + Math.random().toString(36).slice(2, 5);
        const headers = { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' };
        const products = await (await page.request.get('/api/products?q=', { headers: { Accept: 'application/json' } })).json();
        const template = ((products.data?.products || []) as Array<{ category?: string }>)
            .find((p) => String(p.category || '').trim() !== '');
        const code = ('E2ESHOPC' + Date.now() + stamp).replace(/[^A-Z0-9]/g, '').toUpperCase().slice(0, 18);
        const name = 'Shop probe order ' + stamp;
        const price = 250;
        const productId = await createProduct(page, headers, code, name, template?.category, 6, price);
        let s: Shopper | null = null;

        try {
            await setStore(page, true);
            s = await shopper(page, browser);

            // Put the “set a new PIN” prompt off for now — it must not stand
            // between the customer and an order.
            await laterPin(s.page);

            await s.page.locator('input[type="search"]').fill(name);
            await s.page.waitForTimeout(800);

            const add = s.page.getByRole('button', { name: 'Add to cart' }).first();
            await add.click();
            await add.click();   // 2 × 250

            // The cart is a slide-over drawer: open it from the cart button beside the search.
            await s.page.locator('a[href="#shop-cart"]').click();
            await expect(s.page.locator('#shop-cart')).toBeVisible();

            await s.page.locator('#shop-payment-mode').selectOption('cod');
            await Promise.all([
                s.page.waitForURL(/\/shop\/order\/\d+$/, { timeout: 15_000 }),
                s.page.getByRole('button', { name: 'Place order' }).click(),
            ]);

            // Order page: 2 × 250 = 500, no delivery fee on a pickup.
            await expect(s.page.locator('body')).toContainText(name);
            await expect(s.page.locator('body')).toContainText('500.00');

            // The stored figures equal what the till would have charged.
            const orders = await (await s.page.request.get('/api/shop/orders', {
                headers: { Accept: 'application/json' },
            })).json();
            const order = (orders.data.orders || [])[0] as Record<string, string>;

            expect(order.order_number).toMatch(/^SO-\d{8}-\d{4}$/);
            expect(Number(order.subtotal)).toBe(price * 2);
            expect(Number(order.delivery_fee)).toBe(0);
            expect(Number(order.grandtotal)).toBe(price * 2);
            expect(order.payment_mode).toBe('cod');
            expect(order.fulfillment).toBe('pickup');
            expect(order.status).toBe('pending');

            // The order page is live: the poller already knows this order.
            const state = await (await s.page.request.get('/shop/order_state_json?id=' + order.id, {
                headers: { Accept: 'application/json' },
            })).json();
            expect(state.data.orders[0].status).toBe('pending');
            expect(Number(state.data.orders[0].track_current)).toBe(1);
        } finally {
            if (s) { await dropShopper(page, s); }
            await page.request.delete('/api/products/' + productId, { headers });
            await setStore(page, false);
            unlock();
        }
    });

    test('the shop installs as an app and its order page is live', async ({ page, browser }) => {
        await login(page);
        await lock();
        let s: Shopper | null = null;

        try {
            await setStore(page, true);
            s = await shopper(page, browser);
            await laterPin(s.page);

            // The manifest is the shop's own: named after the business, scoped to /shop.
            const manifest = await (await s.page.request.get('/shop/manifest.webmanifest', {
                headers: { Accept: 'application/manifest+json' },
            })).json();
            expect(manifest.scope).toBe('/shop');
            expect(manifest.display).toBe('standalone');
            expect(String(manifest.name)).not.toBe('');
            expect(manifest.icons.some((i: { sizes: string }) => i.sizes === '512x512')).toBe(true);

            // The page links it and the worker takes the /shop scope.
            await expect(s.page.locator('link[rel="manifest"]')).toHaveAttribute('href', '/shop/manifest.webmanifest');
            const sw = await s.page.evaluate(async () => {
                const reg = await navigator.serviceWorker.getRegistration('/shop');

                return reg ? { scope: reg.scope, state: (reg.active || reg.installing || reg.waiting)?.state || '' } : null;
            });
            expect(sw, 'a service worker is registered for /shop').not.toBeNull();
            expect(sw!.scope).toContain('/shop');

            // The worker answers and its offline shell renders.
            const worker = await s.page.request.get('/shop/sw.js');
            expect(worker.status()).toBe(200);
            expect(await worker.text()).toContain('showNotification');
            const offline = await s.page.request.get('/shop/offline');
            expect(offline.status()).toBe(200);
            expect(await offline.text()).toContain('offline');
        } finally {
            if (s) { await dropShopper(page, s); }
            await setStore(page, false);
            unlock();
        }
    });

    test('a customer searches the statement by date range and downloads it', async ({ page, browser }) => {
        await login(page);
        await lock();
        let s: Shopper | null = null;

        try {
            await setStore(page, true);
            s = await shopper(page, browser);
            await laterPin(s.page);

            // The shop takes a payment on the account (the receive-payment desk),
            // so the statement has a credit to show.
            const list = await page.request.get('/api/customers?q=' + encodeURIComponent(s.phone), {
                headers: { Accept: 'application/json' },
            });
            const rows = ((await list.json()).data?.customers || []) as Array<{ id: number; mobile?: string }>;
            const mine = rows.find((r) => String(r.mobile || '').endsWith(s.phone.slice(-10)));
            expect(mine, 'the new customer is on the books').toBeTruthy();

            const paid = await page.request.post('/api/ledger/payments', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                data: { customer_id: mine!.id, amount: '500' },
            });
            expect(paid.status(), await paid.text()).toBe(200);

            const today = new Date().toISOString().slice(0, 10);
            const account = s.page;

            // The account's statement tab links to the statement and to its download.
            await goto(account, '/shop/account');
            await account.locator('main div.overflow-x-auto button', { hasText: 'Statement' }).click();
            await expect(account.locator('a[href="/shop/statement"]')).toBeVisible();
            await expect(account.locator('a[href="/shop/statement.csv"]')).toBeVisible();

            await goto(account, '/shop/statement');

            // Opening 0, the payment −500, closing in credit — the running balance
            // is what tells the customer their payment came off the account.
            await expect(account.locator('main')).toContainText('Payment received');
            await expect(account.locator('main')).toContainText('500.00');
            await expect(account.locator('main header')).toContainText('All time');

            // A range with nothing in it says so, and keeps the balance it opened at.
            await goto(account, '/shop/statement?from=2000-01-01&to=2000-01-31');
            await expect(account.locator('main')).toContainText('No movements in this period.');
            await expect(account.locator('main header')).toContainText('2000-01-01 → 2000-01-31');

            // Narrowing to today keeps the movement.
            await goto(account, '/shop/statement?from=' + today + '&to=' + today);
            await expect(account.locator('main')).toContainText('Payment received');

            // …and the download carries the same range and the same columns.
            const csv = await account.evaluate(async (day) => {
                const res = await fetch('/shop/statement.csv?from=' + day + '&to=' + day, { credentials: 'same-origin' });

                return {
                    type: res.headers.get('content-type') || '',
                    disposition: res.headers.get('content-disposition') || '',
                    body: await res.text(),
                };
            }, today);

            expect(csv.type).toContain('text/csv');
            expect(csv.disposition).toContain('attachment; filename="statement-');
            expect(csv.body).toContain('Date,Description,Debit,Credit,Balance');
            expect(csv.body).toContain('Payment received');
            expect(csv.body).toContain('500.00');
        } finally {
            if (s) { await dropShopper(page, s); }
            await setStore(page, false);
            unlock();
        }
    });
});