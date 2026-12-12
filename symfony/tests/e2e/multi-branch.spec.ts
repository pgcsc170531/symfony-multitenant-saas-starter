import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F3.4 — Multi-branch report  (wave 3)
 * Depends on: F3.2, F1.1
 * Legacy: application/controllers/Reports.php :: multi_branch_sales
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F3.4 Multi-branch report', () => {
  test.fixme("every outlet appears exactly once", async ({ page }) => {
    await login(page);
    await goto(page, "/reports/multi_branch_sales");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the branch totals sum to the group total", async ({ page }) => {
    await login(page);
    await goto(page, "/reports/multi_branch_sales");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("an outlet with no sales shows zero, not blank", async ({ page }) => {
    await login(page);
    await goto(page, "/reports/multi_branch_sales");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});