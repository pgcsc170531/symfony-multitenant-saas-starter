import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F7.1 — Landlord console: auth and dashboard  (wave 7)
 * Depends on: none
 * Legacy: application/controllers/Console.php + landlord/Auth.php + landlord/Dashboard.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F7.1 Landlord console: auth and dashboard', () => {
  test.fixme("the operator cookie is separate from the shop session", async ({ page }) => {
    await goto(page, "/console");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a shop user cannot open the console", async ({ page }) => {
    await goto(page, "/console");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the dashboard counts tenants and invoices", async ({ page }) => {
    await goto(page, "/console");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});