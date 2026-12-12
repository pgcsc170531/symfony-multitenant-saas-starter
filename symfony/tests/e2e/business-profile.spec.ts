import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F1.5 — Business profile and system settings  (wave 1)
 * Depends on: F0.1
 * Legacy: application/controllers/Setting.php :: business_profile, save_business_profile, system_setting
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F1.5 Business profile and system settings', () => {
  test.fixme("the first-run wizard blocks the dashboard until completed", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/business_profile");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the accent colour changes the controls", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/business_profile");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the client logo is never overwritten", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/business_profile");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});