import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F2.2 — Customer history and statement  (wave 2)
 * Depends on: F2.1
 * Legacy: application/controllers/Customers.php :: report, customer_history, payment_history, debit_history
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F2.2 Customer history and statement', () => {
  test.fixme("the statement totals equal the SQL balance", async ({ page }) => {
    await login(page);
    await goto(page, "/customers/report");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("history pages with the same page size as legacy", async ({ page }) => {
    await login(page);
    await goto(page, "/customers/report");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the ledger tab shows debits and credits in order", async ({ page }) => {
    await login(page);
    await goto(page, "/customers/report");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});