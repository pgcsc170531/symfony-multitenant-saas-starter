import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F3.5 — Daily report PDF  (wave 3)
 * Depends on: F0.4
 * Legacy: application/controllers/Dailyreport.php :: pdf
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F3.5 Daily report PDF', () => {
  test.fixme("the PDF opens with the same figures as the screen", async ({ page }) => {
    await login(page);
    await goto(page, "/dailyreport/pdf");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the page footer carries the brand and page count", async ({ page }) => {
    await login(page);
    await goto(page, "/dailyreport/pdf");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});