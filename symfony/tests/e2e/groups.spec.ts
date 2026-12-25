import { test, expect } from '@playwright/test';
import { TENANT_URL, landlordGoto, landlordLogin, login } from './helpers';

/**
 * 07 (G3) — the head office's band on its own dashboard: how many branches it
 * carries, what the next group invoice is, and whether the period is paid.
 *
 * A group is made by the platform, not by the shop: the console attaches one
 * business under another (`/landlord/tenants/{id}/attach`). This spec does
 * exactly that — Bright Mart becomes a branch of Demo Store — reads the band as
 * the head office's owner, and **detaches it again**, so the development
 * registry is left as it was found.
 *
 * The band itself is one card; the facts it must not get wrong are:
 *   • only a business that HAS branches is shown it (a standalone shop is not);
 *   • the count is the branches, not the outlets;
 *   • "paid" is a fact about the period, not a guess.
 */
test.describe('07 Groups of companies', () => {
    test('the head office sees its branches and the next group invoice', async ({ page }) => {
        // --- 1. the console makes the group -----------------------------------
        await landlordLogin(page);
        await landlordGoto(page, '/landlord/tenants');
        await page.getByRole('link', { name: 'Bright Mart' }).first().click();

        // A previous run that died half-way leaves the branch attached: undo it
        // first, so this spec always starts from a solo business.
        if ((await page.locator('[data-group-detach]').count()) > 0) {
            await page.locator('[data-group-detach]').first().click();
            await expect(page.locator('[data-group-attach-select]')).toBeVisible({ timeout: 15_000 });
        }

        await expect(page.locator('[data-group-role]')).toHaveAttribute('data-group-role', 'solo');
        await page.locator('[data-group-attach-select]').selectOption({ label: 'Demo Store (demo)' });
        await page.locator('[data-group-attach]').click();

        await expect(page.locator('[data-group-detach]')).toBeVisible({ timeout: 15_000 });
        await expect(page.locator('[data-group-role]')).toHaveAttribute('data-group-role', 'branch');

        // --- 2. the head office's dashboard shows the band --------------------
        await page.context().clearCookies();
        await page.goto(TENANT_URL + '/');
        await login(page);

        const band = page.locator('[data-group-band]');
        await expect(band).toBeVisible();
        await expect(band).toHaveAttribute('data-group-branches', '1');

        const count = page.locator('[data-group-band-branches]');
        await expect(count).toContainText('1 branch');

        // The invoice line and the paid/unpaid chip are both there: the band is
        // never a count with nothing to pay against.
        await expect(page.locator('[data-group-band-invoice]')).toBeVisible();
        await expect(page.locator('[data-group-band-state]')).toHaveAttribute(
            'data-group-band-state',
            /paid|unpaid/
        );

        // --- 3. put the registry back -----------------------------------------
        await page.context().clearCookies();
        await landlordLogin(page);
        await landlordGoto(page, '/landlord/tenants');
        await page.getByRole('link', { name: 'Bright Mart' }).first().click();

        await page.locator('[data-group-detach]').first().click();
        await expect(page.locator('[data-group-attach-select]')).toBeVisible({ timeout: 15_000 });
        await expect(page.locator('[data-group-role]')).toHaveAttribute('data-group-role', 'solo');
    });

    test('a business with no branches is not shown the band', async ({ page }) => {
        await page.goto(TENANT_URL + '/');
        await login(page);

        // The dashboard is on screen (its card strip is the marker) and the
        // band is not: a business with no branches is not told about a group.
        await expect(page.getByRole('heading', { name: 'Dashboard', level: 1 })).toBeVisible();
        await expect(page.locator('[data-group-band]')).toHaveCount(0);
    });
});
