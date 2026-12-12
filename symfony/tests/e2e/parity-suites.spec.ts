import { test, expect } from '@playwright/test';
import { goto, login, landlordLogin } from './helpers';

/**
 * F8.1 — Golden, printing and isolation suites  (wave 8)
 * Depends on: all
 * Legacy: the gates of 00-PLAN.md section 7
 *
 * Every case is fixme until the feature is built. Remove fixme with the commit
 * that makes the case pass; a spec that stays fixme for a shipped screen is a lie.
 */
test.describe('F8.1 Golden, printing and isolation suites', () => {
  test.fixme("every figure has a golden snapshot", async () => {
    // TODO: drive the command once the feature exists.
  });
  test.fixme("every printed document has a PDF hash", async () => {
    // TODO: drive the command once the feature exists.
  });
  test.fixme("the isolation sweep reports zero failures", async () => {
    // TODO: drive the command once the feature exists.
  });
});