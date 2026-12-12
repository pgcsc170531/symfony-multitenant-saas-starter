import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F0.1 — Authentication and session  (wave 0)
 * Depends on: none
 * Legacy: application/controllers/Auth.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F0.1 Authentication and session', () => {
  test.fixme("the sign-in form renders", async ({ page }) => {
    await goto(page, "/auth/login");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a wrong password is refused with the JSON envelope", async ({ page }) => {
    await goto(page, "/auth/login");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a correct password lands on /dashboard", async ({ page }) => {
    await goto(page, "/auth/login");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});