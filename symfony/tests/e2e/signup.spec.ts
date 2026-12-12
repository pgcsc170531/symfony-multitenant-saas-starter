import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F7.4 — Self-service signup  (wave 7)
 * Depends on: F7.3
 * Legacy: application/controllers/Signup.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F7.4 Self-service signup', () => {
  test.fixme("a signup creates a queue row and a tenant", async ({ page }) => {
    await goto(page, "/signup");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the shop is reachable when provisioning finishes", async ({ page }) => {
    await goto(page, "/signup");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a duplicate domain is refused", async ({ page }) => {
    await goto(page, "/signup");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});