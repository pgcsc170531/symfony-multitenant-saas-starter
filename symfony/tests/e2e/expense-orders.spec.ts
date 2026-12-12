import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F5.4 — Expense orders  (wave 5)
 * Depends on: F0.4, F1.1
 * Legacy: application/controllers/Expenseorder.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F5.4 Expense orders', () => {
  test.fixme("an expense order records every line", async ({ page }) => {
    await login(page);
    await goto(page, "/expenseorder");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the confirmation shows the same total", async ({ page }) => {
    await login(page);
    await goto(page, "/expenseorder");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a returned order prints the refund slip", async ({ page }) => {
    await login(page);
    await goto(page, "/expenseorder");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});