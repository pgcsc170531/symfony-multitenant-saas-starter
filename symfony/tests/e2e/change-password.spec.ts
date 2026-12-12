import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F1.6 — Change password  (wave 1)
 * Depends on: F0.1
 * Legacy: application/controllers/Setting.php :: changepassword, updatepassword
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F1.6 Change password', () => {
  test.fixme("a wrong current password is refused", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/changepassword");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the new password signs the operator in", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/changepassword");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the legacy hash scheme is unchanged", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/changepassword");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});