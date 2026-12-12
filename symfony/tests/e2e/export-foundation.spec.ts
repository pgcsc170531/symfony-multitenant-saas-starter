import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F0.4 — Excel and PDF services  (wave 0)
 * Depends on: none
 * Legacy: application/libraries + PHPExcel / print windows
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F0.4 Excel and PDF services', () => {
  test.fixme("an expenses export downloads with the right content type", async ({ request }) => {
    const response = await request.get("/dashboard");
    // TODO: assert the JSON envelope once the endpoint exists.
    expect([200, 201, 400, 401, 403, 404, 409, 422]).toContain(response.status());
  });
  test.fixme("a printed document carries the brand footer and page numbers", async ({ request }) => {
    const response = await request.get("/dashboard");
    // TODO: assert the JSON envelope once the endpoint exists.
    expect([200, 201, 400, 401, 403, 404, 409, 422]).toContain(response.status());
  });
});