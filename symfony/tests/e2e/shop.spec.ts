import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F6.1 — Customer storefront  (wave 6)
 * Depends on: F0.1
 * Legacy: application/controllers/Shop.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F6.1 Customer storefront', () => {
  test.fixme("a customer signs in with phone and PIN", async ({ page }) => {
    await goto(page, "/shop");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the catalog hides out-of-stock products", async ({ page }) => {
    await goto(page, "/shop");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("an order stores the same totals as the till", async ({ page }) => {
    await goto(page, "/shop");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});