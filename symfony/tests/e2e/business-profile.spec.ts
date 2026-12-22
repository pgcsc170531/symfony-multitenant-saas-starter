import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F1.5 — Business profile and the first-run wizard.
 *
 * The first case needs a tenant whose profile was never saved; it skips with a
 * reason rather than pretending, because a seeded demo shop has already finished
 * setup. The other two run everywhere and put the accent back where they found
 * it.
 */
const DEFAULT_COLOUR = '#0F766E';
const PROBE_COLOUR = '#7C3AED';

async function accent(page: Page): Promise<string> {
    return page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--accent').trim());
}

async function csrf(page: Page): Promise<string> {
    return page.evaluate(() => {
        const meta = document.querySelector('meta[name="csrf-token"]');
        const app = (window as unknown as { APP?: { csrf?: string } }).APP;

        return (app && app.csrf) || (meta && meta.getAttribute('content')) || '';
    });
}

test.describe('F1.5 Business profile', () => {
    test('the first-run wizard blocks the dashboard until completed', async ({ page }) => {
        test.skip(
            process.env.E2E_FRESH !== '1',
            'Needs a tenant with setup_completed = 0 (a freshly provisioned shop). Set E2E_FRESH=1 on one.'
        );

        await login(page);

        // The dashboard sends a role 1/2 operator to the profile first…
        await goto(page, '/dashboard');
        await expect(page).toHaveURL(/\/setting\/business_profile/);

        // …says why, and calls its button "Finish setup" instead of "Save".
        await expect(page.getByTestId('first-run')).toBeVisible();
        await expect(page.getByTestId('first-run')).toContainText(/welcome/i);
        await expect(page.locator('button[type="submit"]').first()).toContainText(/finish setup/i);

        // Finishing lands on the dashboard, and the guard is gone.
        await page.locator('button[type="submit"]').first().click();
        await expect(page).toHaveURL(/\/dashboard/);

        await goto(page, '/dashboard');
        await expect(page).toHaveURL(/\/dashboard/);
    });

    test('the accent colour changes the controls', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/business_profile');

        expect(await accent(page)).toBe('15 118 110');   // #0F766E

        await page.locator('#primary_color').fill(PROBE_COLOUR);
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
            page.locator('button[type="submit"]').first().click(),
        ]);

        await expect(page).toHaveURL(/\/setting\/business_profile/);
        await expect.poll(() => accent(page)).toBe('124 58 237');   // #7C3AED

        // Put it back so the demo shop keeps its own colour.
        await page.locator('#primary_color').fill(DEFAULT_COLOUR);
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
            page.locator('button[type="submit"]').first().click(),
        ]);
        await expect.poll(() => accent(page)).toBe('15 118 110');
    });

    test('the client logo is never overwritten', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/business_profile');

        const logo = page.getByTestId('logo-preview');
        const before = await logo.getAttribute('src');

        // Saving the profile without choosing a file leaves the file alone…
        await page.locator('button[type="submit"]').first().click();
        await expect(page).toHaveURL(/\/setting\/business_profile/);
        await expect(page.getByTestId('logo-preview')).toHaveAttribute('src', before!);

        // …and a non-image is refused, with a sentence that says what to do.
        const response = await page.request.post('/api/business-profile', {
            headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            multipart: {
                site_name: 'Demo Store',
                primary_color: DEFAULT_COLOUR,
                logo: { name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('not an image') },
            },
        });

        expect(response.status()).toBe(400);
        expect((await response.json()).message).toMatch(/invalid logo format/i);
    });

    test('the offline till settings are on the business profile (F4.3)', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/business_profile');

        const mode = page.locator('#pos_offline_sales');
        const stale = page.locator('#offline_stale_minutes');

        await expect(mode).toBeVisible();
        await expect(mode.locator('option')).toHaveCount(3);            // Automatic / Yes / No
        await expect(mode).toHaveValue(/^(auto|yes|no)$/);
        await expect(stale).toBeVisible();
        await expect(stale).toHaveValue(/^\d+$/);

        // The form really carries them to the save endpoint. The request is cut
        // off before it reaches the server, so the shop's own settings are never
        // touched (the accent test next to this one mutates the same row).
        let sent = '';
        await page.route('**/api/business-profile', async (route) => {
            sent = route.request().postData() || '';
            await route.abort();
        });

        await mode.selectOption('no');
        await page.locator('button[type="submit"]').first().click();

        await expect.poll(() => sent).toContain('name="pos_offline_sales"');
        expect(sent).toContain('name="offline_stale_minutes"');

        await page.unroute('**/api/business-profile');
    });
});
