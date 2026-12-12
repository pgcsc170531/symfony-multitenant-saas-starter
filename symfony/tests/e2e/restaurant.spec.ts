import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F5.5 — Restaurant running cost  (wave 5)
 * Depends on: F0.1, F1.1
 * Legacy: application/controllers/Restaurant.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F5.5 Restaurant running cost', () => {
  test.fixme("the running cost totals by category", async ({ page }) => {
    await login(page);
    await goto(page, "/restaurant");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the sheet saves and reloads the same rows", async ({ page }) => {
    await login(page);
    await goto(page, "/restaurant");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the report only opens for restaurant mode", async ({ page }) => {
    await login(page);
    await goto(page, "/restaurant");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});