import { test, expect } from '@playwright/test';
import { APEX_URL, TENANT_URL } from './helpers';

/**
 * The public website (apex host): `/` and `/features`.
 *
 * What has to hold:
 *   • the homepage presents the delivery agency as its own section and links it
 *     to the agency signup;
 *   • `/features` is the whole list — the shop, the online store, the delivery
 *     agency — and states the trial rule: 14 days free, and for an agency those
 *     14 days start after endorsement;
 *   • `/features` is apex-only: a shop's host answers 404, nothing half-serves
 *     the software's own page from a business address;
 *   • the pages stay in French and Arabic, and Arabic is right-to-left.
 */
test.describe('Public website', () => {
    test('the homepage presents the delivery agency and links to it', async ({ page }) => {
        await page.goto(`${APEX_URL}/`, { waitUntil: 'domcontentloaded' });

        const section = page.locator('#agencies');
        await expect(section).toBeVisible();
        await expect(section).toContainText('For delivery agencies');
        await expect(section).toContainText('two shop endorsements');
        await expect(section).toContainText('14 days free begin the day two shops endorse you');

        await expect(section.locator('a[href="/agency/signup"]').first()).toBeVisible();
        await expect(section.locator('a[href="/features#agencies"]').first()).toBeVisible();

        // An agency quotes its own delivery price: the board shows the job, never
        // a fee the website picked for it.
        await expect(section).not.toContainText('₦');
        await expect(section).toContainText('Each agency sets its own delivery price');

        // The picture beside the copy is the shared brand mark: a rider on a
        // scooter, one SVG used by the homepage, the signup and the portal.
        const art = section.locator('[data-agency-rider] img');
        await art.scrollIntoViewIfNeeded();
        await expect(art).toBeVisible();
        await expect(art).toHaveAttribute('src', '/assets/brand/rider.svg');
        // loading="lazy": it only fetches once scrolled near, so poll the width.
        await expect
            .poll(async () => art.evaluate((el) => (el as HTMLImageElement).naturalWidth), { timeout: 5000 })
            .toBeGreaterThan(0);
    });

    test('the features page lists every tier and the trial rule', async ({ page }) => {
        await page.goto(`${APEX_URL}/features`, { waitUntil: 'domcontentloaded' });

        await expect(page.locator('h1')).toContainText('Everything the software does');
        await expect(page.locator('#shop')).toContainText('Counter selling');
        await expect(page.locator('#store')).toContainText('An order becomes a sale only when you confirm it');
        await expect(page.locator('#agencies')).toContainText('A delivery agency works from the same platform');

        // The rule the owner asked for, in words a shop reads before signing up.
        await expect(page.locator('#trial')).toContainText('14 days free');
        await expect(page.locator('#trial')).toContainText('those 14 days start after endorsement');
        await expect(page.locator('#trial')).toContainText('Signing up is not being approved');

        // An agency never gets its own domain: the page says so.
        await expect(page.locator('#agencies')).toContainText('there is no domain to buy or point');
    });

    test('the features page is apex-only, and the site speaks three languages', async ({ page }) => {
        // A shop's host must not serve the software's own page.
        const shop = await page.request.get(TENANT_URL + '/features', {
            headers: { Accept: 'text/html' },
            maxRedirects: 0,
        });
        expect(shop.status()).toBe(404);

        // French.
        await page.goto(`${APEX_URL}/features?lang=french`, { waitUntil: 'domcontentloaded' });
        await expect(page.locator('#agencies')).toContainText('Pour les agences de livraison');

        // Arabic, right to left.
        await page.goto(`${APEX_URL}/features?lang=arabic`, { waitUntil: 'domcontentloaded' });
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        await expect(page.locator('#agencies')).toContainText('لوكالات التوصيل');
    });

    test('the agency signup tabs its instructions on a phone, and not on a desk', async ({ page }) => {
        const form = '[data-agency-signup]';
        const need = '[data-agency-onboarding]';

        // Phone: two tabs — the form first, the onboarding checklist on the second.
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(`${APEX_URL}/agency/signup`, { waitUntil: 'domcontentloaded' });
        await expect(page.locator('[data-agency-tab="form"]')).toBeVisible();
        await expect(page.locator(form)).toBeVisible();
        await expect(page.locator(need)).toBeHidden();

        await page.locator('[data-agency-tab="need"]').click();
        await expect(page.locator(need)).toBeVisible();
        await expect(page.locator(form)).toBeHidden();

        const wide = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
        expect(wide, '/agency/signup scrolls sideways at 390 px').toBe(false);

        // Desk: both columns, no tab bar.
        await page.setViewportSize({ width: 1280, height: 900 });
        await page.goto(`${APEX_URL}/agency/signup`, { waitUntil: 'domcontentloaded' });
        await expect(page.locator('[data-agency-tab="form"]')).toBeHidden();
        await expect(page.locator(form)).toBeVisible();
        await expect(page.locator(need)).toBeVisible();
    });

    test('both pages fit a 390 px phone', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });

        for (const path of ['/', '/features']) {
            await page.goto(APEX_URL + path, { waitUntil: 'domcontentloaded' });
            const wide = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
            expect(wide, `${path} scrolls sideways at 390 px`).toBe(false);
        }
    });
});
