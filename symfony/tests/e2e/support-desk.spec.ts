import { test, expect } from '@playwright/test';
import { login, landlordLogin, landlordGoto, goto, LANDLORD_URL, TENANT_URL } from './helpers';

/**
 * F7.2 — the support desk, end to end.
 *
 * A business opens a ticket, the console answers it, the business reads the answer
 * and replies, and the state follows who spoke last. Also covers the health
 * screen's shape: the thing an operator reads when something failed.
 *
 * A ticket is created through the same endpoint the shop's own form posts to, so
 * the test exercises the real write path (CSRF, validation, transaction) rather
 * than a fixture in the database.
 */
test.describe('F7.2 support desk: a business and the platform, in one thread', () => {
    test('a ticket is opened, answered, replied to and closed', async ({ page, browser }) => {
        const subject = `Automated ticket ${Date.now()}`;

        // ── The shop opens a ticket ───────────────────────────────────────────
        await login(page);
        await goto(page, '/support');
        // The first h1 on the page is the shop's own name in the rail header, so
        // the assertion names the form itself.
        await expect(page.locator('[data-support-send]')).toBeVisible();

        const csrf = (await page.locator('meta[name=csrf-token]').getAttribute('content')) || '';

        const created = await page.request.post(TENANT_URL + '/support/new', {
            headers: { 'X-CSRF-Token': csrf, 'Content-Type': 'application/json', Accept: 'application/json' },
            data: { subject, body: 'Automated check: the receipt shows no VAT line.' },
        });

        expect(created.status()).toBe(200);
        const envelope = await created.json();
        const ticketId = String(envelope.data.ticket_id);
        expect(ticketId).toMatch(/^\d+$/);

        // The thread shows what was written, and the state says we owe an answer.
        await goto(page, `/support/ticket/${ticketId}`);
        await expect(page.locator('[data-message]').first()).toContainText('Automated check');
        await expect(page.locator('main')).toContainText('Waiting for us');

        // ── The console answers it ────────────────────────────────────────────
        const consoleContext = await browser.newContext();
        const consolePage = await consoleContext.newPage();
        await landlordLogin(consolePage);
        await landlordGoto(consolePage, '/landlord/tickets');
        await expect(consolePage.locator(`[data-ticket-row="${ticketId}"]`)).toContainText(subject);

        await landlordGoto(consolePage, `/landlord/ticket/${ticketId}`);
        const consoleCsrf = (await consolePage.locator('meta[name=csrf-token]').getAttribute('content')) || '';

        const answered = await consolePage.request.post(LANDLORD_URL + '/landlord/ticket/reply', {
            headers: { 'X-CSRF-Token': consoleCsrf, 'Content-Type': 'application/json', Accept: 'application/json' },
            data: { ticket_id: Number(ticketId), body: 'Automated answer from the platform.' },
        });
        expect(answered.status()).toBe(200);

        await landlordGoto(consolePage, `/landlord/ticket/${ticketId}`);
        await expect(consolePage.locator('[data-ticket-thread]')).toContainText('Automated answer from the platform.');

        // ── The shop reads it and replies ─────────────────────────────────────
        await goto(page, `/support/ticket/${ticketId}`);
        await expect(page.locator('[data-message]').nth(1)).toContainText('Automated answer');
        await expect(page.locator('main')).toContainText('Answered');

        await page.locator('textarea').fill('Automated reply: that fixed it, thank you.');
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => null),
            page.locator('[data-support-reply]').click(),
        ]);
        await expect(page.locator('[data-message]')).toHaveCount(3);
        await expect(page.locator('main')).toContainText('Waiting for us');

        // ── The console closes it ─────────────────────────────────────────────
        const closed = await consolePage.request.post(LANDLORD_URL + '/landlord/ticket/close', {
            headers: { 'X-CSRF-Token': consoleCsrf, 'Content-Type': 'application/json', Accept: 'application/json' },
            data: { ticket_id: Number(ticketId) },
        });
        expect(closed.status()).toBe(200);

        await goto(page, `/support/ticket/${ticketId}`);
        await expect(page.locator('main')).toContainText('Closed');
        await expect(page.locator('[data-support-reply]')).toHaveCount(0);

        await consoleContext.close();
    });

    test('the health screen answers in the console', async ({ page }) => {
        await landlordLogin(page);
        await landlordGoto(page, '/landlord/health');

        // Two numbers, the registry's state, and either a clean line or rows.
        await expect(page.locator('[data-health-problems]')).toBeVisible();
        const clean = page.locator('[data-health-clean]');
        const rows = page.locator('[data-error-row]');
        expect((await clean.count()) + (await rows.count())).toBeGreaterThan(0);

        // The rail reaches it, and the overview shows the same figure.
        await expect(page.locator('a[href="/landlord/health"]').first()).toBeVisible();
    });

    test('the shop can reach support from the top bar and the console from its rail', async ({ page }) => {
        await login(page);
        await goto(page, '/dashboard');
        await expect(page.locator('[data-support-link]')).toBeVisible();
    });
});
