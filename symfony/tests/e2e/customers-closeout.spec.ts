import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F2.3 — Customer screens close-out  (wave 2)
 * Depends on: F2.2
 * Legacy: application/controllers/Customers.php :: addcustomer, edit_customer, searchcustomer, export*
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F2.3 Customer screens close-out', () => {
  test.fixme("the legacy add URL opens the editor", async ({ page }) => {
    await login(page);
    await goto(page, "/customers/addcustomer");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the list exports every customer, not the current page", async ({ page }) => {
    await login(page);
    await goto(page, "/customers/addcustomer");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("history export matches the filtered rows", async ({ page }) => {
    await login(page);
    await goto(page, "/customers/addcustomer");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});