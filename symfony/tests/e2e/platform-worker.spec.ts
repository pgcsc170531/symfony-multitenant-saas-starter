import { test, expect } from '@playwright/test';
import { LANDLORD_URL, landlordLogin, landlordGoto } from './helpers';

/**
 * F7.3 — Platform worker: provisioning a business.
 * Depends on: F7.2
 * Legacy: application/controllers/Worker.php
 *
 * The console can register a business and queue it; this is the consumer that
 * turns the queue row into a database, a schema, an outlet and an owner who can
 * sign in. The two cases here drive the same provisioner the cron calls
 * (`app:tenant:work`) through the console's "Provision now" endpoint, so what
 * they prove is the real path, not a mock of it.
 *
 * Each run creates a throwaway business keyed `zz-test-*` and a real database
 * beside it. `tools/purge-test-tenants.sh` removes the registry rows; run
 *     docker compose exec db mysql -uroot -p… -e "DROP DATABASE sp_zz_test_…"
 * for the database it created.
 */
test.describe('F7.3 Platform worker commands', () => {
    /** The console's CSRF token, as the screen itself sends it. */
    async function csrf(page: import('@playwright/test').Page): Promise<string> {
        return await page.evaluate(() => (window as unknown as { APP?: { csrf?: string } }).APP?.csrf || '');
    }

    test('provisioning creates the database and the schema', async ({ page }) => {
        await landlordLogin(page);
        await landlordGoto(page, '/landlord/tenants');

        const key = `zz-test-w${Date.now().toString(36)}`;
        const token = await csrf(page);

        // 1. Register it the way the "Register" form does.
        const created = await page.request.post(`${LANDLORD_URL}/landlord/tenants/create`, {
            headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
            data: {
                tenant_key: key,
                name: `Worker Test ${key}`,
                plan_id: 0,
                contact_name: 'Wale Worker',
                contact_email: `${key}@example.test`,
                contact_phone: '08000000000',
                notes: 'created by platform-worker.spec'
            }
        });
        expect(created.ok()).toBe(true);
        const createdBody = await created.json();
        expect(createdBody.ok).toBe(true);
        const id = createdBody.data.id as number;
        expect(id).toBeGreaterThan(0);

        // The registration is a queue row and nothing else yet.
        await landlordGoto(page, `/landlord/tenant/${id}`);
        await expect(page.locator('[data-status]')).toHaveAttribute('data-status', 'requested');

        // 2. Provision it now — the same call the cron makes.
        const provisioned = await page.request.post(`${LANDLORD_URL}/landlord/tenants/provision/${id}`, {
            headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
            data: {}
        });
        expect(provisioned.ok()).toBe(true);
        const body = await provisioned.json();
        expect(body.ok).toBe(true);
        expect(body.data.state).toBe('active');
        expect(body.data.host).toBe(`${key}.localhost`);
        // A console-registered business has an owner with no password yet, so
        // the server generates one and says it exactly once.
        expect(typeof body.data.temp_password).toBe('string');
        expect(body.data.temp_password).toHaveLength(10);

        // Every step ran and said so, in order.
        const steps = (body.data.steps as Array<{ step: string; status: string }>).map((s) => s.step);
        expect(steps).toEqual([
            'create_database', 'load_schema', 'migrate', 'seed_identity',
            'verify', 'grant', 'domain', 'activate'
        ]);
        expect((body.data.steps as Array<{ status: string }>).every((s) => s.status === 'succeeded')).toBe(true);

        // 3. The business answers on its own hostname.
        const host = body.data.host as string;
        const login = await page.request.get(`http://${host}:8091/auth/login`, {
            headers: { Host: host },
            maxRedirects: 0
        });
        expect(login.status()).toBeLessThan(400);

        // 4. The tenant page now reads active.
        await landlordGoto(page, `/landlord/tenant/${id}`);
        await expect(page.locator('[data-status]')).toHaveAttribute('data-status', 'active');
    });

    test('a business that is already live is not provisioned again', async ({ page }) => {
        await landlordLogin(page);
        await landlordGoto(page, '/landlord/tenants');

        const key = `zz-test-w${Date.now().toString(36)}b`;
        const token = await csrf(page);

        const created = await page.request.post(`${LANDLORD_URL}/landlord/tenants/create`, {
            headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
            data: { tenant_key: key, name: `Worker Twice ${key}`, plan_id: 0, contact_name: '', contact_email: '', contact_phone: '', notes: '' }
        });
        const id = (await created.json()).data.id as number;

        const first = await page.request.post(`${LANDLORD_URL}/landlord/tenants/provision/${id}`, {
            headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
            data: {}
        });
        expect(first.ok()).toBe(true);

        // Provisioning wipes and recreates the owner and the outlet, so a second
        // run on a live shop would destroy its access. It is refused, not retried.
        const second = await page.request.post(`${LANDLORD_URL}/landlord/tenants/provision/${id}`, {
            headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
            data: {}
        });
        expect(second.status()).toBe(500);
        const refused = await second.json();
        expect(refused.ok).toBe(false);
        expect(refused.message).toContain('already live');

        // …and the business is still active: a refused call changes nothing.
        await landlordGoto(page, `/landlord/tenant/${id}`);
        await expect(page.locator('[data-status]')).toHaveAttribute('data-status', 'active');
    });

    test('the jobs screen runs the billing ladder as a dry run', async ({ page }) => {
        await landlordLogin(page);
        await landlordGoto(page, '/landlord/jobs');

        // The rail entry is a real link now, not the muted "soon" placeholder.
        await expect(page.locator('#console-sidebar a[data-label="Provisioning"]')).toBeVisible();

        // The ladder is the same endpoint the command line uses. A dry run
        // answers with the businesses it would move and changes nothing.
        const token = await csrf(page);
        const dry = await page.request.post(`${LANDLORD_URL}/landlord/jobs/enforce`, {
            headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
            data: { live: false }
        });
        expect(dry.ok()).toBe(true);
        const body = await dry.json();
        expect(body.ok).toBe(true);
        expect(body.data.live).toBe(false);
        expect(typeof body.data.checked).toBe('number');
        expect(Array.isArray(body.data.actions)).toBe(true);
        expect(body.message).toContain('Nothing was written');

        // Every action names the rung it would take.
        for (const action of body.data.actions as Array<{ action: string; reason: string }>) {
            expect(['grace', 'suspend', 'resume', 'recovered']).toContain(action.action);
            expect(action.reason.length).toBeGreaterThan(0);
        }

        // …and the button on the screen prints the same verdict.
        await page.locator('[data-ladder-check]').click();
        await expect(page.locator('[data-ladder-verdict]')).toContainText('business(es)');
    });

    // Not built yet: the reminders (renewal / chase emails). The ladder that
    // suspends is in, and pinned by tests/Billing/BillingEnforcerTest.
    test.fixme('dunning sends the renewal and chase reminders once a day', async () => {
        // Needs: app:tenant:dunning.
    });
});
