import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F1.2 — Users and staff  (wave 1)
 * Depends on: F1.1
 * Legacy: application/controllers/Setting.php :: users, adduser, edituser, deleteuser
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F1.2 Users and staff', () => {
  test.fixme("a cashier can be created with an outlet", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/users");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a duplicate email is refused", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/users");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the last super admin cannot be deleted", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/users");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});