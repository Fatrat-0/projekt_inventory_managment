import { expect, test } from '@playwright/test';

async function login(page) {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím', { exact: true }).fill('warehouse-admin@example.test');
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/dashboard/);
}

test('product suggestions ignore a late answer and selecting a product keeps the list context', async ({ page }) => {
    await login(page);
    await page.goto('/products?per_page=25&sort_by=price');
    const input = page.getByRole('combobox', { name: 'Termékek keresése' });
    const suggestions = page.getByRole('listbox', { name: 'Termékjavaslatok' });
    let release;
    const pending = new Promise(resolve => { release = resolve; });
    await page.route(url => url.pathname === '/products' && url.searchParams.get('suggestions') === '1'
        && url.searchParams.get('search') === 'elavult', async route => {
        await pending;
        await route.fulfill({ json: { items: [{ value: '99999', name: 'Elavult eredmény', detail: 'PRÓBA' }], has_more: false } }).catch(() => {});
    });
    try {
        const first = page.waitForRequest(request => new URL(request.url()).searchParams.get('search') === 'elavult');
        await input.fill('elavult');
        await first;
        await input.fill('alpha ALPHA-001');
        await expect(suggestions.getByRole('option')).toHaveCount(1);
        release();
        await expect(suggestions.getByRole('option')).toContainText('Alpha teszttermék');
        await expect(suggestions.getByText('Elavult eredmény')).toHaveCount(0);
        await input.press('ArrowDown');
        await input.press('Enter');
    } finally { release(); }
    await expect(page).toHaveURL(url => url.searchParams.has('product_id') && url.searchParams.get('per_page') === '25'
        && url.searchParams.get('sort_by') === 'price' && !url.searchParams.has('search'));
    const selected = new URL(page.url()).searchParams.get('product_id');
    const row = page.locator('[data-product-id]:visible');
    await expect(row).toHaveCount(1);
    await row.getByRole('button', { name: /Műveletek: Alpha/ }).press('ArrowDown');
    await expect(page.getByRole('menuitem', { name: 'Adatlap' })).toBeFocused();
    await page.keyboard.press('Enter');
    await page.getByRole('link', { name: '← Termékek', exact: true }).click();
    await expect(page).toHaveURL(url => url.pathname === '/products' && url.searchParams.get('product_id') === selected
        && url.searchParams.get('sort_by') === 'price' && url.searchParams.get('per_page') === '25');
    await expect(row).toHaveCount(1);
    await row.getByRole('button', { name: /Műveletek: Alpha/ }).click();
    await page.getByRole('menuitem', { name: 'Szerkesztés', exact: true }).click();
    await page.getByRole('button', { name: 'Módosítások mentése', exact: true }).click();
    await expect(page).toHaveURL(url => url.pathname === '/products' && url.searchParams.get('product_id') === selected
        && url.searchParams.get('sort_by') === 'price' && url.searchParams.get('per_page') === '25');
});

test('products keep the applied two-level sort across hidden columns and browser navigation', async ({ page }) => {
    await login(page);
    await page.goto('/products?search=teszttermek&sort_by=price&sort_dir=asc&then_by=sku&then_dir=desc&per_page=25');
    const summary = page.locator('[data-listing-sort-trigger]');
    await expect(summary).toContainText('Egységár');
    const columns = page.getByRole('button', { name: 'Táblázat oszlopai', exact: true });
    await columns.click();
    await page.getByRole('checkbox', { name: 'Egységár oszlop megjelenítése', exact: true }).uncheck();
    await page.keyboard.press('Escape');
    await expect(page.locator('th[data-listing-column="price"]')).toBeHidden();
    await expect(summary).toContainText('Cikkszám');
    await summary.click();
    const dialog = page.getByRole('dialog', { name: 'Rendezés beállítása' });
    await dialog.getByLabel('Elsődleges szempont').selectOption('product_name');
    await dialog.getByRole('button', { name: 'Rendezés alkalmazása' }).click();
    await expect(page).toHaveURL(url => url.searchParams.get('sort_by') === 'product_name' && url.searchParams.get('then_by') === 'sku');
    await page.goBack();
    await expect(summary).toContainText('Egységár');
    await summary.click();
    await expect(dialog.getByLabel('Elsődleges szempont')).toHaveValue('price');
    await expect(dialog.getByLabel('Másodlagos irány')).toHaveValue('desc');
    await dialog.getByRole('button', { name: 'Mégse' }).click();
    await page.goForward();
    await expect(summary).toContainText('Terméknév');
});

test('all six master lists fit five viewport sizes without horizontal page overflow', async ({ page }) => {
    test.setTimeout(120000);
    await login(page);
    for (const [path, title] of [
        ['/products', 'Termékek'], ['/categories', 'Kategóriák'], ['/warehouses', 'Raktárak'],
        ['/partners', 'Partnerek'], ['/atmozgatasok/jarmuvek', 'Járművek'], ['/users', 'Felhasználók'],
    ]) {
        await page.goto(path);
        await expect(page.getByRole('heading', { level: 1, name: new RegExp('^' + title) })).toBeVisible();
        for (const width of [320, 375, 768, 1024, 1440]) {
            await page.setViewportSize({ width, height: 850 });
            expect(await page.evaluate(() => document.documentElement.scrollWidth), path + ' ' + width).toBeLessThanOrEqual(width);
        }
    }
});

test('browser tabs keep independent filters while display preferences survive a reload', async ({ page, context }) => {
    await login(page);
    const other = await context.newPage();
    try {
        await page.goto('/products?search=ALPHA-001&per_page=25');
        await other.goto('/products?search=ZETA-002&per_page=50');
        await page.getByRole('button', { name: 'Kártyás nézet' }).click();
        await other.reload();
        await expect(other.getByRole('button', { name: 'Kártyás nézet' })).toHaveAttribute('aria-pressed', 'true');
        await expect(other.locator('[data-product-id]:visible')).toContainText('ZETA-002');
        await expect(page.locator('[data-product-id]:visible')).toContainText('ALPHA-001');
        await expect(other.getByLabel('Találatok oldalanként')).toHaveValue('50');
        await expect(page.getByLabel('Találatok oldalanként')).toHaveValue('25');
    } finally {
        await other.close();
    }
});
