import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F2.1 — Customer ledger: receive payment  (wave 2)
 * Depends on: F0.1, F1.1, F1.4
 * Legacy: application/controllers/Debit.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F2.1 Customer ledger: receive payment', () => {
  test.fixme("receiving a payment lowers the balance", async ({ page }) => {
    await login(page);
    await goto(page, "/debit");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the receipt shows the stored balance after", async ({ page }) => {
    await login(page);
    await goto(page, "/debit");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a soft-deleted entry is restored with its audit trail", async ({ page }) => {
    await login(page);
    await goto(page, "/debit");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});