import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F7.2 — Landlord console: tenants, plans, invoices, claims, audit, jobs  (wave 7)
 * Depends on: F7.1
 * Legacy: application/controllers/landlord/Tenants.php, Plans.php, Invoices.php, Claims.php, Audit.php, Jobs.php, Billing.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F7.2 Landlord console: tenants, plans, invoices, claims, audit, jobs', () => {
  test.fixme("a tenant is suspended and resumed", async ({ page }) => {
    await landlordLogin(page);
    await goto(page, "/landlord/tenants");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("an invoice cannot be settled twice", async ({ page }) => {
    await landlordLogin(page);
    await goto(page, "/landlord/tenants");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the audit trail shows the operator and user agent", async ({ page }) => {
    await landlordLogin(page);
    await goto(page, "/landlord/tenants");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});