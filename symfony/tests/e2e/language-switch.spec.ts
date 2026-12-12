import { test, expect } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F0.2 — Language switch URL.
 *
 * The choice is stored in the CI3 session (`site_lang`), so it must survive the
 * next request and must not sign anybody out. These cases cover the anonymous
 * login screen and a signed-in operator.
 */
test.describe('F0.2 Language switch URL', () => {
    test('the login screen switches to French', async ({ page }) => {
        await page.context().clearCookies();
        await goto(page, '/auth');

        await page.getByRole('link', { name: 'Français' }).click();

        await expect(page).toHaveURL(/\/auth$/);
        await expect(page.getByRole('button', { name: /Connexion/i })).toBeVisible();
        await expect(page.locator('input[name="email"]')).toBeVisible();
    });

    test('switching to Arabic renders right to left', async ({ page }) => {
        await page.context().clearCookies();
        await goto(page, '/auth');

        await page.getByRole('link', { name: 'العربية' }).click();

        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        await expect(page.getByRole('button', { name: /تسجيل الدخول/ })).toBeVisible();
    });

    test('an unknown language falls back to English', async ({ page }) => {
        await page.context().clearCookies();
        await goto(page, '/auth');

        await page.goto('/langSwitch/switchLanguage/klingon');

        await expect(page).toHaveURL(/\/auth$/);
        await expect(page.getByRole('button', { name: /^Login$/ })).toBeVisible();
    });

    test('switching language keeps the operator signed in', async ({ page }) => {
        await login(page);

        await page.getByRole('button', { name: /EN|FR|AR/ }).click();
        await page.getByRole('link', { name: 'Français' }).click();

        await expect(page).toHaveURL(/\/dashboard/);
        await expect(page.getByRole('button', { name: /FR/ })).toBeVisible();
        await expect(page.getByRole('heading', { name: /Tableau de bord|Dashboard/i })).toBeVisible();
    });
});
