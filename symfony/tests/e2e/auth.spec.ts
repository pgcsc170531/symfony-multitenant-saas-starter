import { test, expect } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F0.1 — Authentication and session.
 *
 * The legacy app still owns most screens, so two things are proved here:
 *   1. the Symfony door behaves (form, refusal, success, sign-out);
 *   2. the session it writes is the one CI3 reads (`E2E_LEGACY_URL`).
 *
 * Credentials come from E2E_EMAIL / E2E_PASSWORD; the authenticated cases skip
 * when they are absent rather than inventing an account.
 */
test.describe('F0.1 Authentication and session', () => {
    test('the sign-in form renders', async ({ page }) => {
        await page.context().clearCookies();
        await goto(page, '/auth/login');

        await expect(page.locator('input[name="email"]')).toBeVisible();
        await expect(page.locator('input[name="password"]')).toBeVisible();
        await expect(page.locator('form button[type="submit"]')).toBeVisible();
    });

    test('an unknown address is refused with the envelope message', async ({ page }) => {
        await page.context().clearCookies();
        await goto(page, '/auth/login');

        await page.locator('input[name="email"]').fill('nobody@example.test');
        await page.locator('input[name="password"]').fill('wrong-password');
        await page.locator('form button[type="submit"]').click();

        await expect(page.getByTestId('login-error')).toBeVisible();
        await expect(page.getByTestId('login-error')).toContainText(/do not exist|not exist|existe pas|موجود/i);
        await expect(page).toHaveURL(/\/auth(\/login)?$/);
    });

    test('the session endpoint answers the JSON envelope', async ({ request }) => {
        const response = await request.get('/api/session');
        const body = await response.json();

        expect([200, 401]).toContain(response.status());
        expect(typeof body.ok).toBe('boolean');
        expect(body).toHaveProperty('message');
    });

    test('a correct password lands on the dashboard', async ({ page }) => {
        await login(page);

        await expect(page).toHaveURL(/\/dashboard/);
    });

    test('signing out returns to the sign-in form', async ({ page }) => {
        await login(page);

        await goto(page, '/auth/logout');

        await expect(page.locator('input[name="email"]')).toBeVisible();
        const response = await page.request.get('/api/session');
        expect(response.status()).toBe(401);
    });

    test('CI3 reads the session this app wrote', async ({ page }) => {
        const legacy = process.env.E2E_LEGACY_URL;

        test.skip(!legacy, 'Set E2E_LEGACY_URL (e.g. http://demo.localhost:8090) to check the handoff.');

        await login(page);

        // A screen only the legacy app serves. If the session row or cookie were
        // wrong, CI3 would bounce this to its own login instead.
        await page.goto(`${legacy}/debit`, { waitUntil: 'domcontentloaded' });

        await expect(page).not.toHaveURL(/auth\/(login|index)|\/$/);
        await expect(page.locator('body')).toContainText(/debit|repayment|receive payment/i);
    });
});
