import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F1.6 — Change password.
 *
 * The cases run against the seeded admin, and the last one puts the password back
 * where it found it, so a run leaves the tenant exactly as it arrived. The
 * account's own password comes from E2E_PASSWORD; the probe password is fixed and
 * short-lived.
 */
const PROBE = 'E2eProbe12345';

async function openOwnForm(page: Page): Promise<void> {
    await goto(page, '/setting/change_password');

    await expect(page.getByRole('heading', { level: 1 })).toContainText(/change password/i);
    await expect(page.locator('#current')).toBeVisible();
}

test.describe('F1.6 Change password', () => {
    test('a wrong current password is refused', async ({ page }) => {
        await login(page);
        await openOwnForm(page);

        await page.locator('#current').fill('definitely-not-it');
        await page.locator('#pass').fill(PROBE);
        await page.locator('#conpass').fill(PROBE);
        await page.locator('button[type="submit"]').click();

        await expect(page.getByTestId('password-error')).toContainText(/not your current password/i);

        // Nothing was written: the old password still signs in.
        await page.goto('/auth/logout', { waitUntil: 'domcontentloaded' });
        await login(page);
    });

    test('the new password signs the operator in', async ({ page }) => {
        const email = process.env.E2E_EMAIL!;
        const original = process.env.E2E_PASSWORD!;

        await login(page);
        await openOwnForm(page);

        await page.locator('#current').fill(original);
        await page.locator('#pass').fill(PROBE);
        await page.locator('#conpass').fill(PROBE);
        await page.locator('button[type="submit"]').click();

        await expect(page).toHaveURL(/\/dashboard/);

        // ---- sign out and back in with the new one
        await page.goto('/auth/logout', { waitUntil: 'domcontentloaded' });
        await page.goto('/auth/login', { waitUntil: 'domcontentloaded' });
        await page.locator('input[name="email"]').fill(email);
        await page.locator('input[name="password"]').fill(PROBE);
        await Promise.all([
            page.waitForURL(/dashboard/, { timeout: 15_000 }),
            page.locator('button[type="submit"]').click(),
        ]);

        // ---- put the original password back
        await goto(page, '/setting/change_password');
        await page.locator('#current').fill(PROBE);
        await page.locator('#pass').fill(original);
        await page.locator('#conpass').fill(original);
        await page.locator('button[type="submit"]').click();
        await expect(page).toHaveURL(/\/dashboard/);
    });

    test('the legacy hash scheme is unchanged', async ({ page }) => {
        const email = process.env.E2E_EMAIL!;
        const original = process.env.E2E_PASSWORD!;

        await login(page);
        await openOwnForm(page);

        // A mismatched pair never reaches the database.
        await page.locator('#current').fill(original);
        await page.locator('#pass').fill(PROBE);
        await page.locator('#conpass').fill(PROBE + 'x');
        await page.locator('button[type="submit"]').click();
        await expect(page.getByTestId('password-error')).toContainText(/must be the same/i);

        // Change it, then prove the login path (which compares md5) accepts the
        // new password and rejects the old one — i.e. one hash replaced another,
        // under the same scheme the 200+ installs already use.
        await page.locator('#conpass').fill(PROBE);
        await page.locator('button[type="submit"]').click();
        await expect(page).toHaveURL(/\/dashboard/);

        await page.goto('/auth/logout', { waitUntil: 'domcontentloaded' });
        await page.goto('/auth/login', { waitUntil: 'domcontentloaded' });
        await page.locator('input[name="email"]').fill(email);
        await page.locator('input[name="password"]').fill(original);
        await page.locator('button[type="submit"]').click();

        // Still on the login screen: the old password is gone.
        await expect(page.getByText(/invalid|incorrect|wrong/i).first()).toBeVisible();
        await expect(page).not.toHaveURL(/dashboard/);

        // New password works, then restore the original.
        await page.locator('input[name="password"]').fill(PROBE);
        await Promise.all([
            page.waitForURL(/dashboard/, { timeout: 15_000 }),
            page.locator('button[type="submit"]').click(),
        ]);

        await goto(page, '/setting/change_password');
        await page.locator('#current').fill(PROBE);
        await page.locator('#pass').fill(original);
        await page.locator('#conpass').fill(original);
        await page.locator('button[type="submit"]').click();
        await expect(page).toHaveURL(/\/dashboard/);
    });
});
