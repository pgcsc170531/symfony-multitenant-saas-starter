import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F5.6 — Expenses search and exports  (wave 5)
 * Depends on: F0.4
 * Legacy: application/controllers/Expenses.php :: searchExpenses, exportExpenses, exportSearchExpenses
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F5.6 Expenses search and exports', () => {
  test.fixme("the search filters on every legacy field", async ({ request }) => {
    const response = await request.get("/api/expenses/search");
    // TODO: assert the JSON envelope once the endpoint exists.
    expect([200, 201, 400, 401, 403, 404, 409, 422]).toContain(response.status());
  });
  test.fixme("the export matches the filtered rows", async ({ request }) => {
    const response = await request.get("/api/expenses/search");
    // TODO: assert the JSON envelope once the endpoint exists.
    expect([200, 201, 400, 401, 403, 404, 409, 422]).toContain(response.status());
  });
  test.fixme("an empty range exports the header only", async ({ request }) => {
    const response = await request.get("/api/expenses/search");
    // TODO: assert the JSON envelope once the endpoint exists.
    expect([200, 201, 400, 401, 403, 404, 409, 422]).toContain(response.status());
  });
});