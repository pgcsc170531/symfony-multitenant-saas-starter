import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F0.3 — In-app manual and help  (wave 0)
 * Depends on: F0.1
 * Legacy: application/controllers/Help.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F0.3 In-app manual and help', () => {
  test.fixme("the contents list renders", async ({ page }) => {
    await login(page);
    await goto(page, "/help");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a screen page opens from the rail", async ({ page }) => {
    await login(page);
    await goto(page, "/help");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("every documented route resolves", async ({ page }) => {
    await login(page);
    await goto(page, "/help");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});