import { test, expect } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * 08 — Settings → Domains (D1, no certificates yet).
 *
 * What has to hold, on a real screen:
 *   • the platform address is shown as a fact, always on;
 *   • a domain the owner types is added as `pending` and does NOT serve the shop
 *     until its DNS answers (a pending host is a 404, not a half-working shop);
 *   • the screen spells out the one DNS record to create;
 *   • a host that already belongs to another business is refused (409);
 *   • a platform host is refused (it can never be somebody's domain).
 *
 * The test leaves ONE pending host behind (`zz-e2e-domains.example.test`) and is
 * idempotent: running it again finds that row and asserts the same facts. A
 * domain that served customers must be detached by an operator — the screen
 * deliberately has no Delete.
 */
test.describe('08 Custom domains', () => {
    test('the screen shows the platform address', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/domains');

        await expect(page.getByRole('heading', { name: 'Domains', level: 1 })).toBeVisible();
        await expect(page.locator('[data-platform-host]')).toContainText('.localhost');
        await expect(page.locator('[data-domain-add]')).toBeVisible();
    });

    test('a domain is added as pending, does not serve, and shows its DNS record', async ({ page }) => {
        const host = 'zz-e2e-domains.example.test';

        await login(page);
        await goto(page, '/setting/domains');

        await page.locator('[data-domain-host-input]').fill(host);
        await page.locator('[data-domain-add]').click();

        const row = page.locator(`[data-domain-row][data-domain="${host}"]`);
        await expect(row).toBeVisible();
        await expect(row).toHaveAttribute('data-domain-status', 'pending');

        // The record to create, for a subdomain: a CNAME to the platform host.
        await expect(row.locator('[data-domain-dns-value]')).toContainText('demo.localhost');

        // Pending means it does not serve the shop yet. The host does not
        // resolve on this machine, so the request goes to the app with the
        // Host header set — exactly what nginx would pass.
        const pending = await page.request.get('http://localhost:8091/', {
            headers: { Host: host },
            failOnStatusCode: false,
        });
        expect(pending.status()).toBe(404);

        // Checking now says what it saw, in place, and stays pending.
        await row.locator('[data-domain-check]').click();
        await expect(page.locator('[data-domain-form-error]')).toContainText(/DNS|record|points/i);
        await expect(page.locator(`[data-domain-row][data-domain="${host}"]`)).toHaveAttribute('data-domain-status', 'pending');
    });

    test('a domain that belongs to another business is refused', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/domains');

        // acme.localhost is Acme Demo's host.
        await page.locator('[data-domain-host-input]').fill('acme.localhost');
        await page.locator('[data-domain-add]').click();

        await expect(page.locator('[data-domain-form-error]')).toContainText(/Salepoint|already/i);
    });

    test('a platform host cannot be claimed', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/domains');

        await page.locator('[data-domain-host-input]').fill('app.localhost');
        await page.locator('[data-domain-add]').click();

        await expect(page.locator('[data-domain-form-error]')).toContainText(/Salepoint/i);
    });
});
