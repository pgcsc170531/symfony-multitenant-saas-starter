import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F1.1 — Outlets  (wave 1)
 * Depends on: F0.1
 * Legacy: application/controllers/Setting.php :: outlets, addoutlet, editoutlet, deleteoutlet
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F1.1 Outlets', () => {
  test.fixme("the outlet list renders", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/outlets");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("an outlet is added through the form", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/outlets");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("an outlet with stock cannot be deleted", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/outlets");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});