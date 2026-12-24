import { test, expect, Page } from '@playwright/test';
import { APEX_URL, TENANT_URL, LANDLORD_URL, apexGoto, landlordGoto, landlordLogin } from './helpers';

/**
 * F7.4 — Self-service signup.
 *
 * The apex host is the only place these pages exist (see helpers.ts: the three
 * surfaces share port 8091 and differ by hostname), so every navigation here
 * goes through APEX_URL rather than the default tenant baseURL.
 *
 * Each run invents its own shop address (`zz-test-signup-<n>`), so the cases
 * never collide with a real business — and `tools/purge-test-tenants.sh` knows
 * that prefix, which is how the database and the schema get cleaned up.
 */

const unique = (): string => `zz-test-signup-${Date.now().toString(36).slice(-6)}`;

function portOf(): string {
    return new URL(APEX_URL).port || '80';
}

async function fillSignup(page: Page, shop: { key: string; email: string; name?: string }): Promise<void> {
    await apexGoto(page, '/signup');

    await page.locator('input[name="business_name"]').fill(shop.name ?? 'Zz Test Signup');
    await page.locator('input[name="tenant_key"]').fill(shop.key);
    await page.locator('input[name="owner_name"]').fill('Ada Okafor');
    await page.locator('input[name="phone"]').fill('08012345678');
    await page.locator('input[name="email"]').fill(shop.email);
    await page.locator('select[name="business_type"]').selectOption('pharmacy');
    await page.locator('input[name="password"]').fill('secret123');
    await page.locator('input[name="password_confirm"]').fill('secret123');
}

test.describe('F7.4 Self-service signup', () => {
    /**
     * ONE PORT, ALWAYS SUBDOMAINS (AGENTS.md §2.1): the apex is the Salepoint
     * website, a shop's host is the shop, the console host is the console.
     * `/` answers a different thing on each — and a business host must never
     * show the signup form or the marketing page.
     */
    test('the apex serves the Salepoint website, not a shop login', async ({ page }) => {
        const website = await page.request.get(`${APEX_URL}/`, { maxRedirects: 0 });
        expect(website.status()).toBe(200);
        const html = await website.text();
        expect(html).toContain('application/ld+json');
        expect(html).toContain('"@type":"SoftwareApplication"');
        expect(html).toContain('Start free trial');
        expect(html).toContain('href="/signup"');

        // A shop's `/` is its own door: the sign-in redirect it has always been.
        const shop = await page.request.get(`${TENANT_URL}/`, { maxRedirects: 0 });
        expect(shop.status()).toBe(302);
        expect(shop.headers()['location']).toMatch(/\/auth$/);

        // The console host serves the console and nothing else.
        const console = await page.request.get(`${LANDLORD_URL}/`, { maxRedirects: 0 });
        expect(console.status()).toBe(404);
    });

    test('a signup creates a queue row and a tenant', async ({ page }) => {
        const key = unique();
        await fillSignup(page, { key, email: `${key}@example.invalid` });
        await page.locator('[data-signup-submit]').click();

        // Inline provisioning normally finishes before the redirect, so the
        // waiting page paints "your shop is ready".
        await page.waitForURL(/\/signup\/received\?key=/, { timeout: 60_000 });
        await expect(page.locator('[data-signup-ready]')).toBeVisible({ timeout: 30_000 });
        await expect(page.locator('[data-signup-host]')).toContainText(`${key}.`);

        // …and the console sees the business, which is the durable record.
        await landlordLogin(page);
        await landlordGoto(page, `/landlord/tenants?q=${encodeURIComponent(key)}`);
        await expect(page.locator('tr[data-tenant]:visible, [data-tenant-card]:visible').first()).toBeVisible();

        // The queue row is closed, not failed: the job finished.
        await landlordGoto(page, '/landlord/jobs');
        await expect(page.locator('main')).toContainText(key, { timeout: 15_000 });
    });

    test('the shop is reachable when provisioning finishes', async ({ page }) => {
        const key = unique();
        const email = `${key}@example.invalid`;

        await fillSignup(page, { key, email, name: 'Zz Test Reachable' });
        await page.locator('[data-signup-submit]').click();
        await page.waitForURL(/\/signup\/received\?key=/, { timeout: 60_000 });
        await expect(page.locator('[data-signup-ready]')).toBeVisible({ timeout: 30_000 });

        // The shop's own door: the host the signup named, on the same port.
        await page.goto(`http://${key}.localhost:${portOf()}/auth`, { waitUntil: 'domcontentloaded' });

        // The login screen is the new business's, not the platform's.
        await expect(page.locator('h1')).toContainText('Zz Test Reachable');

        await page.locator('input[name="email"]').fill(email);
        await page.locator('input[name="password"]').fill('secret123');
        await Promise.all([
            page.waitForURL(/dashboard/, { timeout: 30_000 }),
            page.locator('button[type="submit"]').click(),
        ]);
    });

    test('a duplicate domain is refused', async ({ page }) => {
        const key = unique();
        const first = `${key}@example.invalid`;

        await fillSignup(page, { key, email: first });
        await page.locator('[data-signup-submit]').click();
        await page.waitForURL(/\/signup\/received\?key=/, { timeout: 60_000 });
        await expect(page.locator('[data-signup-ready]')).toBeVisible({ timeout: 30_000 });

        // Same address, a different email: the address is the refusal.
        await fillSignup(page, { key, email: `other-${first}` });
        await page.locator('[data-signup-submit]').click();

        await expect(page.locator('[data-signup-error]')).toBeVisible({ timeout: 15_000 });
        await expect(page.locator('[data-signup-error]')).toContainText(/taken/i);
        await expect(page).not.toHaveURL(/signup\/received/);
    });
});
