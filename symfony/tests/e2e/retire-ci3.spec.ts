import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F8.2 — Flip parity, soak two weeks, delete CI3  (wave 8)
 * Depends on: F8.1
 * Legacy: application/, system/, root vendor/
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F8.2 Flip parity, soak two weeks, delete CI3', () => {
  test.fixme("config/parity.yml reports zero ci3 screen routes", async () => {
    // TODO: drive the command once the feature exists.
  });
  test.fixme("two weeks pass with no rollback", async () => {
    // TODO: drive the command once the feature exists.
  });
  test.fixme("the release package excludes application and system", async () => {
    // TODO: drive the command once the feature exists.
  });
});