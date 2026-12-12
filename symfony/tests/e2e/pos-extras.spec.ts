import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F5.2 — POS customer, gift card and invoice actions  (wave 5)
 * Depends on: F5.1, F2.1
 * Legacy: application/controllers/Pos.php :: send_invoice, addNewCustomer, loadCustomer, loadGiftCardValue, updateOwnerOutlet
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F5.2 POS customer, gift card and invoice actions', () => {
  test.fixme("a walk-in customer is added from the till", async ({ request }) => {
    const response = await request.get("/dashboard");
    // TODO: assert the JSON envelope once the endpoint exists.
    expect([200, 201, 400, 401, 403, 404, 409, 422]).toContain(response.status());
  });
  test.fixme("a card value is read without exposing other cards", async ({ request }) => {
    const response = await request.get("/dashboard");
    // TODO: assert the JSON envelope once the endpoint exists.
    expect([200, 201, 400, 401, 403, 404, 409, 422]).toContain(response.status());
  });
  test.fixme("an invoice is sent only to the customer on the sale", async ({ request }) => {
    const response = await request.get("/dashboard");
    // TODO: assert the JSON envelope once the endpoint exists.
    expect([200, 201, 400, 401, 403, 404, 409, 422]).toContain(response.status());
  });
});