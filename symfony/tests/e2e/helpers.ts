import { Page, expect, test } from '@playwright/test';

/**
 * Shared helpers for the backlog specs.
 *
 * The shop login is still CodeIgniter's (F0.1 moves it), so these helpers sign
 * in through the legacy form until that feature lands. Nothing here writes to
 * ci_sessions; it drives the browser exactly as an operator would.
 */

export async function goto(page: Page, path: string): Promise<void> {
    const response = await page.goto(path, { waitUntil: 'domcontentloaded' });

    expect(response, `no HTTP response for ${path}`).not.toBeNull();
    expect(response!.status(), `unexpected status for ${path}`).toBeLessThan(500);
}

/**
 * Sign in as a shop operator. Skips the spec when credentials are not set, so a
 * bare `npm run test:e2e` reports the cases as skipped rather than failing on CI
 * without a seeded tenant.
 */
export async function login(page: Page): Promise<void> {
    const email = process.env.E2E_EMAIL;
    const password = process.env.E2E_PASSWORD;

    if (!email || !password) {
        test.skip(true, 'Set E2E_EMAIL and E2E_PASSWORD to run authenticated specs.');
    }

    await page.goto('/auth/login', { waitUntil: 'domcontentloaded' });
    await page.locator('input[name="email"]').fill(email!);
    await page.locator('input[name="password"]').fill(password!);

    await Promise.all([
        page.waitForURL(/dashboard/, { timeout: 15_000 }),
        page.locator('button[type="submit"]').click(),
    ]);
}

/** Sign in to the vendor console (separate operator cookie). */
export async function landlordLogin(page: Page): Promise<void> {
    const email = process.env.E2E_LANDLORD_EMAIL;
    const password = process.env.E2E_LANDLORD_PASSWORD;

    if (!email || !password) {
        test.skip(true, 'Set E2E_LANDLORD_EMAIL and E2E_LANDLORD_PASSWORD to run console specs.');
    }

    await page.goto('/landlord/login', { waitUntil: 'domcontentloaded' });
    await page.locator('input[name="email"]').fill(email!);
    await page.locator('input[name="password"]').fill(password!);

    await Promise.all([
        page.waitForURL(/landlord\/dashboard/, { timeout: 15_000 }),
        page.locator('button[type="submit"]').click(),
    ]);
}

/** Assert the JSON envelope shape from 01-CONVENTIONS.md section 2. */
export async function expectEnvelope(page: Page, path: string): Promise<void> {
    const response = await page.request.get(path);
    const body = await response.json();

    expect(body, `${path} did not answer the JSON envelope`).toHaveProperty('ok');
    expect(typeof body.ok).toBe('boolean');
    expect(body).toHaveProperty('message');
}
