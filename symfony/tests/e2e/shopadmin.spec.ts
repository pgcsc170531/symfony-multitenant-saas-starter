import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F6.2 — Store admin  (wave 6)
 * Depends on: F6.1
 * Legacy: application/controllers/Shopadmin.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F6.2 Store admin', () => {
  test.fixme("an order moves through confirm, ship and deliver", async ({ page }) => {
    await login(page);
    await goto(page, "/shopadmin");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a payment proof is confirmed once", async ({ page }) => {
    await login(page);
    await goto(page, "/shopadmin");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a customer access request is activated or rejected", async ({ page }) => {
    await login(page);
    await goto(page, "/shopadmin");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});