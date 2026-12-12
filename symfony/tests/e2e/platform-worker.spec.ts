import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F7.3 — Platform worker commands  (wave 7)
 * Depends on: F7.2
 * Legacy: application/controllers/Worker.php
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F7.3 Platform worker commands', () => {
  test.fixme("provisioning creates the database and the schema", async () => {
    // TODO: drive the command once the feature exists.
  });
  test.fixme("a destructive migration is refused", async () => {
    // TODO: drive the command once the feature exists.
  });
  test.fixme("dunning moves a tenant through grace to read-only", async () => {
    // TODO: drive the command once the feature exists.
  });
});