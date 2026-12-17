import { test, expect } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * Head-office outlet selection: the chooser remembers the outlet in the legacy
 * `outlet` cookie, so returning to /pos (receipt "Back to Point of Sales" too)
 * lands on the till instead of asking again.
 */
test.describe('POS choose outlet', () => {
    test('remembers the chosen outlet across visits', async ({ page }) => {
        await login(page);

        await goto(page, '/pos');
        await expect(page.getByRole('heading', { name: /choose outlet/i })).toBeVisible();

        const card = page.locator('a[href^="/pos/updateOwnerOutlet?outlet_id="]').first();
        await expect(card).toBeVisible();
        await card.click();

        await page.waitForURL(/\/pos$/);
        await expect(page.getByRole('button', { name: 'Payment', exact: true })).toBeVisible();

        // Returning to /pos — as the receipt/A4 "Back to Point of Sales" does —
        // stays on the till instead of showing the chooser again.
        await goto(page, '/pos');
        await expect(page.getByRole('button', { name: 'Payment', exact: true })).toBeVisible();
        await expect(page.getByRole('heading', { name: /choose outlet/i })).toHaveCount(0);
    });
});
