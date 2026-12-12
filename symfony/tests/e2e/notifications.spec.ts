import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F5.3 — Notifications  (wave 5)
 * Depends on: F0.1
 * Legacy: application/controllers/Notification.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F5.3 Notifications', () => {
  test.fixme("the unread badge reflects the count", async ({ page }) => {
    await login(page);
    await goto(page, "/notification");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("marking one read leaves the others", async ({ page }) => {
    await login(page);
    await goto(page, "/notification");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a non-admin sees only their notifications", async ({ page }) => {
    await login(page);
    await goto(page, "/notification");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});