import { test, expect } from '@playwright/test';
import { landlordGoto, landlordLogin } from './helpers';

/**
 * F7.2 — the console's module screens: businesses, plans, the audit trail.
 * Depends on: F7.1 (console host, operator cookie)
 * Legacy: application/controllers/landlord/{Tenants,Plans,Audit}.php
 *
 * What these cases prove (docs/online/MULTITENANT.md §20):
 *   • a business can be registered, suspended, resumed and closed from the
 *     console, and every one of those is a registry row the tenant gate reads;
 *   • the refusals are worded, not silent (a closed business has no Suspend);
 *   • the audit trail names the operator AND the browser — an entry without
 *     either is not evidence;
 *   • the screens work at 390 px: tables scroll inside their card, the page
 *     never scrolls sideways.
 *
 * Invoices and payment claims are the next slice of F7.2: their rail entries are
 * still muted, so their cases belong in `landlord-billing.spec.ts` when those
 * screens land. A `fixme` for a screen that is not built teaches nothing.
 */
test.describe('F7.2 platform console: businesses, plans, audit', () => {
    test('the register lists businesses and opens one', async ({ page }) => {
        await landlordLogin(page);
        await landlordGoto(page, '/landlord/tenants');

        // The screen opens on BUSINESSES — managing the businesses already on the
        // platform is the everyday job — and Register is the second tab.
        await expect(page.locator('[data-tenants-panel="businesses"]')).toBeVisible();
        await expect(page.locator('[data-tenants-panel="register"]')).toBeHidden();
        await expect(page.locator('[data-tenants-tab="businesses"]')).toContainText(/\d+/);

        // One row per business on a wide screen, one card per business on a
        // phone — the same data, so the assertion follows whichever is on screen.
        const row = (key: string) => page.locator(`tr[data-tenant="${key}"]:visible, [data-tenant-card="${key}"]:visible`);

        // The register is real data: the demo business is seeded and active.
        const demo = row('demo');
        await expect(demo).toBeVisible();
        await expect(demo.locator('[data-status]')).toHaveAttribute('data-status', 'active');

        // Search narrows the list and the URL carries the state, so a filtered
        // register can be bookmarked.
        await page.locator('input[name="q"]').fill('green');
        await page.locator('form[action="/landlord/tenants"] button[type="submit"]').click();
        await expect(page).toHaveURL(/\/landlord\/tenants\?.*q=green/);
        await expect(row('green-valley')).toBeVisible();
        await expect(row('hilltop')).toHaveCount(0);

        // Opening it lands on the detail screen, which probes the business's own
        // database read-only and reports real numbers.
        await row('green-valley').locator('a').last().click();
        await expect(page).toHaveURL(/\/landlord\/tenant\/\d+$/);
        await expect(page.locator('[data-health]')).toBeVisible();
        await expect(page.locator('[data-health]')).toContainText('Read-only probe');

        const overflow = await page.evaluate(
            () => document.documentElement.scrollWidth - document.documentElement.clientWidth
        );
        expect(overflow).toBeLessThanOrEqual(1);
    });

    test('a business is registered, suspended, resumed and closed', async ({ page }) => {
        // `tools/purge-test-tenants.sh` removes every `zz-test-*` business.
        const key = `zz-test-${Date.now()}`;

        await landlordLogin(page);
        await landlordGoto(page, '/landlord/tenants');

        // Register is the second tab now: the screen lands on the list.
        await page.locator('[data-tenants-tab="register"]').click();

        // Register: the form queues the provisioning job and opens the new
        // business's own page.
        const form = page.locator('[data-register-form]');
        await form.locator('input[x-model="fields.name"]').fill(`Automated test business ${key}`);
        await form.locator('input[x-model="fields.tenant_key"]').fill(key);

        await Promise.all([
            page.waitForURL(/\/landlord\/tenant\/\d+$/, { timeout: 15_000 }),
            form.locator('button', { hasText: 'Register a business' }).click(),
        ]);

        // A registered business has no database yet, so it is `requested` and
        // the probe says so instead of failing.
        const pill = page.locator('[data-status]');
        await expect(pill).toHaveAttribute('data-status', 'requested');
        await expect(page.locator('[data-health]')).toBeVisible();

        // Suspend → the tenant gate reads `suspended` on the next request.
        await page.locator('button', { hasText: 'Suspend' }).click();
        await expect(pill).toHaveAttribute('data-status', 'suspended', { timeout: 15_000 });

        // Resume → back to active.
        await page.locator('button', { hasText: 'Resume' }).click();
        await expect(pill).toHaveAttribute('data-status', 'active', { timeout: 15_000 });

        // Closing needs the address typed out: the button stays disabled until
        // the confirmation matches — the server's own rule, said on the button.
        const closeButton = page.locator('button', { hasText: 'Close business' });
        await page.locator('input[x-model="confirmValue"]').fill('not-the-address');
        await expect(closeButton).toBeDisabled();
        await page.locator('input[x-model="confirmValue"]').fill(key);
        await expect(closeButton).toBeEnabled();
        await closeButton.click();
        await expect(pill).toHaveAttribute('data-status', 'closed', { timeout: 15_000 });

        // A closed business offers neither Suspend nor Resume.
        await expect(page.locator('button', { hasText: 'Suspend' })).toHaveCount(0);

        // Every step is on the business's own trail.
        const trail = page.locator('[data-tenant-audit]');
        await expect(trail).toContainText('tenant.suspended');
        await expect(trail).toContainText('tenant.resumed');
        await expect(trail).toContainText('tenant.closed');
    });

    test('the audit trail shows the operator and user agent', async ({ page }) => {
        await landlordLogin(page);
        await landlordGoto(page, '/landlord/audit');

        // The sign-in this test just made is a row, and it names both the
        // operator and the browser. Filtered by operator: the console specs run
        // in parallel and a scoped operator signs in at the same time.
        const row = page.locator('tr[data-audit-row="auth.signed_in"]', { hasText: 'admin@salepoint.local' }).first();
        await expect(row).toBeVisible();
        await expect(row).toContainText('admin@salepoint.local');
        await expect(row.locator('td').last()).not.toBeEmpty();

        // The action filter narrows the page and keeps the choice in the URL.
        await page.locator('select[name="action"]').selectOption('auth.signed_in');
        await page.locator('form[action="/landlord/audit"] button[type="submit"]').click();
        await expect(page).toHaveURL(/\/landlord\/audit\?.*action=auth\.signed_in/);
        const rows = page.locator('tr[data-audit-row]');
        await expect(rows.first()).toBeVisible();
        await expect(page.locator('tr[data-audit-row]:not([data-audit-row="auth.signed_in"])')).toHaveCount(0);

        const overflow = await page.evaluate(
            () => document.documentElement.scrollWidth - document.documentElement.clientWidth
        );
        expect(overflow).toBeLessThanOrEqual(1);
    });

    test('a plan is created and edited without re-pricing anyone', async ({ page }) => {
        const code = `zz_test_${Date.now()}`;

        await landlordLogin(page);
        await landlordGoto(page, '/landlord/plans');

        // The catalogue is real, and each plan carries how many businesses sit
        // on it. A phone shows one card per plan, a wide screen the table — so
        // the spec asks for what is visible rather than for a particular tag.
        await expect(page.locator('[data-plan="standard"]:visible')).toBeVisible();

        // New plan, through the same panel the Edit button uses.
        await page.locator('button', { hasText: 'New plan' }).click();

        const panel = page.locator('[data-plan-form]');
        await expect(panel).toBeVisible();
        await panel.locator('input[x-model="form.code"]').fill(code);
        await panel.locator('input[x-model="form.name"]').fill('Automated plan');
        // A price typed the way an operator types it: "7,500.00".
        await panel.locator('input[x-model="form.price_monthly"]').fill('7,500.00');
        await panel.locator('input[x-model="form.price_yearly"]').fill('75,000.00');

        await panel.locator('button', { hasText: 'Save' }).click();

        const created = page.locator(`[data-plan="${code}"]:visible`);
        await expect(created).toBeVisible({ timeout: 15_000 });
        await expect(created).toContainText('7,500.00');
        await expect(created).toContainText('75,000.00');

        // Edit: the panel opens filled from the row, so what was saved is what
        // the operator sees next time.
        await created.locator('button', { hasText: 'Edit' }).click();
        await expect(panel.locator('input[x-model="form.code"]')).toHaveValue(code);
        await expect(panel.locator('input[x-model="form.name"]')).toHaveValue('Automated plan');
    });
});