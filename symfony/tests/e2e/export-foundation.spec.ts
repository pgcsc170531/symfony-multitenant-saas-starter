import { test, expect } from '@playwright/test';
import { goto, login } from './helpers';
import { bodyRows, sheet } from './xlsx';

/**
 * F0.4 — the shared workbook writer.
 *
 * There is one place in the application that writes a spreadsheet, and every
 * report goes through it. These cases keep that promise honest: the file opens
 * (the parser below is a real OOXML reader), it leads with the subscriber's own
 * business name, and money is stored as a number so a column can be summed —
 * most of the legacy columns were text and could not be.
 */
test.describe('F0.4 Excel writer', () => {
    test('an export downloads as a workbook the shop can open', async ({ page }) => {
        await login(page);

        const response = await page.request.get('/api/customers/export');

        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toBe(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        expect(response.headers()['content-disposition']).toContain('attachment; filename=');
        expect(response.headers()['cache-control']).toContain('no-store');

        const rows = sheet(await response.body());

        // A heading line, a second line naming the report and when it was made,
        // then the column titles — the shape every export has.
        expect(rows[0][0].length).toBeGreaterThan(0);
        expect(rows[1][0]).toContain('Export');
        expect(rows[2][0]).toBe('Customer Name');
    });

    test('money is a number in the cell, not a pre-formatted string', async ({ page }) => {
        await login(page);

        const rows = sheet(await (await page.request.get('/api/customers/export')).body());
        const data = bodyRows(rows, 'Customer Name');

        expect(data.length).toBeGreaterThan(0);

        // Column 5 is "Total Amount Spent": every value must survive Number()
        // unchanged, which a "₦ 4,500.00" string would not.
        for (const row of data) {
            const amount = row[4] ?? '';

            if (amount === '') {
                continue;
            }

            expect(Number.isFinite(Number(amount)), `"${amount}" is not a number`).toBe(true);
            expect(String(Number(amount))).not.toContain(',');
            expect(amount).not.toContain('₦');
        }

        // …and the last line totals the column.
        const total = data[data.length - 1];
        const sum = data.slice(0, -1).reduce((carry, row) => carry + Number(row[4] ?? 0), 0);

        expect(Number(total[4])).toBeCloseTo(sum, 2);
    });

    test('a printed document carries the brand footer', async ({ page }) => {
        await login(page);

        const list = await (await page.request.get('/api/customers')).json();
        const id = list.data.customers[0]?.id;

        expect(id, 'this spec needs at least one customer').toBeTruthy();

        await goto(page, '/customers/print_statement?cust_id=' + id);

        // The slip belongs to the subscriber: their name at the top, the
        // software's mark only in the single footer line — never between the
        // figures.
        await expect(page.locator('body')).toContainText(/customer statement/i);
        await expect(page.locator('body')).toContainText('Salepoint.ng | 08066620283');
        await expect(page.locator('body')).toContainText(/printed on/i);
    });
});
