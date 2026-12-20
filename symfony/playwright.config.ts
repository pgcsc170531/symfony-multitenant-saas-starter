import { defineConfig, devices } from '@playwright/test';

/**
 * Playwright for the Symfony port.
 *
 * The specs under tests/e2e are written per backlog feature and start as
 * `test.fixme`; a suite run therefore stays green while the screens are built.
 * Remove fixme in the commit that makes a case pass.
 *
 *   npm install
 *   npx playwright install chromium
 *   E2E_EMAIL=... E2E_PASSWORD=... npm run test:e2e
 *
 * The three surfaces are separated by HOSTNAME on the same port (8091):
 *   tenant   = http://demo.localhost:8091  (this baseURL)
 *   landlord = http://app.localhost:8091   (`landlordGoto` / `landlordLogin`)
 *   apex     = http://localhost:8091       (`apexGoto`: marketing + signup)
 * Point E2E_BASE_URL at another tenant host if needed; never use a bare
 * `localhost` URL for a tenant spec.
 */
export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 2 : 0,
    workers: process.env.CI ? 2 : undefined,
    reporter: process.env.CI
        ? [['github'], ['html', { open: 'never' }]]
        : [['list']],
    timeout: 30_000,
    expect: { timeout: 5_000 },
    use: {
        baseURL: process.env.E2E_BASE_URL ?? 'http://demo.localhost:8091',
        locale: 'en-GB',
        timezoneId: 'Africa/Lagos',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'retain-on-failure',
    },
    projects: [
        { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
        { name: 'mobile-390', use: { ...devices['Pixel 7'], viewport: { width: 390, height: 844 } } },
    ],
});
