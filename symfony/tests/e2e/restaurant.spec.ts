import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import * as fs from 'fs';
import { goto, login } from './helpers';

/**
 * F5.5 — Restaurant running cost  (wave 5)
 * Legacy: application/controllers/Restaurant.php
 *
 * The kitchen records one sheet per outlet/day; the report groups the period by
 * category and day. Restaurant mode is switched through Business Profile, so
 * these cases serialise on a small file lock — the two browser projects run in
 * parallel workers and must not toggle the tenant setting under each other.
 */
const LOCK = '/tmp/salepoint-restaurant-mode.lock';

async function lock(): Promise<void> {
    const started = Date.now();

    while (true) {
        try {
            fs.writeFileSync(LOCK, String(process.pid), { flag: 'wx' });
            return;
        } catch (e) {
            try {
                const stat = fs.statSync(LOCK);
                if (Date.now() - stat.mtimeMs > 300_000) { fs.unlinkSync(LOCK); }
            } catch (ignored) { /* lock disappeared */ }

            if (Date.now() - started > 240_000) {
                throw new Error('timed out waiting for the restaurant test lock');
            }

            await new Promise((resolve) => setTimeout(resolve, 100));
        }
    }
}

function unlock(): void {
    try { fs.unlinkSync(LOCK); } catch (e) { /* already gone */ }
}

async function setRestaurantMode(page: Page, on: boolean): Promise<string> {
    await goto(page, '/setting/business_profile');
    const select = page.locator('#restaurant_mode');
    const before = await select.inputValue();
    const wanted = on ? '1' : '0';

    if (before !== wanted) {
        await select.selectOption(wanted);
        await page.locator('button[type="submit"]').first().click();
        await expect(page).toHaveURL(/\/setting\/business_profile/);
        await expect(page.locator('#restaurant_mode')).toHaveValue(wanted);
    }

    return before;
}

async function locked(page: Page, fn: (restore: (mode: string) => Promise<void>) => Promise<void>): Promise<void> {
    await lock();

    try {
        await login(page);
        const original = await setRestaurantMode(page, true);
        await fn(async (mode: string) => {
            await setRestaurantMode(page, mode === '1');
        });
        await setRestaurantMode(page, original === '1');
    } finally {
        unlock();
    }
}

async function addItem(page: Page, name: string, amount: string, index: number): Promise<void> {
    await page.locator('#rc-search').fill(name);
    await page.getByRole('button', { name: new RegExp(name, 'i') }).first().click();
    await page.locator(`[data-amt="${index}"]`).fill(amount);
}

async function saveSheet(page: Page): Promise<void> {
    const response = page.waitForResponse((r) =>
        r.url().includes('/api/restaurant/sheet') && r.request().method() === 'POST'
    );
    await page.getByRole('button', { name: /^save$/i }).click();
    expect((await response).ok()).toBeTruthy();
}

test.describe.configure({ timeout: 300_000 });

test.describe('F5.5 Restaurant running cost', () => {
    test('the running cost totals by category', async ({ page }) => {
        await locked(page, async () => {
            await goto(page, '/restaurant/running_cost?date=2025-02-02');
            await expect(page.getByRole('heading', { name: /running cost/i, level: 1 })).toBeVisible();

            await addItem(page, 'Chicken', '250', 0);
            await addItem(page, 'Rice', '150', 1);
            await saveSheet(page);

            await goto(page, '/restaurant/report?outlet=1&from=2025-02-02&to=2025-02-02');
            await expect(page.getByRole('heading', { name: /running cost report/i, level: 1 })).toBeVisible();

            const chicken = page.getByRole('row', { name: /Chicken/i });
            const rice = page.getByRole('row', { name: /Rice/i });

            await expect(chicken).toContainText('250.00');
            await expect(rice).toContainText('150.00');
            await expect(page.locator('body')).toContainText('400.00');
        });
    });

    test('the sheet saves and reloads the same rows', async ({ page }) => {
        await locked(page, async () => {
            await goto(page, '/restaurant/running_cost?date=2025-02-03');

            await addItem(page, 'Cooking gas', '120.50', 0);
            await saveSheet(page);

            await goto(page, '/restaurant/running_cost?date=2025-02-03');
            await expect(page.locator('[data-amt="0"]')).toHaveValue('120.5');
            await expect(page.locator('body')).toContainText('Cooking gas');

            const response = await page.request.get('/api/restaurant/sheet?date=2025-02-03&outlet_id=1', {
                headers: { Accept: 'application/json' },
            });
            const body = await response.json();

            expect(body.ok).toBe(true);
            expect(body.data.entered).toBe(true);
            expect(body.data.lines).toHaveLength(1);
            expect(Number(body.data.lines[0].amount)).toBe(120.5);
            expect(Number(body.data.total)).toBe(120.5);
        });
    });

    test('the report only opens for restaurant mode', async ({ page }) => {
        await locked(page, async (restore) => {
            await setRestaurantMode(page, false);

            await goto(page, '/restaurant/report');
            await expect(page).toHaveURL(/\/dashboard/);

            const api = await page.request.get('/api/restaurant/sheet?date=2025-02-03&outlet_id=1', {
                headers: { Accept: 'application/json' },
            });
            expect(api.status()).toBe(403);
            expect((await api.json()).ok).toBe(false);

            await setRestaurantMode(page, true);
            await goto(page, '/restaurant/report');
            await expect(page.getByRole('heading', { name: /running cost report/i, level: 1 })).toBeVisible();

            await restore('0');
        });
    });
});