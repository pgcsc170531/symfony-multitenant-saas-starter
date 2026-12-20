import { Page, expect, test } from '@playwright/test';
import dns from 'node:dns';

/**
 * Shared helpers for the backlog specs.
 *
 * The shop login is still CodeIgniter's (F0.1 moves it), so these helpers sign
 * in through the legacy form until that feature lands. Nothing here writes to
 * ci_sessions; it drives the browser exactly as an operator would.
 *
 * Tenant, landlord and apex are separated by HOSTNAME, never by port — the
 * whole Symfony app listens on 8091 and TenantSubscriber routes on the host:
 *
 *   http://demo.localhost:8091   the demo shop (session cookie sp_sess_demo)
 *   http://app.localhost:8091    the platform console (SP_LANDLORD_HOSTS)
 *   http://localhost:8091        the bare/apex host (marketing + signup)
 *
 * Chromium resolves `*.localhost` per RFC 6761, but Node (which powers
 * `page.request` / the `request` fixture) does not on this WSL box and throws
 * `getaddrinfo ENOTFOUND demo.localhost`. Map loopback names in this process
 * only; the Host header stays unchanged, so the app still sees the real
 * subdomain.
 */
export const TENANT_URL = (process.env.E2E_TENANT_URL || 'http://demo.localhost:8091').replace(/\/$/, '');
export const LANDLORD_URL = (process.env.E2E_LANDLORD_URL || 'http://app.localhost:8091').replace(/\/$/, '');
export const APEX_URL = (process.env.E2E_APEX_URL || 'http://localhost:8091').replace(/\/$/, '');
const nodeLookup = dns.lookup.bind(dns);
(dns as unknown as { lookup: (...args: unknown[]) => unknown }).lookup = function (
    hostname: string,
    options?: unknown,
    callback?: unknown
) {
    const opts = typeof options === 'function' ? undefined : options;
    const cb = typeof options === 'function' ? options : callback;
    const host = typeof hostname === 'string' && hostname.endsWith('.localhost')
        ? '127.0.0.1'
        : hostname;

    return (nodeLookup as (...args: unknown[]) => unknown)(host, opts, cb);
};
const promisesLookup = dns.promises.lookup.bind(dns.promises);
(dns.promises as unknown as { lookup: (...args: unknown[]) => unknown }).lookup = function (
    hostname: string,
    options?: unknown
) {
    const host = typeof hostname === 'string' && hostname.endsWith('.localhost')
        ? '127.0.0.1'
        : hostname;

    return (promisesLookup as (...args: unknown[]) => unknown)(host, options);
};

export async function goto(page: Page, path: string): Promise<void> {
    const response = await page.goto(path, { waitUntil: 'domcontentloaded' });

    expect(response, `no HTTP response for ${path}`).not.toBeNull();
    expect(response!.status(), `unexpected status for ${path}`).toBeLessThan(500);
}

/**
 * Sign in as a shop operator. Skips the spec when credentials are not set, so a
 * bare `npm run test:e2e` reports the cases as skipped rather than failing on CI
 * without a seeded tenant.
 */
export async function login(page: Page): Promise<void> {
    const email = process.env.E2E_EMAIL;
    const password = process.env.E2E_PASSWORD;

    if (!email || !password) {
        test.skip(true, 'Set E2E_EMAIL and E2E_PASSWORD to run authenticated specs.');
    }

    await page.goto('/auth/login', { waitUntil: 'domcontentloaded' });
    await page.locator('input[name="email"]').fill(email!);
    await page.locator('input[name="password"]').fill(password!);

    await Promise.all([
        page.waitForURL(/dashboard/, { timeout: 15_000 }),
        page.locator('button[type="submit"]').click(),
    ]);

    await dismissAdminModal(page);
}

/**
 * Admins get the business-notifications modal once per session on the
 * dashboard (AGENTS.md §7.2). It is a fixed overlay, so the helper closes it
 * after sign-in; specs that test the modal open it again from the bell.
 */
async function dismissAdminModal(page: Page): Promise<void> {
    const close = page.locator('div[x-show="notifOpen"] button', { hasText: '✕' });

    try {
        await close.waitFor({ state: 'visible', timeout: 1_500 });
        await close.click();
    } catch {
        // No modal (non-admin, or already dismissed in this session).
    }
}

/** Navigate the console/vendor surface — a different host, same port. */
export async function landlordGoto(page: Page, path: string): Promise<void> {
    const response = await page.goto(LANDLORD_URL + path, { waitUntil: 'domcontentloaded' });

    expect(response, `no HTTP response for ${LANDLORD_URL}${path}`).not.toBeNull();
    expect(response!.status(), `unexpected status for ${LANDLORD_URL}${path}`).toBeLessThan(500);
}

/** Navigate the public apex host (marketing + signup) — bare domain. */
export async function apexGoto(page: Page, path: string): Promise<void> {
    const response = await page.goto(APEX_URL + path, { waitUntil: 'domcontentloaded' });

    expect(response, `no HTTP response for ${APEX_URL}${path}`).not.toBeNull();
    expect(response!.status(), `unexpected status for ${APEX_URL}${path}`).toBeLessThan(500);
}

/** Sign in to the vendor console (app.localhost, separate operator cookie). */
export async function landlordLogin(page: Page): Promise<void> {
    const email = process.env.E2E_LANDLORD_EMAIL;
    const password = process.env.E2E_LANDLORD_PASSWORD;

    if (!email || !password) {
        test.skip(true, 'Set E2E_LANDLORD_EMAIL and E2E_LANDLORD_PASSWORD to run console specs.');
    }

    await page.goto(LANDLORD_URL + '/landlord/login', { waitUntil: 'domcontentloaded' });
    await page.locator('input[name="email"]').fill(email!);
    await page.locator('input[name="password"]').fill(password!);

    await Promise.all([
        page.waitForURL(/landlord\/dashboard/, { timeout: 15_000 }),
        page.locator('button[type="submit"]').click(),
    ]);
}

/** Assert the JSON envelope shape from 01-CONVENTIONS.md section 2. */
export async function expectEnvelope(page: Page, path: string): Promise<void> {
    const response = await page.request.get(path);
    const body = await response.json();

    expect(body, `${path} did not answer the JSON envelope`).toHaveProperty('ok');
    expect(typeof body.ok).toBe('boolean');
    expect(body).toHaveProperty('message');
}
