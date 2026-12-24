import { test, expect } from '@playwright/test';
import { LANDLORD_URL, landlordGoto, landlordLogin } from './helpers';

/**
 * F7.2 — the console's per-route permissions.
 *
 * The console had none until now: every operator could do everything. These
 * cases log in as a scoped operator (`support` — read only) and prove three
 * things:
 *
 *   • the rail does not offer what the role may not open;
 *   • a direct URL is refused (403) and a write is refused with the JSON
 *     envelope — the refusal is server-side, not a hidden button;
 *   • the refusal is recorded in the audit trail.
 *
 * The operator is seeded in development with:
 *   ./tools/seed-console-operator.sh support@salepoint.local support support123 "Support Desk"
 *
 * The cases skip when E2E_LANDLORD_SUPPORT_EMAIL / _PASSWORD are not set, the
 * same way `landlordLogin()` skips without the owner's credentials.
 */
const supportEmail = process.env.E2E_LANDLORD_SUPPORT_EMAIL;
const supportPassword = process.env.E2E_LANDLORD_SUPPORT_PASSWORD;

async function loginAs(page: import('@playwright/test').Page, email: string, password: string): Promise<void> {
    await page.goto(LANDLORD_URL + '/landlord/login', { waitUntil: 'domcontentloaded' });
    await page.locator('input[name="email"]').fill(email);
    await page.locator('input[name="password"]').fill(password);

    await Promise.all([
        page.waitForURL(/landlord\/dashboard/, { timeout: 15_000 }),
        page.locator('button[type="submit"]').click(),
    ]);
}

test.describe('F7.2 platform console: per-route permissions', () => {
    test.skip(
        !supportEmail || !supportPassword,
        'Set E2E_LANDLORD_SUPPORT_EMAIL and E2E_LANDLORD_SUPPORT_PASSWORD to run the permission cases.'
    );

    test('a read-only operator sees what it may read and nothing more', async ({ page }) => {
        await loginAs(page, supportEmail!, supportPassword!);

        // It can read the businesses and the audit trail … (the list is the tab
        // the screen lands on)
        await landlordGoto(page, '/landlord/tenants');
        await expect(page.locator('tr[data-tenant]:visible, [data-tenant-card]:visible').first()).toBeVisible();

        // … and the rail offers nothing it may not open: no Plans, and no
        // muted entries it will never be granted.
        await expect(page.locator('#console-sidebar a[data-label="Businesses"]')).toBeVisible();
        await expect(page.locator('#console-sidebar a[data-label="Plans"]')).toHaveCount(0);
    });

    test('a screen the role may not open answers 403, not a hidden button', async ({ page }) => {
        await loginAs(page, supportEmail!, supportPassword!);

        const response = await page.goto(LANDLORD_URL + '/landlord/plans', { waitUntil: 'domcontentloaded' });

        expect(response?.status()).toBe(403);
        await expect(page.locator('[data-forbidden]')).toBeVisible();
        await expect(page.locator('[data-forbidden]')).toContainText('Not available to your account');
    });

    test('a write the role may not make is refused with the envelope and audited', async ({ page }) => {
        await loginAs(page, supportEmail!, supportPassword!);
        await landlordGoto(page, '/landlord/tenants');

        const csrf = await page.locator('meta[name="csrf-token"]').getAttribute('content');

        // Suspend the demo business — the role holds no console.tenant.manage.
        const response = await page.request.post(LANDLORD_URL + '/landlord/tenants/suspend/1', {
            headers: { 'X-CSRF-Token': csrf ?? '' },
        });

        expect(response.status()).toBe(403);
        const body = await response.json();
        expect(body.ok).toBe(false);
        expect(body.message).toContain('does not have permission');

        // The business is untouched …
        await landlordGoto(page, '/landlord/tenant/1');
        await expect(page.locator('[data-status]')).toHaveAttribute('data-status', 'active');

        // … and the attempt is on the trail.
        await landlordGoto(page, '/landlord/audit?action=auth.forbidden');
        await expect(page.locator('tr[data-audit-row="auth.forbidden"]').first()).toContainText('console.tenant.manage');
    });

    test('the owner still holds every key', async ({ page }) => {
        test.skip(!process.env.E2E_LANDLORD_EMAIL, 'Set E2E_LANDLORD_EMAIL to check the owner.');

        await landlordLogin(page);
        await landlordGoto(page, '/landlord/plans');

        // The plan catalogue is a table on a wide screen and one card per plan
        // on a phone; both carry `data-plan`, so ask for whichever is on screen.
        await expect(page.locator('[data-plan]:visible').first()).toBeVisible();
        await expect(page.locator('#console-sidebar a[data-label="Audit trail"]')).toBeVisible();
    });
});
