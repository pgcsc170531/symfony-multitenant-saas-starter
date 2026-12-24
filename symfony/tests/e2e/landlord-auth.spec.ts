import { test, expect } from '@playwright/test';
import { goto, login, landlordGoto, landlordLogin, LANDLORD_URL, TENANT_URL } from './helpers';

/**
 * F7.1 — Landlord console: auth and dashboard  (wave 7)
 * Depends on: none
 * Legacy: application/controllers/Console.php + landlord/Auth.php + landlord/Dashboard.php
 *
 * Three things must hold at once, or the console is not a console:
 *
 *   • its sign-in is its own — a cookie of its own (`sp_sess_landlord`) that no
 *     shop ever sees, and a shop session that never opens it;
 *   • the two tiers never share a URL — a business host 404s every console
 *     path, and the console host 404s every business path;
 *   • the overview counts what the registry holds.
 *
 * `E2E_EMAIL` / `E2E_PASSWORD` are the demo shop's admin; `E2E_LANDLORD_EMAIL`
 * / `E2E_LANDLORD_PASSWORD` are the operator (`admin@salepoint.local` /
 * `admin123` in the dev registry). The helpers skip the case when the env is
 * missing, so an un-provisioned registry never fails the suite.
 */
test.describe('F7.1 Landlord console: auth and dashboard', () => {
    test('the operator cookie is separate from the shop session', async ({ page, context }) => {
        await landlordLogin(page);

        // Signed in on the console host: the console's own cookie, and never a
        // shop cookie. The session is HttpOnly, so a script cannot read it.
        const consoleCookies = await context.cookies(LANDLORD_URL);
        const names = consoleCookies.map((c) => c.name);
        expect(names).toContain('sp_sess_landlord');
        expect(names).not.toContain('ci_session');
        expect(consoleCookies.find((c) => c.name === 'sp_sess_landlord')!.httpOnly).toBe(true);

        const readable = await page.evaluate(() => document.cookie);
        expect(readable).not.toContain('sp_sess_landlord');

        // The console host serves the console and nothing else…
        await landlordGoto(page, '/landlord/dashboard');
        await expect(page).toHaveURL(/\/landlord\/dashboard$/);
        const businessOnConsoleHost = await page.goto(LANDLORD_URL + '/dashboard', { waitUntil: 'domcontentloaded' });
        expect(businessOnConsoleHost!.status()).toBe(404);

        // …and the console cookie is not sent to a business host: the shop's own
        // login page is still what a shopper sees there.
        const shopCookies = await context.cookies(TENANT_URL);
        expect(shopCookies.map((c) => c.name)).not.toContain('sp_sess_landlord');
        await goto(page, '/auth');
        await expect(page.locator('input[name="email"]')).toBeVisible();

        // The health probe is the console's own read-only liveness answer, and it
        // does not exist on a business host.
        const health = await page.request.get(LANDLORD_URL + '/api/landlord/health', {
            headers: { Accept: 'application/json' },
        });
        expect(health.status()).toBe(200);
        const envelope = await health.json();
        expect(envelope.ok).toBe(true);
        expect(envelope.data.console).toBe(true);
        expect(envelope.data.registry).toBe(true);

        const refused = await page.request.get(TENANT_URL + '/api/landlord/health', {
            headers: { Accept: 'application/json' },
        });
        expect(refused.status()).toBe(404);
        expect((await refused.json()).ok).toBe(false);
    });

    test('a shop user cannot open the console', async ({ page, context }) => {
        // A real, signed-in business admin on the shop host.
        await login(page);
        await expect(page).toHaveURL(/\/dashboard/);

        // …and the console still refuses: the dashboard sends them to the
        // operator sign-in instead of showing a single number.
        await landlordGoto(page, '/landlord/dashboard');
        await expect(page).toHaveURL(/\/landlord\/login$/);
        await expect(page.locator('body')).not.toContainText('Active businesses');

        // The business session's cookie is a different cookie and means nothing
        // on the console host.
        const consoleCookies = await context.cookies(LANDLORD_URL);
        expect(consoleCookies.map((c) => c.name)).not.toContain('sp_sess_landlord');

        // A console path on a business host is a 404, not a second door.
        const businessHost = await page.goto(TENANT_URL + '/landlord/login', { waitUntil: 'domcontentloaded' });
        expect(businessHost!.status()).toBe(404);

        // A wrong password is refused with the envelope and recorded; the same
        // answer whether the operator exists or not.
        await landlordGoto(page, '/landlord/login');
        const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
        const bad = await page.request.post(LANDLORD_URL + '/landlord/login', {
            headers: { 'X-CSRF-Token': token || '', Accept: 'application/json' },
            data: { email: 'admin@salepoint.local', password: 'not-the-password' },
        });
        expect(bad.status()).toBe(401);
        const body = await bad.json();
        expect(body.ok).toBe(false);
        expect(body.message).toContain('operator account');
    });

    test('the dashboard counts tenants and invoices', async ({ page, context }) => {
        await landlordLogin(page);

        // The four cards are on the page and hold numbers, not placeholders.
        const active = Number((await page.locator('[data-count="active"]').innerText()).trim());
        const unpaid = Number((await page.locator('[data-count="unpaid-count"]').innerText()).trim());
        expect(Number.isInteger(active)).toBe(true);
        expect(active).toBeGreaterThan(0);
        expect(Number.isInteger(unpaid)).toBe(true);
        expect(unpaid).toBeGreaterThanOrEqual(0);

        // The active card and the fleet chips are the same count.
        const activeChip = page.locator('[data-fleet-status="active"]');
        await expect(activeChip).toHaveAttribute('data-fleet-count', String(active));

        // Money cards render with the platform currency, not a bare number.
        await expect(page.locator('[data-count="unpaid-amount"]')).toContainText('₦');

        // The lists that need action are there…
        await expect(page.locator('main')).toContainText('Periods ending within 14 days');
        await expect(page.locator('main')).toContainText('Recent activity');

        // The rail is there with the filter field at the top (off-canvas on a
        // phone until the menu button opens it), the same pattern as the
        // business rail: type and the list narrows, a miss says so.
        await expect(page.locator('#console-sidebar')).toBeVisible();
        const menuButton = page.locator('button[aria-controls="console-sidebar"]');
        if (await menuButton.isVisible()) {
            await menuButton.click();
        }
        const filter = page.locator('#console-nav-filter');
        await expect(filter).toBeVisible();

        await filter.fill('audit');
        await expect(page.locator('#console-sidebar [data-label="Audit trail"]')).toBeVisible();
        await expect(page.locator('#console-sidebar a[data-label="Overview"]')).toBeHidden();

        await filter.fill('zzzz-nothing-matches');
        await expect(page.locator('#console-sidebar')).toContainText('No matching records found');

        await filter.fill('');
        await expect(page.locator('#console-sidebar a[data-label="Overview"]')).toBeVisible();
        if (await menuButton.isVisible()) {
            await page.locator('#console-sidebar button', { hasText: '×' }).click();
        }

        // …and the sign-in that just happened is the first row of the Activity
        // tab, which is one of the two lists in the tab card.
        await page.locator('[data-dash-tab="activity"]').click();
        await expect(page.locator('[data-dash-panel="activity"] li').first()).toContainText('auth.signed_in');

        // Sign out really ends it: the cookie is gone and the dashboard bounces.
        await landlordGoto(page, '/landlord/logout');
        await expect(page).toHaveURL(/\/landlord\/login$/);
        expect((await context.cookies(LANDLORD_URL)).map((c) => c.name)).not.toContain('sp_sess_landlord');
        await landlordGoto(page, '/landlord/dashboard');
        await expect(page).toHaveURL(/\/landlord\/login$/);
    });
});
