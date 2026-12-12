import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F1.4 — Payment methods  (wave 1)
 * Depends on: F0.1
 * Legacy: application/controllers/Setting.php :: payment_methods, addpaymentmethod, editpaymentmethod
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F1.4 Payment methods', () => {
  test.fixme("the method list renders", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/payment_methods");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a method is added", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/payment_methods");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a method used by a payment cannot be deleted", async ({ page }) => {
    await login(page);
    await goto(page, "/setting/payment_methods");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});