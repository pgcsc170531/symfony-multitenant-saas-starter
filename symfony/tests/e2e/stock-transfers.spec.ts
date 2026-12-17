import { test, expect } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * B3 — stock transfers between linked businesses.
 *
 * The screen and the envelope are asserted without creating a link, because a
 * link needs a second tenant. A transfer itself is covered by the PHPUnit
 * document contract cases.
 */
test.describe('B3 Stock transfers', () => {
    test('the screen renders and the JSON list answers', async ({ page }) => {
        await login(page);

        await goto(page, '/stock_transfers');

        await expect(page.locator('h1')).toHaveText(/Stock transfers/i);

        const response = await page.request.get('/api/stock-transfers', {
            headers: { Accept: 'application/json' }
        });

        expect(response.ok(), '/api/stock-transfers answered ' + response.status()).toBeTruthy();

        const body = await response.json();

        expect(body.ok).toBe(true);
        expect(Array.isArray(body.data.transfers)).toBe(true);
    });

    test('phones do not scroll sideways', async ({ page }) => {
        await login(page);

        await page.setViewportSize({ width: 390, height: 844 });
        await goto(page, '/stock_transfers');

        const overflow = await page.evaluate(
            () => document.documentElement.scrollWidth - document.documentElement.clientWidth
        );

        expect(overflow).toBeLessThanOrEqual(1);
    });
});
