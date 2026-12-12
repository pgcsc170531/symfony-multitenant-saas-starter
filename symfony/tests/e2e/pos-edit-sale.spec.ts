import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F4.2 — POS edit sale and audit  (wave 4)
 * Depends on: F4.1
 * Legacy: application/controllers/Pos.php :: edit_sale, updateSale, sale_edits; Sales.php :: index, sale_edits_list
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F4.2 POS edit sale and audit', () => {
  test.fixme("editing a sale rewrites the totals and stock", async ({ page }) => {
    await login(page);
    await goto(page, "/pos/edit_sale");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("every edit writes a sale_edits row", async ({ page }) => {
    await login(page);
    await goto(page, "/pos/edit_sale");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a paid sale cannot be reduced below what was tendered", async ({ page }) => {
    await login(page);
    await goto(page, "/pos/edit_sale");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});