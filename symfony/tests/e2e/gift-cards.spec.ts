import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F5.1 — Gift cards  (wave 5)
 * Depends on: F0.1
 * Legacy: application/controllers/Gift_card.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F5.1 Gift cards', () => {
  test.fixme("a gift card is created with a unique code", async ({ page }) => {
    await login(page);
    await goto(page, "/gift_card");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a used card cannot be deleted", async ({ page }) => {
    await login(page);
    await goto(page, "/gift_card");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the list pages like the legacy screen", async ({ page }) => {
    await login(page);
    await goto(page, "/gift_card");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});