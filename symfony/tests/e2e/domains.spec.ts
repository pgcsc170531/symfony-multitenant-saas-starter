import { test, expect } from '@playwright/test';
import { APEX_URL, goto, landlordGoto, landlordLogin, login } from './helpers';

/**
 * 08 — Settings → Domains (D1, no certificates yet).
 *
 * What has to hold, on a real screen:
 *   • the platform address is shown as a fact, always on;
 *   • a domain the owner types is added as `pending` and does NOT serve the shop
 *     until its DNS answers (a pending host is a 404, not a half-working shop);
 *   • the screen spells out the one DNS record to create;
 *   • a host that already belongs to another business is refused (409);
 *   • a platform host is refused (it can never be somebody's domain).
 *
 * The test leaves ONE pending host behind (`zz-e2e-domains.example.test`) and is
 * idempotent: running it again finds that row and asserts the same facts. A
 * domain that served customers must be detached by an operator — the screen
 * deliberately has no Delete.
 */
test.describe('08 Custom domains', () => {
    test('the screen shows the platform address', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/domains');

        await expect(page.getByRole('heading', { name: 'Domains', level: 1 })).toBeVisible();
        await expect(page.locator('[data-platform-host]')).toContainText('.localhost');
        await expect(page.locator('[data-domain-add]')).toBeVisible();
    });

    test('a domain is added as pending, does not serve, and shows its DNS record', async ({ page }) => {
        const host = 'zz-e2e-domains.example.test';

        await login(page);
        await goto(page, '/setting/domains');

        await page.locator('[data-domain-host-input]').fill(host);
        await page.locator('[data-domain-add]').click();

        // The screen reloads itself half a second after a successful add, which
        // would wipe the message the next step reads. Go there ourselves, once.
        await page.waitForTimeout(900);
        await goto(page, '/setting/domains');

        const row = page.locator(`[data-domain-row][data-domain="${host}"]`);
        await expect(row).toBeVisible();
        await expect(row).toHaveAttribute('data-domain-status', 'pending');

        // The record to create, for a subdomain: a CNAME to the platform host.
        await expect(row.locator('[data-domain-dns-value]')).toContainText('demo.localhost');

        // Pending means it does not serve the shop yet. The host does not
        // resolve on this machine, so the request goes to the app with the
        // Host header set — exactly what nginx would pass.
        const pending = await page.request.get('http://localhost:8091/', {
            headers: { Host: host },
            failOnStatusCode: false,
        });
        expect(pending.status()).toBe(404);

        // Checking now says what it saw, in place, and stays pending.
        await row.locator('[data-domain-check]').click();
        await expect(page.locator('[data-domain-form-error]')).toContainText(/DNS|record|points/i);
        await expect(page.locator(`[data-domain-row][data-domain="${host}"]`)).toHaveAttribute('data-domain-status', 'pending');
    });

    test('a domain that belongs to another business is refused', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/domains');

        // acme.localhost is Acme Demo's host.
        await page.locator('[data-domain-host-input]').fill('acme.localhost');
        await page.locator('[data-domain-add]').click();

        await expect(page.locator('[data-domain-form-error]')).toContainText(/Salepoint|already/i);
    });

    /**
     * 08 §6 (D2) — the certificate, from the console's side.
     *
     * A hostname attached by an operator is served at once (`active`), so it is
     * the one case in which the on-demand TLS ask can be answered "yes" on this
     * stack. The ask is what Caddy calls before it talks to Let's Encrypt; a
     * hostname nobody verified must never get a "yes".
     *
     * Left behind on purpose (like the pending host above): `zz-e2e-tls.example.test`
     * stays attached to the demo business, and on a fresh database it becomes
     * that business's main address — an operator-visible fact, not a silent one.
     * Re-running finds the row and changes nothing.
     */
    test('the console attaches a domain, and on-demand TLS asks before any certificate', async ({ page }) => {
        const host = 'zz-e2e-tls.example.test';
        const attached = page.locator(`[data-console-domain="${host}"]`);

        await landlordLogin(page);
        await landlordGoto(page, '/landlord/tenants');
        await page.getByRole('link', { name: 'Demo Store' }).first().click();

        // The attach form refuses a duplicate, so a second run of this spec is
        // still a passing run.
        await page.locator('[data-console-domain-input]').fill(host);
        await page.locator('[data-console-domain-attach]').click();

        await expect(attached).toBeVisible({ timeout: 15_000 });
        await expect(attached).toHaveAttribute('data-console-domain-status', 'active');

        // A domain of its own has a certificate to report; the service says
        // nothing of its own (the wildcard covers it), so no chip is forced.
        await expect(attached.locator('[data-console-domain-ssl-chip]')).toBeVisible();

        // The ask endpoint: yes for this host, no for a pending one…
        const yes = await page.request.get(`${APEX_URL}/api/domains/allowed?domain=${host}`, { failOnStatusCode: false });
        expect(yes.status()).toBe(200);

        const pending = await page.request.get(`${APEX_URL}/api/domains/allowed?domain=zz-e2e-domains.example.test`, { failOnStatusCode: false });
        expect(pending.status()).toBe(404);

        // …no for a platform host (the wildcard's business), and no for noise.
        const platform = await page.request.get(`${APEX_URL}/api/domains/allowed?domain=demo.localhost`, { failOnStatusCode: false });
        expect(platform.status()).toBe(404);

        const noise = await page.request.get(`${APEX_URL}/api/domains/allowed?domain=not%20a%20host`, { failOnStatusCode: false });
        expect(noise.status()).toBe(404);

        // Asking for the certificate puts the domain back in the queue for the
        // next `app:domains:verify` run — never straight to `issued`: the app
        // cannot issue one, it can only look.
        await attached.locator('[data-console-domain-ssl-retry]').click();
        await page.reload({ waitUntil: 'domcontentloaded' });

        await expect(page.locator(`[data-console-domain="${host}"]`))
            .toHaveAttribute('data-console-domain-ssl', 'pending');
    });

    /**
     * 08 §7 (D3) — the console's bulk attach: the migrated customers arrive as
     * a list, so a list is what the operator pastes. Every line is answered,
     * including the refused ones — a report that only names the successes makes
     * the operator guess which three did not go in.
     */
    test('the console attaches a pasted list of domains and reports every line', async ({ page }) => {
        await landlordLogin(page);
        await landlordGoto(page, '/landlord/domains');

        await expect(page.locator('[data-console-domain-bulk]')).toBeVisible();

        const lines = [
            '# migrated from the spreadsheet',
            'zz-e2e-bulk-1.example.test  acme',
            'zz-e2e-bulk-2.example.test, demo',
            'zz-e2e-bulk-1.example.test  acme',      // already attached
            'zz-e2e-bulk-3.example.test  nobody-here', // no such business
            'app.localhost  demo',                     // a Salepoint address
            'orphan.example.test',                     // no business given
        ].join('\n');

        await page.locator('[data-console-domain-lines]').fill(lines);
        await page.locator('[data-console-domain-bulk-submit]').click();

        // One verdict per line, in order, and the refusals say why. The first
        // two lines are `attached` on a fresh database and `exists` on a repeat
        // — both say the domain is on the business, which is the fact asserted.
        const results = page.locator('[data-console-domain-result]');
        await expect(results).toHaveCount(6, { timeout: 15_000 });

        const verdicts = await results.evaluateAll((rows) => rows.map((r) => r.getAttribute('data-console-domain-result')));

        expect(['attached', 'exists']).toContain(verdicts[0]);
        expect(['attached', 'exists']).toContain(verdicts[1]);
        expect(verdicts.slice(2)).toEqual(['exists', 'no_tenant', 'platform', 'no_key']);

        // The domain is really attached: it reads back on the business page…
        await landlordGoto(page, '/landlord/tenants');
        await page.getByRole('link', { name: 'Acme Demo' }).first().click();
        await expect(page.locator('[data-console-domain="zz-e2e-bulk-1.example.test"]')).toBeVisible();

        // …and is still pending: attaching is not a claim that it works yet.
        await expect(page.locator('[data-console-domain="zz-e2e-bulk-1.example.test"]'))
            .toHaveAttribute('data-console-domain-status', 'pending');
    });

    test('a platform host cannot be claimed', async ({ page }) => {
        await login(page);
        await goto(page, '/setting/domains');

        await page.locator('[data-domain-host-input]').fill('app.localhost');
        await page.locator('[data-domain-add]').click();

        await expect(page.locator('[data-domain-form-error]')).toContainText(/Salepoint/i);
    });
});
