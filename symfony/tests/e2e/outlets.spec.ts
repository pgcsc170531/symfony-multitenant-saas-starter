import { test, expect } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F1.1 — Outlets.
 *
 * The seeded admin is a super admin, so Add and Delete are visible. The write
 * case creates its own outlet and removes it again: a test must not leave a row
 * in the tenant it ran on.
 */
test.describe('F1.1 Outlets', () => {
    test('the outlet list renders', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/outlets');

        await expect(page.getByRole('heading', { name: 'Outlets', level: 1 })).toBeVisible();
        await expect(page.getByRole('link', { name: /add new outlet/i })).toBeVisible();
        await expect(page.getByRole('table')).toBeVisible();
    });

    test('an empty outlet is refused without leaving the form', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/addoutlet');

        await page.locator('button[type="submit"]').click();

        await expect(page.getByTestId('outlet-error')).toBeVisible();
        await expect(page.getByTestId('outlet-error')).toContainText(/outlet name/i);
        await expect(page).toHaveURL(/\/setting\/addoutlet/);
    });

    test('an outlet is added, edited and deleted', async ({ page }) => {
        const stamp = Date.now();
        const name = `E2E Outlet ${stamp}`;
        const edited = `${name} edited`;

        await login(page);
        await goto(page, '/setting/outlets');

        // ---- add
        await page.getByRole('link', { name: /add new outlet/i }).click();
        await expect(page).toHaveURL(/\/setting\/addoutlet/);

        await page.locator('#outlet_name').fill(name);
        await page.locator('#outlet_contact').fill('08000000000');
        await page.locator('#outlet_address').fill('1 Test Street');
        await page.locator('#receipt_footer').fill('Thank you');
        await page.locator('button[type="submit"]').click();

        await expect(page).toHaveURL(/\/setting\/outlets/);
        const row = page.getByRole('row', { name: new RegExp(name) });
        await expect(row).toBeVisible();

        // ---- edit
        await row.getByRole('link', { name: 'Edit' }).click();
        await expect(page).toHaveURL(/\/setting\/editoutlet/);
        await expect(page.locator('#outlet_name')).toHaveValue(name);

        await page.locator('#outlet_name').fill(edited);
        await page.locator('button[type="submit"]').click();

        await expect(page).toHaveURL(/\/setting\/outlets/);
        await expect(page.getByRole('row', { name: new RegExp(edited) })).toBeVisible();

        // ---- delete (the list asks for confirmation)
        page.on('dialog', (dialog) => dialog.accept());
        const editedRow = page.getByRole('row', { name: new RegExp(edited) });
        await editedRow.getByRole('button', { name: 'Delete' }).click();

        await expect(page.getByRole('cell', { name: edited, exact: true })).toHaveCount(0);
    });
});
