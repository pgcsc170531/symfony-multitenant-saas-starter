import { test, expect } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * B2 — Settings → Branches and supply links.
 *
 * The branch section is plan-gated, so the suite asserts the screen and the
 * supply section rather than creating a tenant (that would provision a database).
 */
test.describe('B2 Branches and supply links', () => {
    test('the screen renders both sections', async ({ page }) => {
        await login(page);

        await goto(page, '/setting/branches');

        await expect(page.locator('h1')).toHaveText(/Branches/i);
        await expect(page.locator('h2:has-text("Supply links")')).toBeVisible();
        await expect(page.locator('#supply-target')).toBeVisible();
    });

    test('the endpoint reports the capability and both link lists', async ({ page }) => {
        await login(page);

        const response = await page.request.get('/api/branches', {
            headers: { Accept: 'application/json' }
        });

        expect(response.ok(), '/api/branches answered ' + response.status()).toBeTruthy();

        const data = (await response.json()).data;

        expect(typeof data.can_branch).toBe('boolean');
        expect(Array.isArray(data.group)).toBe(true);
        expect(Array.isArray(data.supply.incoming)).toBe(true);
        expect(Array.isArray(data.supply.outgoing)).toBe(true);
        expect(Array.isArray(data.supply.active)).toBe(true);
    });

    test('the notifications endpoint carries supply link requests', async ({ page }) => {
        await login(page);

        const response = await page.request.get('/api/dashboard/notifications', {
            headers: { Accept: 'application/json' }
        });

        expect(response.ok(), '/api/dashboard/notifications answered ' + response.status()).toBeTruthy();

        const data = (await response.json()).data;

        expect(Array.isArray(data.supply_requests)).toBe(true);
    });

    test('phones do not scroll sideways', async ({ page }) => {
        await login(page);

        await page.setViewportSize({ width: 390, height: 844 });
        await goto(page, '/setting/branches');

        const overflow = await page.evaluate(
            () => document.documentElement.scrollWidth - document.documentElement.clientWidth
        );

        expect(overflow).toBeLessThanOrEqual(1);
    });
});
