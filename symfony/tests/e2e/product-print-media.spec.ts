import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F4.4 — Product printing and photos  (wave 4)
 * Depends on: F0.4
 * Legacy: application/controllers/Products.php :: print_label, printBarcode, print_price_list; product image upload
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F4.4 Product printing and photos', () => {
  test.fixme("a shelf label prints the retail price", async ({ page }) => {
    await login(page);
    await goto(page, "/products/print_label");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a barcode renders for a product code", async ({ page }) => {
    await login(page);
    await goto(page, "/products/print_label");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a product photo is stored and never replaces the client logo", async ({ page }) => {
    await login(page);
    await goto(page, "/products/print_label");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});