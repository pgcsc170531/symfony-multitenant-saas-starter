import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';
import { bodyRows, sheet } from './xlsx';

/**
 * F5.7 — Sales export and suspended bills  (wave 5)
 * Depends on: F0.4
 * Legacy: application/controllers/Sales.php :: deleteSuspended, exportSales
 *
 * The workbook is today's sales and follows the same filters as the screen
 * (outlet + search). Each case creates its own customer and sale, filters on
 * the customer's unique name, and deletes both again so the demo tenant is left
 * as found. The suspended-bill case holds a bill and discards it; stock must be
 * identical before and after because a hold never touched it.
 */
async function csrf(page: Page): Promise<string> {
    const fromPage = await page.evaluate(() => {
        const app = (window as unknown as { APP?: { csrf?: string } }).APP;
        const meta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        return (app && app.csrf) || meta || '';
    });

    if (fromPage) {
        return fromPage;
    }

    const cookies = await page.context().cookies();

    return cookies.find((cookie) => cookie.name === 'sp_csrf')?.value || '';
}

async function getJson(page: Page, path: string): Promise<any> {
    const response = await page.request.get(path, { headers: { Accept: 'application/json' } });

    expect(response.status(), path + ' answered ' + response.status()).toBe(200);

    const body = await response.json();
    expect(body.ok, path + ' did not answer the JSON envelope').toBe(true);

    return body;
}

async function businessName(page: Page): Promise<string> {
    await goto(page, '/setting/business_profile');

    return (await page.locator('#site_name').inputValue()).trim();
}

interface Probe {
    customerId: number;
    orderId: number;
    customerName: string;
    productCode: string;
    price: number;
}

/**
 * A unique customer with one fully-paid cash sale, so the export can be narrowed
 * to exactly one row no matter what other specs are doing in parallel.
 */
async function saleProbe(page: Page): Promise<Probe> {
    const stamp = Date.now() + '-' + Math.random().toString(36).slice(2, 6);
    const customerName = 'E2E F57 ' + stamp;

    const products = await getJson(page, '/api/products?q=');
    // Never the temporary hold-probe product: its stock must stay untouched.
    const list = (products.data.products || []).filter((p: { code: string }) => !String(p.code).startsWith('E2E'));
    const product = list.find((p: { retail_price: number }) => Number(p.retail_price) > 0) || list[0];
    expect(product, 'this spec needs at least one product').toBeTruthy();

    const price = Number(product.retail_price) || 1500;

    const customer = await page.request.post('/api/customers', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: {
            fullname: customerName,
            email: `e2e.f57.${stamp}@example.test`,
            mobile: '08000000001',
        },
    });
    expect(customer.status(), await customer.text()).toBe(201);
    const customerId = Number((await customer.json()).data.customer.id);

    const sale = await page.request.post('/api/pos/sale', {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
        data: {
            lines: [{ code: product.code, price: price, qty: 1, set: '' }],
            discount: '0', total: price, tax: 0,
            customer_id: String(customerId), paid_by: '1', paid: price,
            paid_pos: 0, paid_bank: 0, deposit_used: 0, return_change: '0',
            walk_in_name: '', gift_card: '', outlet: 1, suspend_id: '0',
        },
    });
    expect(sale.status(), await sale.text()).toBe(201);
    const orderId = Number((await sale.json()).data.order_id);

    return { customerId, orderId, customerName, productCode: String(product.code), price };
}

async function removeProbe(page: Page, probe: Probe): Promise<void> {
    const sale = await page.request.delete('/api/sales/' + probe.orderId, {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
    });
    expect(sale.status()).toBe(200);

    const customer = await page.request.delete('/api/customers/' + probe.customerId, {
        headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
    });
    expect([200, 409]).toContain(customer.status());
}

function nonEmpty(rows: string[][]): string[][] {
    return rows.filter((line) => line.some((cell) => String(cell).trim() !== ''));
}

test.describe('F5.7 Sales export and suspended bills', () => {
    test('the sales export matches the screen', async ({ page }) => {
        await login(page);
        const probe = await saleProbe(page);

        try {
            const query = '?search=' + encodeURIComponent(probe.customerName);
            const screen = await getJson(page, '/sales/list_sales_json' + query);
            const rows = screen.data.rows as Array<Record<string, any>>;

            expect(rows.some((row) => row.id === probe.orderId), 'the probe sale is not on the screen').toBe(true);

            const response = await page.request.get('/api/sales/export' + query, {
                headers: { Accept: 'application/json' },
            });

            expect(response.status()).toBe(200);
            expect(response.headers()['content-type']).toContain('spreadsheetml.sheet');
            expect(response.headers()['content-disposition']).toContain('.xlsx');

            const sheetRows = sheet(await response.body());
            expect(sheetRows[0][0]).toBe(await businessName(page));

            const header = sheetRows.find((line) => line[0] === 'Date');
            expect(header).toEqual(['Date', 'Sale ID', 'Type', 'Outlet', 'Customer',
                'Total Items', 'Sub Total', 'Tax', 'Grand Total']);

            const data = nonEmpty(bodyRows(sheetRows, 'Date'));
            // One line per screen row plus the bold total line.
            expect(data).toHaveLength(rows.length + 1);

            for (let i = 0; i < rows.length; i++) {
                const shown = rows[i];
                expect(Number(data[i][1])).toBe(shown.id);
                expect(data[i][2]).toBe(shown.type_code === '2' ? 'Return' : 'Sale');
                expect(data[i][3]).toBe(shown.outlet_name);
                expect(data[i][4]).toBe(shown.customer_name);
                expect(Number(data[i][5])).toBe(Number(shown.total_items));
                expect(Number(data[i][6])).toBeCloseTo(Number(shown.subtotal), 2);
                expect(Number(data[i][7])).toBeCloseTo(Number(shown.tax), 2);
                expect(Number(data[i][8])).toBeCloseTo(Number(shown.grandtotal), 2);
            }

            const total = data[data.length - 1];
            const sumSub = rows.reduce((sum, row) => sum + Number(row.subtotal), 0);
            const sumTax = rows.reduce((sum, row) => sum + Number(row.tax), 0);
            const sumGrand = rows.reduce((sum, row) => sum + Number(row.grandtotal), 0);

            expect(total[0]).toMatch(/total/i);
            expect(Number(total[6])).toBeCloseTo(sumSub, 2);
            expect(Number(total[7])).toBeCloseTo(sumTax, 2);
            expect(Number(total[8])).toBeCloseTo(sumGrand, 2);

            // The Export button on the screen carries the search box too.
            await goto(page, '/sales/list_sales');
            await page.locator('input[x-model="search"]').fill(probe.customerName);
            await page.getByRole('main').getByRole('button', { name: 'Search', exact: true }).click();
            await expect(page.locator('tbody tr', { hasText: probe.customerName }).first()).toBeVisible();

            const link = page.getByRole('main').getByRole('link', { name: /export/i });
            const href = await link.getAttribute('href');
            const url = new URL(href || '', 'http://demo.localhost:8091');
            expect(url.pathname).toBe('/api/sales/export');
            expect(url.searchParams.get('search')).toBe(probe.customerName);
        } finally {
            await removeProbe(page, probe);
        }
    });

    test('a suspended bill is discarded without touching stock', async ({ page }) => {
        await login(page);

        // Own product, own stock: the sale probes run in parallel against the
        // demo product, and a hold must be proved not to move stock by itself.
        const products = await getJson(page, '/api/products?q=');
        const template = (products.data.products || [])[0];
        expect(template, 'this spec needs at least one product').toBeTruthy();

        const stamp = Date.now() + '-' + Math.random().toString(36).slice(2, 6);
        const code = 'E2EHOLD' + Date.now() + Math.random().toString(36).slice(2, 6).toUpperCase();
        const price = 150;
        const created = await page.request.post('/api/products', {
            headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            data: {
                code,
                name: 'Hold probe ' + stamp,
                category: String(template.category),
                purchase: '100',
                retail: String(price),
                wholesale: '140',
                qty: { '1': '5' },
            },
        });
        expect(created.status(), await created.text()).toBe(201);
        const productId = Number((await created.json()).data.product.id);

        try {
            const stockBefore = (await getJson(page, '/api/inventory?q=' + encodeURIComponent(code) + '&outlet=1'))
                .data.products.find((p: { code: string }) => p.code === code);
            expect(stockBefore).toBeTruthy();
            expect(Number(stockBefore.qty)).toBe(5);

            const customers = await getJson(page, '/api/pos/customers?q=');
            const walkIn = (customers.data.customers || [])
                .find((c: { is_walk_in?: boolean }) => c.is_walk_in) || (customers.data.customers || [])[0];
            expect(walkIn, 'this spec needs the walk-in customer').toBeTruthy();

            const ref = 'HOLD-F57-' + stamp;
            const safeRef = ref;
            const hold = await page.request.post('/api/pos/hold', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
                data: {
                    outlet: 1,
                    customer_id: String(walkIn.id),
                    ref,
                    note: 'F5.7 discard probe',
                    subtotal: price,
                    discount_amount: 0,
                    tax: 0,
                    total: price,
                    qty: 1,
                    lines: [{ code, qty: 1, price }],
                },
            });
            expect(hold.status(), await hold.text()).toBe(201);
            const suspendId = Number((await hold.json()).data.suspend_id);
            expect(suspendId).toBeGreaterThan(0);

            // It is open before the discard…
            const before = await getJson(page, '/api/pos/holds');
            expect(before.data.holds.some((h: { id: number }) => h.id === suspendId)).toBe(true);

            // …the opened-bills screen's Delete button closes it, and the row goes.
            await goto(page, '/sales/opened_bill');
            const billRow = page.locator('tbody tr', { hasText: safeRef });
            await expect(billRow).toBeVisible();
            page.once('dialog', (dialog) => dialog.accept());
            await billRow.getByRole('button', { name: /delete/i }).click();
            await expect(billRow).toBeHidden();

            const after = await getJson(page, '/api/pos/holds');
            expect(after.data.holds.some((h: { id: number }) => h.id === suspendId)).toBe(false);

            // Discarding twice is refused with a sentence, not a stack trace.
            const twice = await page.request.delete('/api/sales/' + suspendId + '/suspended', {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            });
            expect(twice.status()).toBe(404);

            // The shelf count is exactly what it was: a hold never moved stock.
            const stockAfter = (await getJson(page, '/api/inventory?q=' + encodeURIComponent(code) + '&outlet=1'))
                .data.products.find((p: { code: string }) => p.code === code);
            expect(Number(stockAfter.qty)).toBe(Number(stockBefore.qty));
        } finally {
            const removed = await page.request.delete('/api/products/' + productId, {
                headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            });
            expect(removed.status()).toBe(200);
        }
    });

    test('the export never includes another outlet', async ({ page }) => {
        await login(page);
        const probe = await saleProbe(page);

        try {
            const search = 'search=' + encodeURIComponent(probe.customerName);

            // In its own outlet the probe is exported…
            const own = await page.request.get('/api/sales/export?' + search + '&outlet_id=1', {
                headers: { Accept: 'application/json' },
            });
            expect(own.status()).toBe(200);
            const ownRows = nonEmpty(bodyRows(sheet(await own.body()), 'Date'));
            expect(ownRows.some((line) => Number(line[1]) === probe.orderId)).toBe(true);

            // …and in any other outlet it is not.
            const other = await page.request.get('/api/sales/export?' + search + '&outlet_id=999999', {
                headers: { Accept: 'application/json' },
            });
            expect(other.status()).toBe(200);
            const otherRows = nonEmpty(bodyRows(sheet(await other.body()), 'Date'));
            expect(otherRows.some((line) => Number(line[1]) === probe.orderId)).toBe(false);
            expect(otherRows).toHaveLength(0);


            // A whole-outlet export only carries that outlet's rows. The outlet
            // name comes from the probe's own screen row, so leftover expense
            // orders (which can zero an outlet card) cannot confuse the check.
            const outletExport = await page.request.get('/api/sales/export?outlet_id=1', {
                headers: { Accept: 'application/json' },
            });
            expect(outletExport.status()).toBe(200);
            const screen = await getJson(page, '/sales/list_sales_json?outlet_id=1');
            const probeRow = (screen.data.rows as Array<Record<string, any>>)
                .find((row) => row.id === probe.orderId);
            expect(probeRow, 'the probe sale is not on the screen').toBeTruthy();
            const expectedOutlet = String(probeRow.outlet_name);
            const rows = nonEmpty(bodyRows(sheet(await outletExport.body()), 'Date'));

            expect(rows.length).toBeGreaterThan(0);

            for (const line of rows) {
                if (/total/i.test(line[0])) {
                    continue;
                }

                expect(line[3], 'export carried a row from another outlet').toBe(expectedOutlet);
            }
        } finally {
            await removeProbe(page, probe);
        }
    });
});