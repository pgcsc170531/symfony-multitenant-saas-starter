import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F1.3 — Roles and permissions  (wave 1)
 * Depends on: F1.2
 * Legacy: application/controllers/Setting.php :: roles, save_role, delete_role
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F1.3 Roles and permissions', () => {
  test.fixme("the permission matrix renders", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/roles");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("saving a role changes what its users may open", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/roles");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a role in use cannot be deleted", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/roles");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});