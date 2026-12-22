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
 * A shopper's access is granted the way the product grants it: the customer
 * requests it on the storefront, the shop activates the request and issues a
 * PIN, and the customer signs in with that PIN. Until F6.2 moves the shop admin,
 * that activation screen is still CI3's on :8090 — same database, same session
 * cookie (cookies are host-scoped, not port-scoped).
 */
const LOCK = '/tmp/salepoint-restaurant-mode.lock';
const LEGACY_URL = (process.env.E2E_LEGACY_URL || 'http://demo.localhost:8090').replace(/\/$/, '');

async function lock(): Promise<void> {
    const started = Date.now();

    while (true) {
        try {
            fs.writeFileSync(LOCK, String(process.pid), { flag: 'wx' });
            return;
        } catch (e) {
            try {
                const stat = fs.statSync(LOCK);
                if (Date.now() - stat.mtimeMs > 120_000) { fs.unlinkSync(LOCK); }
            } catch (ignored) { /* lock disappeared */ }

            if (Date.now() - started > 110_000) {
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
 * A signed-in shopper, created the way a real customer is: request access on
 * the storefront, the shop activates it and issues a PIN, then the customer
 * signs in with that PIN (and must replace it before continuing).
 */
async function shopper(adminPage: Page, browser: Browser): Promise<Shopper> {
    const stamp = String(Date.now()).slice(-7);
    const phone = '0803' + stamp;
    const name = 'E2E SHOP ' + stamp;

    const context = await browser.newContext({ baseURL: TENANT_URL });
    const page = await context.newPage();

    // 1. The customer asks for access from the storefront.
    await goto(page, '/shop/login');
    await page.locator('#shop-mobile').fill(phone);
    await page.locator('button[type="submit"]:visible').first().click();

    await expect(page.locator('#shop-fullname')).toBeVisible();
    await page.locator('#shop-fullname').fill(name);
    await page.locator('#shop-mobile-request').fill(phone);
    await page.locator('button[type="submit"]:visible').first().click();
    await expect(page.locator('body')).toContainText('Your request has been received');

    // 2. The shop activates it (still CI3's screen until F6.2) and gets the PIN.
    await adminPage.goto(LEGACY_URL + '/shopadmin/access_requests', { waitUntil: 'domcontentloaded' });
    const row = adminPage.locator('div[x-data^="accessRow"]').filter({ hasText: phone }).first();
    await expect(row).toBeVisible();
    await row.getByRole('button', { name: 'Activate' }).click();
    const pinText = row.locator('p:has-text("PIN issued") span');
    await expect(pinText).toHaveText(/^\d{4}$/);
    const pin = (await pinText.textContent())!.trim();

    // 3. The customer signs in with that PIN.
    await goto(page, '/shop/login');
    await page.locator('#shop-mobile').fill(phone);
    await page.locator('button[type="submit"]:visible').first().click();
    await expect(page.locator('#shop-pin')).toBeVisible();
    await page.locator('#shop-pin').fill(pin);
    await Promise.all([
        page.waitForURL(/\/shop$/, { timeout: 15_000 }),
        page.locator('button[type="submit"]:visible').first().click(),
    ]);

    await expect(page.locator('body')).toContainText(name);

    return { context, page, phone, pin, name };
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
    test.describe.configure({ timeout: 180_000 });

    test('a customer signs in with phone and PIN', async ({ page, browser }) => {
        await login(page);
        await lock();
        let s: Shopper | null = null;

        try {
            await setStore(page, true);
            s = await shopper(page, browser);

            // Signed in: the name is on the shop, and the temporary PIN must be
            // replaced before the shopper can continue.
            await expect(s.page.locator('body')).toContainText(s.name);
            await expect(s.page.locator('#shop-new-pin')).toBeVisible();

            await s.page.locator('#shop-new-pin').fill('2468');
            await s.page.locator('#shop-new-pin2').fill('2468');
            await s.page.locator('#shop-new-pin2').press('Enter');
            await expect(s.page.locator('#shop-new-pin')).toBeHidden();

            // The NEW PIN works.
            await goto(s.page, '/shop/logout');
            await goto(s.page, '/shop/login');
            await s.page.locator('#shop-mobile').fill(s.phone);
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

            // Close the "set a new PIN" modal so the shop is usable.
            await s.page.locator('#shop-new-pin').fill('1357');
            await s.page.locator('#shop-new-pin2').fill('1357');
            await s.page.locator('#shop-new-pin2').press('Enter');
            await expect(s.page.locator('#shop-new-pin')).toBeHidden();

            await s.page.locator('input[type="search"]').fill(name);
            await s.page.waitForTimeout(800);

            const add = s.page.getByRole('button', { name: 'Add to cart' }).first();
            await add.click();
            await add.click();   // 2 × 250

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
        } finally {
            if (s) { await dropShopper(page, s); }
            await page.request.delete('/api/products/' + productId, { headers });
            await setStore(page, false);
            unlock();
        }
    });
});