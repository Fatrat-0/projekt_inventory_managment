import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';

const widths = [320, 375, 768, 1024, 1440, 1920, 2048];
async function login(page, email = 'warehouse-admin@example.test') {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím', { exact: true }).fill(email);
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/dashboard/);
}

test('a raktári munkafelületek hosszú nevekkel hét ablakméretben is olvashatók', async ({ page }) => {
    test.setTimeout(120000);
    const data = JSON.parse(execFileSync('php', ['tests/Browser/warehouse-load-check-fixture.php', 'create', 'workspace'], { encoding: 'utf8' }));
    await login(page);
    const base = '/warehouses/' + data.warehouse_id;
    const paths = [base, base + '/locations', base + '/storage-systems/' + data.system_id,
        data.bin, base + '/floor-plan?system=' + data.system_id,
        base + '/relocations/create', data.show, base + '/terhelesellenorzes?state=history',
        '/warehouses/statistics?warehouse_id=' + data.warehouse_id];
    const overflows = [];
    for (const path of paths) {
        await page.setViewportSize({ width: 1440, height: 900 });
        expect((await page.goto(path)).status()).toBe(200);
        await expect(page.locator('h1')).toHaveCount(1);
        if (path === base + '/locations') {
            await expect(page.locator('[data-listing-record="location-' + data.safe_id + '"] > summary'))
                .toContainText('Kritikus terhelési eltérés');
            const rack = page.locator('[data-storage-summary]').first();
            await rack.locator('summary').first().focus();
            await page.keyboard.press('Enter');
            await expect(rack.locator('[x-ref="capacity"] > div')).toBeVisible();
            await page.locator('main details').evaluateAll(nodes => nodes.forEach(node => { node.open = true; }));
            await expect(rack.getByRole('link', { name: 'Tárhely adatlapja' }).first()).toBeVisible();
        }
        for (const width of widths) {
            await page.setViewportSize({ width, height: 850 });
            const dimensions = await page.evaluate(() => ({
                width: document.documentElement.scrollWidth,
                nodes: [...document.querySelectorAll('main *')].filter(node => node.getBoundingClientRect().right > innerWidth + 1)
                    .filter(node => !node.closest('[data-listing-table], [aria-label="Görgethető raktári rács"], [aria-label="Tárolóhelyek vizuális elrendezése"]'))
                    .slice(0, 5).map(node => ({ tag: node.tagName, class: node.className, text: node.textContent.slice(0, 60) })),
            }));
            if (dimensions.width > width) overflows.push({ path, width, ...dimensions });
        }
    }
    expect(overflows).toEqual([]);
});

test('a lista–állvány–rekesz–tervrajz útvonal és a modulfül megőrzi a tárhelyszűrést', async ({ page }) => {
    const data = JSON.parse(execFileSync('php', ['tests/Browser/warehouse-load-check-fixture.php', 'create'], { encoding: 'utf8' }));
    await login(page);
    const base = '/warehouses/' + data.warehouse_id;
    const query = new URLSearchParams({ search: data.code.split('-').slice(0, 2).join('-'), sort_by: 'name', sort_dir: 'desc',
        then_by: 'code', then_dir: 'asc', per_page: '15', system_page: '1', location_page: '1' });
    const expected = base + '/locations?' + query;
    await page.goto(expected);
    const record = page.locator('[data-storage-summary]').first();
    await record.getByRole('link', { name: 'Megnyitás', exact: true }).click();
    await expect(page.locator('[data-rack-bin]')).toHaveCount(4);
    await page.getByRole('link', { name: 'Tárhely adatlapja', exact: true }).click();
    await expect(page.locator('[data-storage-hierarchy]')).toContainText('Mérési zóna');
    await page.getByRole('link', { name: 'Tárolórendszer megnyitása', exact: true }).click();
    await expect(page.locator('[data-rack-bin][aria-current="true"]')).toHaveCount(1);
    await page.getByRole('link', { name: '← Raktári tervrajz', exact: true }).click();
    await expect(page.locator('h1')).toHaveText('Raktári tervrajz');
    await page.getByRole('link', { name: 'Vissza a tárhelylistához', exact: true }).click();
    const assertFilters = async () => {
        const url = new URL(page.url());
        for (const [key, value] of query) expect(url.searchParams.get(key), key).toBe(value);
    };
    await assertFilters();
    await page.locator('[data-storage-summary]').first().getByRole('link', { name: 'Megnyitás', exact: true }).click();
    await page.getByRole('navigation', { name: 'Raktári nézetek', exact: true })
        .getByRole('link', { name: 'Tárhelyek és kapacitás', exact: true }).click();
    await assertFilters();
    await expect(page.getByRole('combobox', { name: 'Keresés', exact: true })).toHaveValue(query.get('search'));
});

test('a dolgozói nézet nem kínál szerkesztést vagy PDF-et, az idegen raktári áthelyezést tiltja', async ({ page }) => {
    const data = JSON.parse(execFileSync('php', ['tests/Browser/warehouse-load-check-fixture.php', 'create'], { encoding: 'utf8' }));
    await login(page, data.operator);
    await page.goto(data.bin);
    await expect(page.getByText('Tárhely szerkesztése', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'PDF-leltárív', exact: true })).toHaveCount(0);
    await page.getByRole('link', { name: 'Tárolórendszer megnyitása', exact: true }).click();
    await expect(page.locator('[data-rack-bin]')).toHaveCount(4);
    await expect(page.getByText('Rekesz szerkesztése', { exact: true })).toHaveCount(0);
    expect((await page.goto('/warehouses/' + data.foreign_id + '/relocations/create')).status()).toBe(404);
});
