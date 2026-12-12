import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F4.3 — POS offline queue and devices  (wave 4)
 * Depends on: F4.2
 * Legacy: application/controllers/Pos.php :: offline_bootstrap, device_ping, offline_sync, offline_queue, offline_imports, offline_conflicts, devices
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F4.3 POS offline queue and devices', () => {
  test.fixme("an offline sale replays exactly once", async ({ page }) => {
    await login(page);
    await goto(page, "/pos/devices");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("a conflicting replay is listed, not silently dropped", async ({ page }) => {
    await login(page);
    await goto(page, "/pos/devices");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
  test.fixme("the existing pos-offline.js still syncs", async ({ page }) => {
    await login(page);
    await goto(page, "/pos/devices");
    // TODO: assert this behaviour once the screen exists.
    await expect(page.locator('body')).toBeVisible();
  });
});