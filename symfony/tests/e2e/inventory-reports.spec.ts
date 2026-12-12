import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F3.3 — Inventory reports and expiry  (wave 3)
 * Depends on: F0.4
 * Legacy: application/controllers/Reports.php :: product_movement; Inventory.php :: exp_date, exportInventory
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F3.3 Inventory reports and expiry', () => {
  test.fixme("movement rows balance to the stock on hand", async ({ page }) => {
    await login(page);
    await goto(page, "/reports/product_movement");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the expiry screen only lists dated batches", async ({ page }) => {
    await login(page);
    await goto(page, "/reports/product_movement");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the inventory export is complete", async ({ page }) => {
    await login(page);
    await goto(page, "/reports/product_movement");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});