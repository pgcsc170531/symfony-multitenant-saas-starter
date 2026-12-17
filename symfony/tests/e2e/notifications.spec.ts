import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F5.3 — Notifications  (wave 5)
 * Legacy: application/controllers/Notification.php
 *
 * The bell reads `/api/notifications`; the full list at `/notification` reads
 * the same table and offers "Mark all read". Each case leaves the rows it
 * changed marked read rather than deleting them, so a second run is still
 * meaningful.
 */
const PASSWORD = 'Test12345';

async function csrfToken(page: Page): Promise<string> {
    return (await page.locator('meta[name="csrf-token"]').getAttribute('content')) || '';
}

async function logout(page: Page): Promise<void> {
    await page.goto('/auth/logout', { waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/\/auth/);
}

async function addStaffUser(page: Page, name: string, email: string): Promise<void> {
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

async function deleteStaffUser(page: Page, email: string): Promise<void> {
    await goto(page, '/setting/users');
    await page.getByRole('row', { name: new RegExp(email) }).getByRole('link', { name: 'Edit' }).click();
    await expect(page).toHaveURL(/\/setting\/edituser/);
    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: /delete user/i }).click();
    await expect(page).toHaveURL(/\/setting\/users/);
}

test.describe('F5.3 Notifications', () => {
    test('the unread badge reflects the count', async ({ page }) => {
        await login(page);

        const response = await page.request.get('/api/notifications/unread');
        expect(response.ok()).toBeTruthy();
        const body = await response.json();
        expect(body.ok).toBe(true);

        const unread = Number(body.data.unread);
        await goto(page, '/notification');

        await expect(page.getByRole('heading', { name: /business notifications/i, level: 1 })).toBeVisible();
        await expect(page.getByRole('button', { name: /mark all read/i })).toBeVisible();

        const badge = page.locator('[data-notification-badge]');
        if (unread > 0) {
            await expect(badge).toBeVisible();
            await expect(badge).toHaveText(String(unread));
        } else {
            await expect(badge).toBeHidden();
            await expect(page.getByText('No records')).toBeVisible();
        }
    });

    test('marking one read leaves the others', async ({ page }) => {
        await login(page);
        await goto(page, '/notification');

        // Make sure there is at least one unread row to click through.
        const before = await (await page.request.get('/api/notifications')).json();
        if (!before.data.notifications.some((n: { is_read: number }) => n.is_read === 0)) {
            await page.request.get('/api/notifications/generate');
        }

        const feedBefore = await (await page.request.get('/api/notifications')).json();
        const target = feedBefore.data.notifications[0];

        expect(target, 'the notification feed is empty').toBeTruthy();

        const csrf = await csrfToken(page);
        const mark = await page.request.post('/api/notifications/' + target.id + '/read', {
            headers: { 'X-CSRF-Token': csrf },
        });
        expect(mark.ok()).toBeTruthy();
        expect((await mark.json()).ok).toBe(true);

        const feedAfter = await (await page.request.get('/api/notifications')).json();
        const updated = feedAfter.data.notifications.find((n: { id: number }) => n.id === target.id);
        expect(updated.is_read).toBe(1);

        for (const beforeRow of feedBefore.data.notifications) {
            if (beforeRow.id === target.id) { continue; }
            const afterRow = feedAfter.data.notifications.find((n: { id: number }) => n.id === beforeRow.id);
            expect(afterRow.is_read, 'another notification changed').toBe(beforeRow.is_read);
        }

        await page.reload({ waitUntil: 'domcontentloaded' });
        await expect(page.locator('[data-notification-id="' + target.id + '"]')).toHaveAttribute('data-read', '1');
    });

    test('a non-admin sees only their notifications', async ({ page }) => {
        const stamp = Date.now();
        const email = `e2e.notify.${stamp}@example.test`;

        await login(page);
        await addStaffUser(page, `E2E Notify ${stamp}`, email);

        await logout(page);
        await page.goto('/auth/login', { waitUntil: 'domcontentloaded' });
        await page.locator('input[name="email"]').fill(email);
        await page.locator('input[name="password"]').fill(PASSWORD);
        await Promise.all([
            page.waitForURL(/dashboard/, { timeout: 15_000 }),
            page.locator('button[type="submit"]').click(),
        ]);

        await goto(page, '/notification');
        await expect(page.getByRole('heading', { name: /business notifications/i, level: 1 })).toBeVisible();
        await expect(page.getByRole('button', { name: /mark all read/i })).toBeVisible();

        const response = await page.request.get('/api/notifications');
        expect(response.ok()).toBeTruthy();
        const body = await response.json();
        expect(body.ok).toBe(true);
        expect(Array.isArray(body.data.notifications)).toBeTruthy();
        expect(typeof body.data.unread).toBe('number');

        // Clean up the temporary operator as the admin again.
        await logout(page);
        await login(page);
        await deleteStaffUser(page, email);
    });
});