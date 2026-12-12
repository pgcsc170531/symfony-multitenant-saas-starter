import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F7.5 — Subscription desk and billing webhook  (wave 7)
 * Depends on: F7.2
 * Legacy: application/controllers/Subscription.php + Billing.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F7.5 Subscription desk and billing webhook', () => {
  test.fixme("a bank-transfer claim is approved once", async ({ page }) => {
    await login(page);
    await goto(page, "/subscription");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the card path settles the invoice", async ({ page }) => {
    await login(page);
    await goto(page, "/subscription");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the webhook is idempotent for the same reference", async ({ page }) => {
    await login(page);
    await goto(page, "/subscription");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});