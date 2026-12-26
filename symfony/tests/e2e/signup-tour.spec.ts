import { test, expect, Page } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { APEX_URL, LANDLORD_URL, landlordGoto, landlordLogin } from './helpers';

/**
 * A WALKTHROUGH, not a regression test.
 *
 * A new visitor arrives on the Salepoint website and ends up with a shop that
 * has its own address, its own login and its own dashboard. This spec is that
 * journey, one caption per step, with a screenshot of every screen so the walk
 * can be reviewed afterwards:
 *
 *   E2E_TOUR=1 E2E_SLOWMO=700 npx playwright test tests/e2e/signup-tour.spec.ts \
 *       --project=chromium --workers=1
 *
 * `E2E_TOUR=1` opens a real browser window and slows every action down (see
 * playwright.config.ts). Without it the same spec still passes headless — it
 * just runs at full speed and nobody sees it.
 *
 * ONE PORT: every URL is built from helpers (`APEX_URL`, `LANDLORD_URL`); the
 * new shop's host comes from the signup itself and is given the same port.
 *
 * The business it creates (`zz-test-tour-*`) is left behind on purpose so it can
 * be looked at. `tools/purge-test-tenants.sh` removes it.
 */

const PORT = new URL(APEX_URL).port || '80';
const SHOTS = path.resolve(__dirname, '..', '..', 'test-results', 'signup-tour');

/** A running commentary bar at the bottom of the page, so a watcher can follow. */
async function caption(page: Page, step: number, text: string): Promise<void> {
    await page.evaluate(({ step, text }) => {
        let bar = document.getElementById('tour-caption');

        if (!bar) {
            bar = document.createElement('div');
            bar.id = 'tour-caption';
            bar.style.cssText = 'position:fixed;inset:auto 0 0 0;z-index:2147483647;'
                + 'background:#0f172a;color:#fff;font:600 15px/1.5 system-ui,sans-serif;'
                + 'padding:14px 22px;border-top:3px solid #0d9488;';
            document.body.appendChild(bar);
        }

        bar.textContent = `Step ${step} · ${text}`;
    }, { step, text });
}

let shot = 0;

async function look(page: Page, name: string): Promise<void> {
    fs.mkdirSync(SHOTS, { recursive: true });
    shot += 1;
    await page.screenshot({
        path: path.join(SHOTS, `${String(shot).padStart(2, '0')}-${name}.png`),
        fullPage: false
    });
}

/** Give the watcher long enough to read before the next step. */
async function breathe(page: Page, ms = 900): Promise<void> {
    await page.waitForTimeout(ms);
}

test.describe('A visitor signs up', () => {
    test('from the signup page to a live shop, step by step', async ({ page }) => {
        test.setTimeout(300_000);

        const key = `zz-test-tour-${Date.now().toString(36).slice(-4)}`;
        const email = `${key}@example.invalid`;
        const password = 'secret123';

        // ── 1. The visitor arrives at the Salepoint website (the apex). ────
        await page.goto(`${APEX_URL}/`, { waitUntil: 'networkidle' });
        await caption(page, 1, `${APEX_URL}/ — the Salepoint website. One port, three hosts: this is the apex, the product's own site.`);
        await look(page, 'website');
        await breathe(page, 1800);

        // ── 2. "Start free trial" opens the signup page. ────────────────────
        await caption(page, 2, 'Pressing "Start free trial" opens the signup form — the only public page that creates a business.');
        // At 390 px the header's copy of the link is inside the collapsed menu,
        // so click the one the visitor can actually see (the hero button).
        await page.locator('a[href="/signup"]:visible').first().click();
        await page.waitForURL(/\/signup$/, { timeout: 30_000 });
        await page.waitForLoadState('networkidle');
        await caption(page, 3, `${APEX_URL}/signup — one screen, six fields, one button.`);
        await look(page, 'signup-page');
        await breathe(page, 1400);

        // ── 2. They type the business name… ───────────────────────────────
        await page.locator('#business_name').pressSequentially('Hilltop Chemist', { delay: 45 });
        await caption(page, 4, 'Typing the business name — the shop address fills itself in from the name.');
        await look(page, 'name-typed');
        await breathe(page, 1200);

        // ── 3. …and the address is suggested for them. ────────────────────
        await expect(page.locator('#tenant_key')).toHaveValue('hilltop-chemist');
        await caption(page, 5, `Suggested address: "${'hilltop-chemist'}.localhost:${PORT}" — the owner can edit it, and then it stays theirs.`);

        // They prefer their own address: this is the one we keep.
        await page.locator('#tenant_key').fill(key);
        await look(page, 'address');
        await breathe(page, 1000);

        // ── 4. The rest of the form. ───────────────────────────────────────
        await page.locator('#owner_name').pressSequentially('Ada Okafor', { delay: 30 });
        await page.locator('#phone').pressSequentially('08012345678', { delay: 25 });
        await page.locator('#email').pressSequentially(email, { delay: 20 });
        await page.locator('#business_type').selectOption('pharmacy');
        await caption(page, 6, 'Owner, phone, sign-in email and shop type. "What do you sell?" only decides which screens open first.');
        await look(page, 'details');
        await breathe(page, 1200);

        // ── 5. The password. ───────────────────────────────────────────────
        await page.locator('#password').pressSequentially(password, { delay: 40 });
        await page.locator('#password_confirm').pressSequentially(password, { delay: 40 });
        await caption(page, 7, 'Password (six characters or more) and its repeat — the first administrator\'s credentials.');
        await look(page, 'password');
        await breathe(page, 900);

        // ── 6. Create my shop → the job is queued and provisioned. ─────────
        await caption(page, 8, 'Pressing "Create my shop": the business is queued first, then built immediately — database, tables, outlet, administrator.');
        await page.locator('[data-signup-submit]').click();

        // ── 7. The waiting page becomes "ready" (usually before it paints). ─
        await page.waitForURL(/\/signup\/received\?key=/, { timeout: 90_000 });
        await page.waitForLoadState('networkidle');
        await expect(page.locator('[data-signup-ready]')).toBeVisible({ timeout: 60_000 });
        await caption(page, 9, 'The shop is live. This is the waiting page — in the slow case it polls until the worker finishes.');
        await look(page, 'ready');
        await breathe(page, 1600);

        const host = (await page.locator('[data-signup-host]').innerText()).trim();

        // ── 8. Sign in to the new shop. ─────────────────────────────────────
        await caption(page, 10, `"Sign in to my shop" goes to ${host} — the new shop's own address, on the same port ${PORT}.`);
        await breathe(page, 1200);
        await page.locator('[data-signup-signin]').click();
        await page.waitForURL(new RegExp(`http://${host.replace(/\./g, '\\.')}:${PORT}/auth`), { timeout: 30_000 });
        await page.waitForLoadState('networkidle');
        await caption(page, 11, 'The new shop\'s own login screen — its name is the heading, not the platform\'s.');
        await look(page, 'shop-login');
        await breathe(page, 1200);

        await page.locator('input[name="email"]').pressSequentially(email, { delay: 20 });
        await page.locator('input[name="password"]').pressSequentially(password, { delay: 30 });
        await caption(page, 12, 'Signing in with the email and password the visitor just chose — no temporary password.');
        await look(page, 'login-filled');
        await breathe(page, 900);

        await page.locator('button[type="submit"]').click();
        await page.waitForURL(/dashboard/, { timeout: 40_000 });
        await page.waitForLoadState('networkidle');

        // A brand-new shop greets its owner with the admin notification modal.
        const modalClose = page.locator('div[x-show="notifOpen"] button', { hasText: '✕' });
        if (await modalClose.count()) {
            await caption(page, 13, 'A new shop opens with the business notifications modal (low stock, today\'s sales, outstanding credit).');
            await look(page, 'notifications');
            await breathe(page, 1500);
            await modalClose.first().click();
            await breathe(page, 600);
        }

        await caption(page, 14, 'The dashboard of a shop that is seconds old: one outlet, one category, nothing else invented.');
        await look(page, 'dashboard');
        await breathe(page, 1600);

        // ── 9. The trial and the bill, inside the shop. ─────────────────────
        await page.goto(`http://${host}:${PORT}/subscription`, { waitUntil: 'networkidle' });
        await caption(page, 15, 'The shop\'s own Subscription desk — the 14-day trial it is trading on, and how it pays when it ends.');
        await look(page, 'subscription');
        await breathe(page, 1500);

        // ── 10. The console sees the new business. ──────────────────────────
        await landlordLogin(page);
        await landlordGoto(page, `/landlord/tenants?q=${encodeURIComponent(key)}`);
        await caption(page, 16, 'The platform console — the new business, in the register, as the next morning\'s work.');
        await look(page, 'console-business');
        await breathe(page, 1400);

        await landlordGoto(page, '/landlord/jobs');
        await caption(page, 17, 'And its provisioning job, finished — the queue row that holds the truth of what happened.');
        await look(page, 'console-jobs');
        await breathe(page, 1200);

        // The walk ends with the facts a person needs to look again.
        await caption(
            page,
            18,
            `Done. Shop: http://${host}:${PORT} · sign in: ${email} / ${password} · console: ${LANDLORD_URL}`
        );
        await breathe(page, 2500);
    });
});
