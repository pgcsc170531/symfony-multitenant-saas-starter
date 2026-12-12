import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F3.2 — Sales reports  (wave 3)
 * Depends on: F0.4
 * Legacy: application/controllers/Reports.php :: sold_by_products, retail_sales, sales_report
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F3.2 Sales reports', () => {
  test.fixme("the sold-by-product totals equal the legacy figures", async ({ page }) => {
    await login(page);
    await goto(page, "/reports/sold_by_products");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the date range is inclusive on both ends", async ({ page }) => {
    await login(page);
    await goto(page, "/reports/sold_by_products");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the Excel export matches the screen", async ({ page }) => {
    await login(page);
    await goto(page, "/reports/sold_by_products");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});