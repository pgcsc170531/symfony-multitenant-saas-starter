import { test, expect } from '@playwright/test';
import { APEX_URL } from './helpers';

/**
 * 10 — the delivery-agency tier (A0: foundation).
 *
 * What has to hold:
 *   • an agency signs up on the website like a shop does, and gets its own
 *     database and portal;
 *   • the portal answers on `<key>.<base>` and nowhere else — a shop host 404s
 *     `/agency` and an agency host 404s the shop's `/dashboard`;
 *   • an agency the shops have not endorsed yet sees NO order: the trust gate is
 *     the whole point of the tier.
 *
 * The agency created here is `zz-test-…`, so `tools/purge-test-tenants.sh`
 * removes it and its database afterwards (the runtime account has no DELETE on
 * the registry on purpose).
 */
test.describe('10 Delivery agencies', () => {
    test('an agency signs up for itself and lands on its portal', async ({ page }) => {
        const key = `zz-test-agency-${Date.now().toString(36)}`;
        const email = `${key}@example.invalid`;

        await page.goto(`${APEX_URL}/agency/signup`);
        await expect(page.locator('[data-agency-signup]')).toBeVisible();

        await page.locator('input[name="company_name"]').fill('ZZ Test Couriers');
        await page.locator('input[name="tenant_key"]').fill(key);
        await page.locator('input[name="city"]').fill('Kano');
        await page.locator('input[name="contact_name"]').fill('Amina Riders');
        await page.locator('input[name="email"]').fill(email);
        await page.locator('input[name="phone"]').fill('08012345678');
        await page.locator('input[name="password"]').fill('secret123');
        await page.locator('input[name="password_confirm"]').fill('secret123');
        await page.locator('[data-agency-signup-submit]').click();

        const ready = page.locator('[data-agency-signup-ready]');
        await expect(ready).toBeVisible({ timeout: 120_000 });
        await expect(ready).toContainText(key);

        // The portal address carries the one port the platform answers on.
        const portal = (await ready.locator('a').innerText()).trim();
        expect(portal).toContain(`${key}.localhost:8091/agency`);

        // Sign in: an agency has no shop back office, so the door leads to /agency.
        await page.goto(`http://${key}.localhost:8091/auth`);
        await page.locator('input[name="email"]').fill(email);
        await page.locator('input[name="password"]').fill('secret123');
        await page.locator('button[type="submit"]').click();

        await page.waitForURL(/\/agency$/, { timeout: 30_000 });
        await expect(page.locator('[data-agency-name]')).toContainText('ZZ Test Couriers');

        // The trust gate: no endorsements, no accepted document, no order.
        await expect(page.locator('[data-agency-verifying]')).toBeVisible();
        await expect(page.locator('[data-agency-endorsements]')).toContainText('0/2');
        await expect(page.locator('[data-agency-board]')).toHaveCount(0);
    });

    test('the agency portal is not served on a shop host, and the shop is not served on an agency host', async ({ page }) => {
        // A shop host answers 404 for the agency portal…
        const shop = await page.request.get('http://demo.localhost:8091/agency', { failOnStatusCode: false });
        expect(shop.status()).toBe(404);

        // …and an agency host answers 404 for the shop's back office.
        const agency = await page.request.get('http://zz-test-couriers.localhost:8091/dashboard', { failOnStatusCode: false });
        expect(agency.status()).toBe(404);
    });
});
