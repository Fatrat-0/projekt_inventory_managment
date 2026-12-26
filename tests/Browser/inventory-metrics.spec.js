import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';

test('a fizikai, kitárolható és közvetlen készlet helyes marad a közös felületeken és a tárolási diagramon', async ({ page }) => {
    const fixture = JSON.parse(execFileSync('php', ['tests/Browser/inventory-metrics-fixture.php'], { encoding: 'utf8' }));
    await page.goto('/login');
    await page.getByLabel('E-mail-cím', { exact: true }).fill('warehouse-admin@example.test');
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByLabel('Jelszó', { exact: true }).press('Enter');
    await expect(page).toHaveURL(/dashboard/);
    await page.goto('/stock?product_id=' + fixture.product_id);
    await expect(page.locator('[data-stock-summary="physical"]')).toHaveText('107 db');
    await expect(page.locator('[data-stock-summary="available"]')).toHaveText('38 db');
    await expect(page.locator('[data-stock-row="' + fixture.stock_id + '"]:visible')).toContainText('Kitárolható összesen 65 db');
    await page.goto('/products/' + fixture.product_id);
    await expect(page.locator('dl > div').filter({ has: page.getByText('Kiadható készlet', { exact: true }) }).locator('dd')).toHaveText('65 db');
    for (const width of [1440, 320]) {
        await page.setViewportSize({ width, height: 800 });
        await page.goto('/products?search=' + fixture.sku);
        const product = page.locator('[data-product-id="' + fixture.product_id + '"]:visible').first();
        await expect(product).toContainText('107 db');
        await expect(product).toContainText('Kiadható: 65 db');
        await expect(product).toContainText('31,03 Ft');
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    }
    await page.goto('/warehouses/' + fixture.warehouse_id);
    await expect(page.locator('[data-summary="local"]')).toContainText('107');
    await expect(page.getByText('Kiadható: 65 db', { exact: false }).first()).toBeVisible();
    await page.goto('/warehouses/statistics?warehouse_id=' + fixture.warehouse_id);
    const chart = page.getByRole('region', { name: 'Helyi készlet összetétele' });
    await expect(chart.locator('[data-statistics-ring] strong')).toHaveText('107 db');
    for (const [name, value] of [['Tárhelyen', '50 db'], ['Szabadon álló, nem elkülönített', '38 db'], ['Elkülönítve', '10 db'], ['Összekészítve', '2 db'], ['Betárolásra vár', '7 db']]) {
        await expect(chart.locator('dl > div').filter({ has: page.getByText(name, { exact: true }) }).locator('[data-statistics-amount]')).toHaveText(value);
    }
});
