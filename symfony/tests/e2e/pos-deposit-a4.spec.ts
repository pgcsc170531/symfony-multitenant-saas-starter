import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F4.1 — POS deposit and A4 invoice  (wave 4)
 * Depends on: existing /pos
 * Legacy: application/controllers/Pos.php :: deposit, print_deposit, print_invoice_a4
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F4.1 POS deposit and A4 invoice', () => {
  test.fixme("a deposit is clamped to the credit left", async ({ page }) => {
    await login(page);
    await goto(page, "/pos/deposit");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the deposit slip prints the same figures", async ({ page }) => {
    await login(page);
    await goto(page, "/pos/deposit");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the A4 invoice prints the stored totals", async ({ page }) => {
    await login(page);
    await goto(page, "/pos/deposit");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});