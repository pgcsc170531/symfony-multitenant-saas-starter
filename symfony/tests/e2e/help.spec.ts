import { test, expect } from '@playwright/test';
import { goto, login } from './helpers';

/**
 * F0.3 — In-app manual and help.
 *
 * The manual is Markdown in docs/manual/{en,fr,ar}; the front matter names the
 * screen, so the ? icon lands on the guide for the page the operator is on.
 */
test.describe('F0.3 In-app manual and help', () => {
    test('the manual home renders its article and contents', async ({ page }) => {
        await login(page);
        await goto(page, '/help');

        await expect(page.locator('#help-article h1')).toContainText(/how to use this manual/i);
        await expect(page.locator('aside a[href^="/help/"]').first()).toBeVisible();
    });

    test('a screen guide opens from the contents rail', async ({ page }) => {
        await login(page);
        await goto(page, '/help');

        await page.getByRole('main').locator('aside').getByRole('link', { name: 'Customers', exact: true }).click();

        await expect(page).toHaveURL(/\/help\/customers/);
        await expect(page.locator('#help-article h1')).toContainText('Customers');
        await expect(page.getByText(/add a customer/i).first()).toBeVisible();
    });

    test('the help icon lands on the guide for the current screen', async ({ page }) => {
        await login(page);
        await goto(page, '/customers/view');

        await page.getByTitle(/help for this page/i).click();

        await expect(page).toHaveURL(/\/help\/customers\?from=/);
        await expect(page.getByRole('link', { name: /back to the app/i }))
            .toHaveAttribute('href', /customers\/view/);
    });

    test('an unknown page returns to the manual home', async ({ page }) => {
        await login(page);

        await goto(page, '/help/does-not-exist');

        await expect(page).toHaveURL(/\/help$/);
        await expect(page.locator('#help-article h1')).toBeVisible();
    });

    test('search lists the matching guide', async ({ page }) => {
        await login(page);

        await goto(page, '/help?q=payment');

        await expect(page.getByText(/results for/i)).toBeVisible();
        await expect(page.locator('#help-article a[href^="/help/"]').first()).toBeVisible();
    });

    test('a French operator reads the French manual', async ({ page }) => {
        await login(page);

        await page.getByRole('button', { name: /EN|FR|AR/ }).click();
        await page.getByRole('link', { name: 'Français' }).click();
        await goto(page, '/help');

        await expect(page.locator('html')).toHaveAttribute('lang', 'fr');
        await expect(page.locator('#help-article h1')).toBeVisible();
    });

    // Every business guide now has a French page, so the English fallback cannot be
    // reached from the UI; `tests/Help/ManualFallbackTest.php` pins that mechanism
    // with a fixture pack instead. The console guides stay English on purpose and are
    // not reachable from a business login (they need role 99).
    test('a translated guide is read in French', async ({ page }) => {
        await login(page);

        await page.getByRole('button', { name: /EN|FR|AR/ }).click();
        await page.getByRole('link', { name: 'Français' }).click();

        await goto(page, '/help/dashboard');
        await expect(page.locator('#help-article h1')).toContainText('Tableau de bord');

        await goto(page, '/help/purchase-order');
        await expect(page.locator('#help-article h1')).toContainText('Bons de commande');
        await expect(page.getByText(/pas encore traduite/i)).toHaveCount(0);
    });
});
