import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F0.2 — Language switch URL  (wave 0)
 * Depends on: F0.1
 * Legacy: application/controllers/LangSwitch.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F0.2 Language switch URL', () => {
  test.fixme("switching to french keeps the operator signed in", async ({ page }) => {
    await login(page);
    await goto(page, "/dashboard");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("switching to arabic renders dir=rtl", async ({ page }) => {
    await login(page);
    await goto(page, "/dashboard");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("an unknown language is refused", async ({ page }) => {
    await login(page);
    await goto(page, "/dashboard");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});