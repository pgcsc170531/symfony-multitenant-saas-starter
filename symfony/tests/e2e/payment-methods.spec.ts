import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F1.4 — Payment methods.
 *
 * The seeded admin is a Super Admin, so Add and Delete are both offered. Each
 * write case creates its own method and removes it again; the "in use" case
 * borrows the seeded "Cash", which every demo sale already references.
 */
async function addMethod(page: Page, name: string): Promise<void> {
    await goto(page, '/setting/addpaymentmethod');

    await page.locator('#name').fill(name);
    await page.locator('button[type="submit"]').click();

    await expect(page).toHaveURL(/\/setting\/payment_methods/);
    await expect(page.getByTestId('method-row').filter({ hasText: name })).toHaveCount(1);
}

async function deleteMethod(page: Page, name: string): Promise<void> {
    await goto(page, '/setting/payment_methods');

    const row = page.getByTestId('method-row').filter({ hasText: name });

    page.once('dialog', (dialog) => dialog.accept());
    await row.getByRole('button', { name: /delete/i }).click();

    await expect(page.getByTestId('method-row').filter({ hasText: name })).toHaveCount(0);
}

test.describe('F1.4 Payment methods', () => {
    test('the method list renders', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/payment_methods');

        await expect(page.getByRole('heading', { name: 'Payment Methods', level: 1 })).toBeVisible();
        await expect(page.getByRole('link', { name: /add payment method/i })).toBeVisible();

        // The seed ships Cash; every demo sale pays with it.
        const cash = page.getByTestId('method-row').filter({ hasText: 'Cash' });
        await expect(cash.first()).toBeVisible();
        await expect(cash.first()).toContainText(/active/i);
    });

    test('a method is added', async ({ page }) => {
        const stamp = Date.now();
        const name = `E2E Method ${stamp}`;

        await login(page);
        await addMethod(page, name);

        // Editing it keeps the name and offers the status selector.
        await page.getByTestId('method-row').filter({ hasText: name }).getByRole('link', { name: 'Edit' }).click();
        await expect(page.locator('#name')).toHaveValue(name);
        await expect(page.locator('#status')).toHaveValue('1');

        await page.locator('#name').fill(name + ' edited');
        await page.locator('button[type="submit"]').click();
        await expect(page).toHaveURL(/\/setting\/payment_methods/);

        await deleteMethod(page, name + ' edited');
    });

    test('a method used by a payment cannot be deleted', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/payment_methods');

        const cash = page.getByTestId('method-row').filter({ hasText: 'Cash' }).first();

        page.once('dialog', (dialog) => dialog.accept());
        await cash.getByRole('button', { name: /delete/i }).click();

        // The server refuses (409) and says how many records use it.
        await expect(page.getByText(/already used by \d+ record/i)).toBeVisible();
        await expect(page.getByTestId('method-row').filter({ hasText: 'Cash' })).toHaveCount(1);

        // The edit screen explains the same thing and hides Delete.
        await cash.getByRole('link', { name: 'Edit' }).click();
        await expect(page.getByText(/already used by \d+ record/i)).toBeVisible();
        await expect(page.getByRole('button', { name: /delete payment method/i })).toHaveCount(0);
    });
});
