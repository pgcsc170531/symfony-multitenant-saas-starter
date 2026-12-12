import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F1.2 — Users and staff.
 *
 * The seeded admin is a Super Admin, so Add and Delete are visible. Each write
 * case creates its own account and removes it again.
 */
const PASSWORD = 'Test12345';

async function addUser(page: Page, name: string, email: string): Promise<void> {
    await goto(page, '/setting/adduser');

    await page.locator('#fullname').fill(name);
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(PASSWORD);
    await page.locator('#conpassword').fill(PASSWORD);
    await page.locator('#role').selectOption({ label: 'Staff' });
    await page.locator('#outlet').selectOption({ index: 1 });
    await page.locator('button[type="submit"]').click();

    await expect(page).toHaveURL(/\/setting\/users/);
}

async function deleteUser(page: Page, email: string): Promise<void> {
    await goto(page, '/setting/users');

    const row = page.getByRole('row', { name: new RegExp(email) });
    await row.getByRole('link', { name: 'Edit' }).click();
    await expect(page).toHaveURL(/\/setting\/edituser/);

    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: /delete user/i }).click();

    await expect(page).toHaveURL(/\/setting\/users/);
    await expect(page.getByRole('cell', { name: email, exact: true })).toHaveCount(0);
}

test.describe('F1.2 Users and staff', () => {
    test('the user list renders', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/users');

        await expect(page.getByRole('heading', { name: 'Users', level: 1 })).toBeVisible();
        await expect(page.getByRole('link', { name: /add new user/i })).toBeVisible();
        await expect(page.getByRole('cell', { name: 'admin@salepoint.local', exact: true })).toBeVisible();
    });

    test('an empty form is refused without leaving the page', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/adduser');

        await page.locator('button[type="submit"]').click();

        await expect(page.getByTestId('user-error')).toBeVisible();
        await expect(page.getByTestId('user-error')).toContainText(/full name/i);
        await expect(page).toHaveURL(/\/setting\/adduser/);
    });

    test('a user is added, edited and deleted', async ({ page }) => {
        const stamp = Date.now();
        const name = `E2E Staff ${stamp}`;
        const edited = `${name} edited`;
        const email = `e2e.${stamp}@example.test`;

        await login(page);
        await addUser(page, name, email);

        const row = page.getByRole('row', { name: new RegExp(email) });
        await expect(row).toBeVisible();

        // ---- edit the name
        await row.getByRole('link', { name: 'Edit' }).click();
        await expect(page.locator('#fullname')).toHaveValue(name);
        await page.locator('#fullname').fill(edited);
        await page.locator('button[type="submit"]').click();

        await expect(page).toHaveURL(/\/setting\/users/);
        await expect(page.getByRole('cell', { name: edited, exact: true })).toBeVisible();

        // ---- delete
        await page.getByRole('row', { name: new RegExp(email) }).getByRole('link', { name: 'Edit' }).click();
        page.once('dialog', (dialog) => dialog.accept());
        await page.getByRole('button', { name: /delete user/i }).click();

        await expect(page).toHaveURL(/\/setting\/users/);
        await expect(page.getByRole('cell', { name: email, exact: true })).toHaveCount(0);
    });

    test('a duplicate email is refused', async ({ page }) => {
        const stamp = Date.now();
        const name = `E2E Duplicate ${stamp}`;
        const email = `e2e.dup.${stamp}@example.test`;

        await login(page);
        await addUser(page, name, email);

        // Same address again.
        await goto(page, '/setting/adduser');
        await page.locator('#fullname').fill(name);
        await page.locator('#email').fill(email);
        await page.locator('#password').fill(PASSWORD);
        await page.locator('#conpassword').fill(PASSWORD);
        await page.locator('#role').selectOption({ label: 'Staff' });
        await page.locator('#outlet').selectOption({ index: 1 });
        await page.locator('button[type="submit"]').click();

        await expect(page.getByTestId('user-error')).toContainText(/already registered/i);

        await deleteUser(page, email);
    });
});
