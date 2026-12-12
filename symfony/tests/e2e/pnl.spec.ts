import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F3.1 — Profit and loss  (wave 3)
 * Depends on: F0.4
 * Legacy: application/controllers/Pnl.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F3.1 Profit and loss', () => {
  test.fixme("the P and L figures equal the SQL computation", async ({ page }) => {
    await login(page);
    await goto(page, "/pnl");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the outlet filter changes the figures", async ({ page }) => {
    await login(page);
    await goto(page, "/pnl");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the export matches the screen", async ({ page }) => {
    await login(page);
    await goto(page, "/pnl");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});