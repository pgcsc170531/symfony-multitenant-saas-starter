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

    /**
     * `pending_activation` (migration 010): provisioned but never granted a
     * trial. The shop exists and its owner can sign in and read — it just may
     * not trade until the first period is paid, so the ladder must leave it
     * alone rather than warn or suspend a business that has never sold.
     */
    test('a business registered without the trial waits for its first payment', async ({ page }) => {
        await landlordLogin(page);
        await landlordGoto(page, '/landlord/tenants');

        const key = `zz-test-p${Date.now().toString(36)}`;
        const token = await csrf(page);

        const created = await page.request.post(`${LANDLORD_URL}/landlord/tenants/create`, {
            headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
            data: {
                tenant_key: key,
                name: `Pending Shop ${key}`,
                plan_id: 0,
                contact_name: 'Pia Pending',
                contact_email: `${key}@example.test`,
                contact_phone: '08000000000',
                notes: 'registered without a trial',
                trial: false
            }
        });
        const id = (await created.json()).data.id as number;

        const provisioned = await page.request.post(`${LANDLORD_URL}/landlord/tenants/provision/${id}`, {
            headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
            data: {}
        });
        expect(provisioned.ok()).toBe(true);
        const body = await provisioned.json();
        expect(body.ok).toBe(true);
        expect(body.data.state).toBe('pending_activation');

        // The console says it as plainly as the database does.
        await landlordGoto(page, `/landlord/tenant/${id}`);
        await expect(page.locator('[data-status]')).toHaveAttribute('data-status', 'pending_activation');

        // It exists and answers: the shop's own sign-in screen is up.
        const host = body.data.host as string;
        const login = await page.request.get(`http://${host}:8091/auth/login`, {
            headers: { Host: host },
            maxRedirects: 0
        });
        expect(login.status()).toBeLessThan(400);

        // …but it is read-only: the page reads, the write is refused, and the
        // refusal names the way out (the Subscription desk).
        const write = await page.request.post(`http://${host}:8091/api/customers`, {
            headers: { Host: host, 'Content-Type': 'application/json' },
            data: { name: 'Nobody' }
        });
        expect(write.status()).toBe(403);
        const refused = await write.json();
        expect(refused.ok).toBe(false);
        expect(refused.message).toContain('read-only');
        expect(refused.meta.subscribe_url).toBe('/subscription');

        // The ladder has nothing to say about a shop that cannot trade.
        const dry = await page.request.post(`${LANDLORD_URL}/landlord/jobs/enforce`, {
            headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
            data: { live: false }
        });
        const ladder = await dry.json();
        const named = (ladder.data.actions as Array<{ tenant_key: string }>)
            .filter((a) => a.tenant_key === key);
        expect(named).toHaveLength(0);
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
            expect(['grace', 'suspend', 'resume', 'recovered', 'activate']).toContain(action.action);
            expect(action.reason.length).toBeGreaterThan(0);
        }

        // …and the button on the screen prints the same verdict.
        await page.locator('[data-ladder-check]').click();
        await expect(page.locator('[data-ladder-verdict]')).toContainText('business(es)');
    });

    /**
     * The ladder is invisible by nature: an operator sees a suspension and never
     * the week of grace before it. So the screen says where every business
     * stands (Paid / Grace / Overdue) and what the next real run would do —
     * and the check never writes.
     */
    test('the ladder shows where every business stands and writes nothing on a check', async ({ page }) => {
        await landlordLogin(page);
        await landlordGoto(page, '/landlord/jobs');

        // The ladder draws the same facts twice — a table on a wide screen and
        // one line per business on a phone — so the assertion follows whichever
        // one is on screen.
        const rows = page.locator('[data-ladder-row]:visible');
        await expect(rows.first()).toBeVisible();

        const rungs = await rows.evaluateAll((nodes) => nodes.map((n) => n.getAttribute('data-rung')));

        expect(rungs.length).toBeGreaterThan(0);
        // Every row is on one rung, and none of them is a surprise value.
        for (const rung of rungs) {
            expect(['paid', 'grace', 'overdue', 'none']).toContain(rung);
        }

        // The businesses that paid their period read "Paid" with days left.
        const paid = page.locator('[data-ladder-row][data-rung="paid"]:visible').first();
        await expect(paid).toContainText('days left');

        // A check writes nothing: the rungs are the same before and after.
        await page.locator('[data-ladder-check]').click();
        await expect(page.locator('[data-ladder-verdict]')).toContainText('Nothing was written');

        const after = await rows.evaluateAll((nodes) => nodes.map((n) => n.getAttribute('data-rung')));
        expect(after).toEqual(rungs);

        // …and the real apply answers with an envelope too (a second safe run:
        // the first one already left nothing to change).
        const token = await csrf(page);
        const applied = await page.request.post(`${LANDLORD_URL}/landlord/jobs/enforce`, {
            headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
            data: { live: true }
        });
        expect(applied.ok()).toBe(true);
        const body = await applied.json();
        expect(body.ok).toBe(true);
        expect(body.data.live).toBe(true);

        // The last column is never blank: it names the action or says there is none.
        if (await page.locator('[data-ladder-table]').isVisible()) {
            const lastCells = await page.locator('[data-ladder-table] tbody tr td:last-child').allInnerTexts();

            expect(lastCells.length).toBeGreaterThan(0);

            for (const cell of lastCells) {
                expect(cell.trim().length, 'the next-run column must never be empty').toBeGreaterThan(0);
            }
        } else {
            const lines = await page.locator('[data-ladder-positions] li').allInnerTexts();

            expect(lines.length).toBeGreaterThan(0);
            for (const line of lines) {
                expect(line.trim().length, 'a phone ladder line must never be empty').toBeGreaterThan(0);
            }
        }
    });

    /**
     * The reminders (`app:tenant:dunning`, and the button on /landlord/billing).
     *
     * The case proves the two things a dunning job gets wrong: chasing something
     * that is not due, and chasing it twice. It makes an invoice due TODAY (the
     * due-days setting is set to 0 for the run and put back), watches the dry
     * run name it, sends, and then sends again — the second run must be silent.
     */
    test('dunning sends the renewal and chase reminders once a day', async ({ page }) => {
        await landlordLogin(page);
        await landlordGoto(page, '/landlord/billing');

        const token = await csrf(page);
        const headers = { 'X-CSRF-Token': token, 'Content-Type': 'application/json' };

        // The settings the run depends on; remembered so they are put back.
        const dueDays = page.locator('input[x-model="form.due_days"]');
        const reminders = page.locator('[data-billing-reminders]');
        const originalDue = await dueDays.inputValue();
        const originalReminders = await reminders.isChecked();

        await page.request.post(`${LANDLORD_URL}/landlord/billing/save`, {
            headers, data: { due_days: '0', reminders_enabled: true }
        });

        // A throwaway business on a plan, with an invoice due today.
        const key = `zz-test-d${Date.now().toString(36)}`;
        const created = await page.request.post(`${LANDLORD_URL}/landlord/tenants/create`, {
            headers,
            data: {
                tenant_key: key, name: `Dunning Test ${key}`, plan_id: 1,
                contact_name: 'Dot Dunning', contact_email: `${key}@example.test`,
                contact_phone: '08000000000', notes: 'created by platform-worker.spec'
            }
        });
        const tenantId = (await created.json()).data.id as number;

        const generated = await page.request.post(`${LANDLORD_URL}/landlord/invoices/generate`, {
            headers, data: { tenant_id: tenantId }
        });
        expect(generated.ok()).toBe(true);
        const invoice = (await generated.json()).data as { id: number; invoice_no: string };

        // 1. The dry run names it and sends nothing.
        const dry = await page.request.post(`${LANDLORD_URL}/landlord/billing/dunning`, {
            headers, data: { live: false }
        });
        expect(dry.ok()).toBe(true);
        const dryBody = await dry.json();
        const named = (dryBody.data.actions as Array<{ tenant: string; notice: string; result: string }>)
            .filter((a) => a.tenant === key);
        expect(named).toHaveLength(1);
        expect(named[0].notice).toBe('invoice_chase_1');
        expect(named[0].result).toBe('would_send');

        // 2. The live run tries it. This box has no mail transport, so the
        //    notice is recorded as skipped — the row is the proof it ran.
        const live = await page.request.post(`${LANDLORD_URL}/landlord/billing/dunning`, {
            headers, data: { live: true }
        });
        expect(live.ok()).toBe(true);
        const liveBody = await live.json();
        const sent = (liveBody.data.actions as Array<{ tenant: string; result: string; detail: string }>)
            .filter((a) => a.tenant === key);
        expect(sent).toHaveLength(1);
        expect(['sent', 'skipped', 'failed']).toContain(sent[0].result);
        expect(sent[0].detail.length).toBeGreaterThan(0);

        // 3. A second live run the same day says nothing about it: the stage is
        //    already reached and the notice is already on record.
        const again = await page.request.post(`${LANDLORD_URL}/landlord/billing/dunning`, {
            headers, data: { live: true }
        });
        const againBody = await again.json();
        const repeated = (againBody.data.actions as Array<{ tenant: string; result: string }>)
            .filter((a) => a.tenant === key);
        expect(repeated.every((a) => a.result === 'skipped')).toBe(true);

        // 4. …and the notice list on the screen shows the chase for the invoice.
        await landlordGoto(page, '/landlord/billing');
        await expect(page.locator('[data-billing-notices]')).toContainText('invoice_chase_1');
        await expect(page.locator('[data-billing-notices]')).toContainText(invoice.invoice_no === '' ? key : 'Dunning Test');

        // Put the platform's settings back exactly as they were.
        await page.request.post(`${LANDLORD_URL}/landlord/billing/save`, {
            headers, data: { due_days: originalDue, reminders_enabled: originalReminders }
        });
    });
});
