import { test, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F4.4 — Product printing and photos  (wave 4)
 * Legacy: application/controllers/Products.php :: print_label, printBarcode,
 * print_price_list; product image upload.
 *
 * Labels, price tags and the price list are standalone print documents. A
 * product photo lives under `assets/upload/products` and must never touch
 * `site_setting.site_logo`.
 */
async function csrf(page: Page): Promise<string> {
    return page.evaluate(() => {
        const meta = document.querySelector('meta[name="csrf-token"]');
        const app = (window as unknown as { APP?: { csrf?: string } }).APP;

        return (app && app.csrf) || (meta && meta.getAttribute('content')) || '';
    });
}

async function firstProduct(page: Page): Promise<{ id: number; code: string; name: string; retail_price: number }> {
    const response = await page.request.get('/api/products?q=', { headers: { Accept: 'application/json' } });
    const body = await response.json();
    const product = ((body.data && body.data.products) || [])[0];

    expect(product, 'this spec needs at least one product in the tenant').toBeTruthy();

    return product;
}

test.describe('F4.4 Product printing and photos', () => {
    test('a shelf label prints the retail price', async ({ page }) => {
        await login(page);
        const product = await firstProduct(page);

        await goto(page, '/products/print_label');
        await expect(page.getByRole('heading', { name: /print product label/i })).toBeVisible();

        const label = page.locator(`[data-label-code="${product.code}"]`);
        await expect(label).toBeVisible();
        await expect(label).toContainText(product.name);
        await expect(label).toContainText(product.code);
        await expect(label).toContainText(Number(product.retail_price).toFixed(2));
        await expect(label.locator('svg')).toBeVisible();
    });

    test('a barcode renders for a product code', async ({ page }) => {
        await login(page);
        const product = await firstProduct(page);

        await goto(page, `/products/printBarcode?pcode=${encodeURIComponent(product.code)}`);

        const tag = page.locator(`[data-barcode-code="${product.code}"]`);
        await expect(tag).toBeVisible();

        const svg = tag.locator('svg[role="img"]');
        await expect(svg).toBeVisible();
        await expect(svg).toHaveAttribute('aria-label', product.code);
        await expect(tag).toContainText(product.name);

        // The price list uses the same currency and a comma-grouped price.
        await goto(page, '/products/print_price_list');
        await expect(page.locator('body')).toContainText(product.name);
        await expect(page.locator('body')).toContainText(
            Number(product.retail_price).toLocaleString('en-US', { minimumFractionDigits: 2 })
        );
    });

    test('a product photo is stored and never replaces the client logo', async ({ page }) => {
        await login(page);
        const product = await firstProduct(page);

        await goto(page, '/setting/business_profile');
        const logoBefore = await page.getByTestId('logo-preview').getAttribute('src');

        // 1x1 PNG
        const png = Buffer.from(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
            'base64'
        );

        const upload = await page.request.post(`/api/products/${product.id}/image`, {
            headers: { 'X-CSRF-Token': await csrf(page), Accept: 'application/json' },
            multipart: {
                uploadFile: { name: 'product.png', mimeType: 'image/png', buffer: png },
            },
        });

        expect(upload.ok()).toBeTruthy();
        const body = await upload.json();
        expect(body.ok).toBe(true);
        // M0 — photos live under the business's own folder, never a shared one.
        expect(body.data.url).toMatch(/^\/assets\/upload\/products\/[a-z0-9_-]+\/xsmall\//);
        expect(body.data.url).not.toContain('/img/logo/');

        const image = await page.request.get(body.data.url);
        expect(image.ok()).toBeTruthy();

        await goto(page, '/setting/business_profile');
        await expect(page.getByTestId('logo-preview')).toHaveAttribute('src', logoBefore!);
    });
});