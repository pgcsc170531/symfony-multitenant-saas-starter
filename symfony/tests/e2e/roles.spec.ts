import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F1.3 — Roles and permissions.
 *
 * The seeded admin is a Super Admin, so the screen and every write are
 * available. Each case creates the role it needs and removes it again — and a
 * role cannot be removed while a user is still on it, so the user goes first.
 */
const PASSWORD = 'Test12345';

async function addRole(page: Page, name: string, permissions: string[]): Promise<void> {
    await goto(page, '/setting/roles');
    await page.getByRole('button', { name: /add role/i }).click();

    await page.locator('#role-name').fill(name);

    for (const key of permissions) {
        await page.locator(`input[type="checkbox"][value="${key}"]`).check();
    }

    await page.getByTestId('role-save').click();
    await expect(page).toHaveURL(/\/setting\/roles/);
    await expect(page.getByTestId('role-row').filter({ hasText: name })).toHaveCount(1);
}

async function addUserOnRole(page: Page, name: string, email: string, roleName: string): Promise<void> {
    await goto(page, '/setting/adduser');

    await page.locator('#fullname').fill(name);
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(PASSWORD);
    await page.locator('#conpassword').fill(PASSWORD);
    await page.locator('#role').selectOption({ label: roleName });
    await page.locator('#outlet').selectOption({ index: 1 });
    await page.locator('button[type="submit"]').click();

    await expect(page).toHaveURL(/\/setting\/users/);
}

async function deleteUser(page: Page, email: string): Promise<void> {
    await goto(page, '/setting/users');

    await page.getByRole('row', { name: new RegExp(email) }).getByRole('link', { name: 'Edit' }).click();
    await expect(page).toHaveURL(/\/setting\/edituser/);

    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: /delete user/i }).click();

    await expect(page).toHaveURL(/\/setting\/users/);
}

async function deleteRole(page: Page, name: string): Promise<void> {
    await goto(page, '/setting/roles');

    const row = page.getByTestId('role-row').filter({ hasText: name });

    page.once('dialog', (dialog) => dialog.accept());
    await row.getByRole('button', { name: /delete/i }).click();

    await expect(page).toHaveURL(/\/setting\/roles/);
    await expect(page.getByTestId('role-row').filter({ hasText: name })).toHaveCount(0);
}

async function logout(page: Page): Promise<void> {
    await page.goto('/auth/logout', { waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/\/auth/);
}

test.describe('F1.3 Roles and permissions', () => {
    test('the permission matrix renders', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/roles');

        await expect(page.getByRole('heading', { name: 'Roles', level: 1 })).toBeVisible();

        // A built-in role is listed and offers Edit but no Delete.
        const superAdmin = page.getByTestId('role-row').filter({ hasText: 'Super Admin' });
        await expect(superAdmin).toBeVisible();
        await expect(superAdmin.getByRole('button', { name: /edit/i })).toBeVisible();
        await expect(superAdmin.getByRole('button', { name: /^delete/i })).toHaveCount(0);

        // The matrix is drawn inside the editor: one row per module, and the
        // Customers row carries its four generic columns plus its two specials.
        await page.getByRole('button', { name: /add role/i }).click();

        expect(await page.getByTestId('matrix-row').count()).toBeGreaterThan(10);

        const customers = page.getByTestId('matrix-row').filter({ hasText: 'Customers' }).first();

        await expect(customers.locator('input[type="checkbox"]')).toHaveCount(6);
        await expect(page.locator('input[type="checkbox"][value="customers.add"]')).toHaveCount(1);
        await expect(page.locator('input[type="checkbox"][value="customers.statement"]')).toHaveCount(1);
    });

    test('saving a role changes what its users may open', async ({ page }) => {
        const stamp = Date.now();
        // A role that may open the dashboard and the till, and nothing else.
        const role = `E2E Till ${stamp}`;
        const email = `e2e.till.${stamp}@example.test`;

        await login(page);
        await addRole(page, role, ['dashboard.view', 'pos.use']);
        await addUserOnRole(page, `E2E Till ${stamp}`, email, role);

        // ---- sign in as that operator: the rail shrinks to the two grants
        await logout(page);
        await page.goto('/auth/login', { waitUntil: 'domcontentloaded' });
        await page.locator('input[name="email"]').fill(email);
        await page.locator('input[name="password"]').fill(PASSWORD);
        await Promise.all([
            page.waitForURL(/dashboard/, { timeout: 15_000 }),
            page.locator('button[type="submit"]').click(),
        ]);

        await expect(page.getByRole('link', { name: 'POS' })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Customers', exact: true })).toHaveCount(0);
        await expect(page.getByRole('link', { name: 'Stock Take' })).toHaveCount(0);

        // ---- back as the admin, clean up (user first, then the role)
        await logout(page);
        await login(page);
        await deleteUser(page, email);
        await deleteRole(page, role);
    });

    test('a role in use cannot be deleted', async ({ page }) => {
        const stamp = Date.now();
        const role = `E2E Busy ${stamp}`;
        const email = `e2e.busy.${stamp}@example.test`;

        await login(page);
        await addRole(page, role, ['dashboard.view']);
        await addUserOnRole(page, `E2E Busy ${stamp}`, email, role);

        await goto(page, '/setting/roles');

        const row = page.getByTestId('role-row').filter({ hasText: role });

        page.once('dialog', (dialog) => dialog.accept());
        await row.getByRole('button', { name: /delete/i }).click();

        // The server refuses (409) and the role is still there.
        await expect(page.getByText(/still assigned/i)).toBeVisible();
        await expect(page.getByTestId('role-row').filter({ hasText: role })).toHaveCount(1);

        await deleteUser(page, email);
        await deleteRole(page, role);
    });
});
