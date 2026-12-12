import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F5.7 — Sales export and suspended bills  (wave 5)
 * Depends on: F0.4
 * Legacy: application/controllers/Sales.php :: deleteSuspended, exportSales
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F5.7 Sales export and suspended bills', () => {
  test.fixme("the sales export matches the screen", async ({ request }) => {
    const response = await request.get("/api/sales/export");
    // TODO: assert the JSON envelope once the endpoint exists.
    expect([200, 201, 400, 401, 403, 404, 409, 422]).toContain(response.status());
  });
  test.fixme("a suspended bill is discarded without touching stock", async ({ request }) => {
    const response = await request.get("/api/sales/export");
    // TODO: assert the JSON envelope once the endpoint exists.
    expect([200, 201, 400, 401, 403, 404, 409, 422]).toContain(response.status());
  });
  test.fixme("the export never includes another outlet", async ({ request }) => {
    const response = await request.get("/api/sales/export");
    // TODO: assert the JSON envelope once the endpoint exists.
    expect([200, 201, 400, 401, 403, 404, 409, 422]).toContain(response.status());
  });
});