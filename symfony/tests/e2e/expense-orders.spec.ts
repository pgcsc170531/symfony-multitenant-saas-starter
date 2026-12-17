import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F5.4 — Expense orders  (wave 5)
 * Legacy: application/controllers/Expenseorder.php
 *
 * The voucher is written to `orders` with `status = 2` and negative money, then
 * shown on the confirmation and printed as the "EXPENSE RECEIPT" slip.
 */
async function createOrder(page: Page, amount: string, remark: string): Promise<string> {
    await goto(page, '/expenseorder/create_expense');

    const outlet = page.locator('#eo-outlet option').nth(1);
    const outletValue = await outlet.getAttribute('value');
    await page.locator('#eo-outlet').selectOption(outletValue || '');
    await page.locator('#eo-amount').fill(amount);
    await page.locator('#eo-remark').fill(remark);

    page.once('dialog', (dialog) => dialog.accept());
    await page.locator('button[type="submit"]').click();

    await expect(page).toHaveURL(/\/expenseorder\/confirmation\?return_id=\d+/);
    const match = page.url().match(/return_id=(\d+)/);
    expect(match, 'confirmation URL did not carry the new order id').toBeTruthy();

    return match![1];
}

test.describe('F5.4 Expense orders', () => {
    test('an expense order records every line', async ({ page }) => {
        const stamp = Date.now();
        const remark = `E2E expense order ${stamp}`;

        await login(page);
        await goto(page, '/expenseorder');
        await expect(page.getByRole('heading', { name: /expense order/i, level: 1 })).toBeVisible();
        await expect(page.getByRole('link', { name: /add expense order/i })).toBeVisible();

        const id = await createOrder(page, '1250.50', remark);

        await expect(page.getByText(remark)).toBeVisible();
        await goto(page, '/expenseorder');
        await expect(page.getByRole('row', { name: new RegExp(remark) })).toBeVisible();

        const row = page.getByRole('row', { name: new RegExp(remark) });
        await expect(row).toContainText('1,250.50');
        expect(Number(id)).toBeGreaterThan(0);
    });

    test('the confirmation shows the same total', async ({ page }) => {
        const stamp = Date.now();

        await login(page);
        const id = await createOrder(page, '842.25', `E2E confirm ${stamp}`);

        await expect(page.getByRole('heading', { name: /return order confirmation/i, level: 1 })).toBeVisible();
        await expect(page.locator('body')).toContainText('842.25');
        await expect(page.locator('body')).toContainText(`E2E confirm ${stamp}`);
        await expect(page.getByRole('link', { name: /print return order receipt/i }))
            .toHaveAttribute('href', `/expenseorder/printReturn?return_id=${id}`);
    });

    test('a returned order prints the refund slip', async ({ page }) => {
        const stamp = Date.now();

        await login(page);
        const id = await createOrder(page, '317.80', `E2E slip ${stamp}`);

        await goto(page, `/expenseorder/printReturn?return_id=${id}`);
        await expect(page.locator('#receipt')).toBeVisible();
        await expect(page.locator('#receipt')).toContainText('EXPENSE RECEIPT');
        await expect(page.locator('#receipt')).toContainText('317.80');
        await expect(page.locator('#receipt')).toContainText(`E2E slip ${stamp}`);
        await expect(page.locator('#receipt')).toContainText(`Expense Id: ${id}`);
    });
});