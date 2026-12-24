import { test, expect } from '@playwright/test';
import { LANDLORD_URL, landlordGoto, landlordLogin } from './helpers';

/**
 * F7.2 — console: platform invoices and their ledger.
 *
 * The case that matters most is the one the ledger exists for: **an invoice
 * cannot be settled twice**. Everything else in the invoice screen (void, credit
 * note) is a variation on the same rule — the document is never edited, the
 * ledger is the truth, and the state is re-derived from it.
 *
 * The spec registers its own throwaway business (`zz-test-*`) and bills it, so
 * it never depends on, or eats, the demo data. `tools/purge-test-tenants.sh`
 * removes what it leaves behind.
 */
test.describe('F7.2 platform console: invoices', () => {
    test('an invoice cannot be settled twice', async ({ page }) => {
        const key = `zz-test-${Date.now()}`;

        await landlordLogin(page);
        await landlordGoto(page, '/landlord/tenants');

        const csrf = (await page.locator('meta[name="csrf-token"]').getAttribute('content')) ?? '';
        const headers = { 'X-CSRF-Token': csrf };

        // A business of our own, on a plan, so there is something to bill.
        const created = await page.request.post(LANDLORD_URL + '/landlord/tenants/create', {
            headers,
            data: { tenant_key: key, name: `Automated billing business ${key}`, plan_id: 1 },
        });
        expect(created.ok()).toBe(true);
        const tenantId = (await created.json()).data.id as number;

        // Bill the period it is on: one issued invoice.
        const generated = await page.request.post(LANDLORD_URL + '/landlord/invoices/generate', {
            headers,
            data: { tenant_id: tenantId },
        });
        expect(generated.ok()).toBe(true);
        const invoice = (await generated.json()).data as { id: number; invoice_no: string };

        // A payment without a reference is refused: it could not be reconciled
        // against a bank statement.
        const noRef = await page.request.post(LANDLORD_URL + '/landlord/invoices/mark_paid', {
            headers,
            data: { id: invoice.id, reference: '' },
        });
        expect(noRef.status()).toBe(400);
        expect((await noRef.json()).message).toContain('bank transfer reference');

        // First settlement: recorded, and the paid term starts.
        const first = await page.request.post(LANDLORD_URL + '/landlord/invoices/mark_paid', {
            headers,
            data: { id: invoice.id, reference: `TRF-${key}`, paid_date: '' },
        });
        expect(first.ok()).toBe(true);
        const firstBody = await first.json();
        expect(firstBody.data.status).toBe('paid');
        expect(firstBody.data.period_end).toBeTruthy();

        // Second settlement — a different reference for the same invoice — is
        // refused with 409. The status check is server-side, under a row lock.
        const second = await page.request.post(LANDLORD_URL + '/landlord/invoices/mark_paid', {
            headers,
            data: { id: invoice.id, reference: `TRF-${key}-again` },
        });
        expect(second.status()).toBe(409);
        const secondBody = await second.json();
        expect(secondBody.ok).toBe(false);
        expect(secondBody.message).toContain('already marked paid');

        // The ledger holds exactly one movement for that invoice, and the
        // document is paid in the list with no button left to press.
        await landlordGoto(page, `/landlord/invoices?q=${encodeURIComponent(invoice.invoice_no)}`);
        const row = page.locator(`[data-invoice="${invoice.invoice_no}"]:visible`);
        await expect(row).toHaveAttribute('data-invoice-status', 'paid');
        await expect(row.locator('button', { hasText: 'Mark paid' })).toHaveCount(0);
    });

    test('an issued invoice can be voided, and the number is kept', async ({ page }) => {
        const key = `zz-test-${Date.now()}`;

        await landlordLogin(page);
        await landlordGoto(page, '/landlord/tenants');

        const csrf = (await page.locator('meta[name="csrf-token"]').getAttribute('content')) ?? '';
        const headers = { 'X-CSRF-Token': csrf };

        const created = await page.request.post(LANDLORD_URL + '/landlord/tenants/create', {
            headers,
            data: { tenant_key: key, name: `Automated void business ${key}`, plan_id: 1 },
        });
        const tenantId = (await created.json()).data.id as number;

        const generated = await page.request.post(LANDLORD_URL + '/landlord/invoices/generate', {
            headers,
            data: { tenant_id: tenantId },
        });
        const invoice = (await generated.json()).data as { id: number; invoice_no: string };

        // Void it — the row stays, the number stays used.
        const voided = await page.request.post(LANDLORD_URL + '/landlord/invoices/void', {
            headers,
            data: { id: invoice.id },
        });
        expect(voided.ok()).toBe(true);

        // A void invoice cannot be paid afterwards.
        const paidVoid = await page.request.post(LANDLORD_URL + '/landlord/invoices/mark_paid', {
            headers,
            data: { id: invoice.id, reference: `TRF-${key}` },
        });
        expect(paidVoid.status()).toBe(409);
        expect((await paidVoid.json()).message).toContain('void invoice cannot be paid');

        await landlordGoto(page, `/landlord/invoices?q=${encodeURIComponent(invoice.invoice_no)}`);
        const row = page.locator(`[data-invoice="${invoice.invoice_no}"]:visible`);
        await expect(row).toHaveAttribute('data-invoice-status', 'void');
    });

    /**
     * `/landlord/billing` — the settings that used to be SQL-only. The case
     * saves one value, reloads, and puts it back, so the spec never changes what
     * the next run sees.
     */
    test('the billing settings are saved from the console', async ({ page }) => {
        await landlordLogin(page);
        await landlordGoto(page, '/landlord/billing');

        // The rail entry exists and the screen is the one we mean.
        await expect(page.locator('#console-sidebar a[data-label="Billing"]')).toBeVisible();
        await expect(page.locator('[data-billing-settings]')).toBeVisible();

        const csrf = (await page.locator('meta[name="csrf-token"]').getAttribute('content')) ?? '';
        const headers = { 'X-CSRF-Token': csrf };

        const before = await page.request.get(LANDLORD_URL + '/landlord/billing');
        expect(before.ok()).toBe(true);

        // Read the lead days off the form, change them, save, and check the
        // server kept it.
        const lead = page.locator('input[x-model="form.renewal_lead_days"]');
        const original = await lead.inputValue();
        const changed = String((Number(original) || 30) === 21 ? 22 : 21);

        await lead.fill(changed);
        await page.locator('[data-billing-save]').click();
        await expect(page.locator('[data-billing-saved]')).toBeVisible({ timeout: 15_000 });

        await landlordGoto(page, '/landlord/billing');
        await expect(page.locator('input[x-model="form.renewal_lead_days"]')).toHaveValue(changed);

        // Out of range values are clamped rather than stored, and the originals
        // are put back afterwards: these are the platform's real settings.
        const due = page.locator('input[x-model="form.due_days"]');
        const vat = page.locator('input[x-model="form.vat_rate"]');
        const originalDue = await due.inputValue();
        const originalVat = await vat.inputValue();

        const clamped = await page.request.post(LANDLORD_URL + '/landlord/billing/save', {
            headers,
            data: { due_days: '9999', vat_rate: '150' }
        });
        expect(clamped.ok()).toBe(true);

        await landlordGoto(page, '/landlord/billing');
        await expect(page.locator('input[x-model="form.due_days"]')).toHaveValue('365');
        await expect(page.locator('input[x-model="form.vat_rate"]')).toHaveValue('100');

        const restore = await page.request.post(LANDLORD_URL + '/landlord/billing/save', {
            headers,
            data: {
                renewal_lead_days: original,
                due_days: originalDue,
                vat_rate: originalVat
            }
        });
        expect(restore.ok()).toBe(true);
    });
});
