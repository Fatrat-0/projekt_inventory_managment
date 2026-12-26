import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { shipmentCommand } from './shipment-fixtures';

const lists = [
    ['Készlet', '/stock', 'product_name', 'quantity', 'sku', '[data-stock-row]'],
    ['Készletmozgások', '/movements', 'product_name', 'quantity', 'warehouse_name', '[data-movement-id]'],
    ['Minősítés', '/quality-returns', 'product_name', 'created_at', 'warehouse_name', '[data-quality-return-id]'],
    ['Kitárolás', '/raktari-feladatok/kitarolas', 'from_warehouse', 'to_warehouse', 'route'],
    ['Átvétel', '/raktari-feladatok/atvetel', 'shipment_id', 'position', 'route'],
    ['Betárolás', '/raktari-feladatok/betarolas', 'product_name', 'sku', 'destination_time'],
    ['Átmozgatási igények', '/atmozgatasok', 'status', 'priority', 'route'],
    ['Fuvarok', '/shipments', 'reference', 'stop_count', 'origin_summary'],
    ['Járművek', '/atmozgatasok/jarmuvek', 'name', 'active', 'registration_number', '[data-vehicle-id]'],
    ['Termékek', '/products', 'product_name', 'sku', 'price', '[data-product-id]'],
    ['Kategóriák', '/categories', 'category_name', 'products_count', 'counts', '[data-category-id]'],
    ['Raktárak', '/warehouses', 'warehouse_name', 'products_count', 'location', '[data-warehouse-id]'],
    ['Partnerek', '/partners', 'name', 'type', 'email', '[data-partner-id]'],
    ['Felhasználók', '/users', 'name', 'state', 'email', '[data-user-id]'],
    ['Korábbi átmozgatások', '/transfers', 'product_name', 'quantity', 'route', '[data-transfer-id]'],
    ['Áthelyezési előzmények', '/raktari-feladatok/athelyezes', 'reference', 'quantity', 'locations'],
    ['Raktári áthelyezési előzmények', '/warehouses/1/relocations', 'reference', 'quantity', 'locations'],
    ['Tárhelyek és kapacitás', '/warehouses/1/locations', 'code', 'name', 'capacity'],
    ['Terhelésellenőrzések', '/warehouses/1/terhelesellenorzes', 'product', 'location', 'quantity'],
];

const groups = {
    Kategóriák: { category_name: [], counts: ['products_count','children_count'], minimums: ['default_item_min_stock','aggregate_min_stock'] },
    Kitárolás: {
        intent_product: ['reference', 'product_name', 'sku'],
        route: ['from_warehouse', 'to_warehouse'],
        quantities: ['expected_quantity', 'staged_quantity', 'remaining_quantity'],
        state_priority: ['status', 'priority'],
    },
    Átvétel: {
        shipment_reference: ['shipment_id', 'reference'],
        route: ['origin_warehouse', 'warehouse_name', 'position'],
        quantities: ['item_count', 'received_quantity', 'remaining_quantity'],
        state_dispatch: ['status', 'planned_departure_at', 'dispatched_at'],
    },
    Betárolás: {
        product_origin: ['product_name', 'sku', 'origin', 'reference'],
        destination_time: ['warehouse_name', 'received_at'],
        quantities: ['received_quantity', 'placed_quantity', 'pending_putaway_quantity'],
        status: [],
    },
    'Átmozgatási igények': {
        intent_product: ['reference', 'product_name', 'sku'],
        route: ['from_warehouse', 'to_warehouse'],
        quantity: [],
        state_priority: ['status', 'priority'],
        dates: ['created_at', 'requested_arrival_at'],
    },
    Fuvarok: {
        shipment_reference: ['id', 'reference'],
        origin_summary: ['origin_warehouse', 'stop_count', 'assignment_count'],
        dates: ['planned_departure_at', 'dispatched_at', 'created_at'],
        vehicle_state: ['vehicle_label', 'status'],
        preparation: ['stock_progress', 'transport_progress'],
    },
};

const numericColumns = {
    Készlet: ['quantity', 'available', 'quarantined_quantity', 'min_quantity'],
    Készletmozgások: ['quantity'],
    Minősítés: ['original_quantity', 'released_quantity', 'scrapped_quantity', 'remaining_quantity'],
    Kitárolás: ['quantities'], Átvétel: ['quantities'], Betárolás: ['quantities'],
    'Átmozgatási igények': ['quantity'],
    Járművek: ['payload_capacity_grams', 'pallet_slots_capacity'],
    Termékek: ['price', 'value'],
    Kategóriák: ['counts', 'minimums'],
    Raktárak: ['products_count', 'total_quantity'],
    'Korábbi átmozgatások': ['quantity'],
    'Áthelyezési előzmények': ['quantity'],
    'Raktári áthelyezési előzmények': ['quantity'],
    'Tárhelyek és kapacitás': ['capacity'],
    Terhelésellenőrzések: ['quantity'],
};

const widths = [320, 375, 768, 1024, 1440, 1920, 2048];
const picker = root => root.getByRole('button', { name: /^(Táblázat oszlopai|Mezők)$/, exact: true });
const panel = root => root.getByRole('dialog', { name: /^(Táblázat oszlopai|Kártyák mezői)$/, exact: true });
const fixture = (...args) => JSON.parse(execFileSync('php', ['tests/Browser/' + args[0], ...args.slice(1)], { encoding: 'utf8' }));
let shipment;
let loadCheck;

test.beforeAll(async ({ browser, baseURL }) => {
    const context = await browser.newContext({ baseURL });
    try {
        const page = await context.newPage();
        await login(page);
        shipment = fixture('prepare-shipment-receiving.php', '--open-picking');
        loadCheck = fixture('warehouse-load-check-fixture.php', 'create');
        const { transit } = fixture('read-shipment-receiving.php', String(shipment.id));
        await shipmentCommand(page, 'POST', '/shipment-plans/' + shipment.id + '/stops/' + shipment.pecs.id + '/receipts', {
            operation_key: randomUUID(), version: 1, confirmed: true,
            items: transit.filter(row => [shipment.products.screw.id, shipment.products.machine.id].includes(row.product_id))
                .map(row => ({ transit_item_id: row.id, quantity: row.remaining_quantity })),
        }, 201);

        const marker = randomUUID().slice(0, 8);
        await shipmentCommand(page, 'POST', '/shipment-plans/vehicles', {
            operation_key: randomUUID(), name: marker + '–' + 'Hosszújárműmegnevezés'.repeat(8).slice(0, 91), registration_number: 'NAGY-' + marker,
            payload_capacity_kg: 123456.78, pallet_slots_capacity: 800, active: true,
            note: 'Első sor\n' + 'Hosszújárműmegjegyzés'.repeat(18),
        }, 201);
        await shipmentCommand(page, 'POST', '/warehouses', {
            warehouse_name: marker + '–' + 'Hosszúraktárnév'.repeat(6), location: 'Központi bejárat\n' + 'Hosszúraktárcím'.repeat(15),
        }, 302);
    } finally {
        await context.close();
    }
});

async function login(page, email = 'warehouse-admin@example.test') {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím', { exact: true }).fill(email);
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/dashboard/);
}

test('a fiókok külön oszlop- és nézetpreferenciát őriznek ugyanabban a böngészőben', async ({ page, context }) => {
    await login(page);
    await page.goto('/products');
    const columns = page.getByRole('button', { name: /^(Táblázat oszlopai|Mezők)$/ });
    const cards = page.getByRole('button', { name: 'Kártyás nézet' });
    const category = panel(page).locator('[data-column-key="category"]');
    await cards.click();
    await columns.click();
    await category.uncheck();
    await page.keyboard.press('Escape');

    await context.clearCookies();
    await login(page, 'browser@example.test');
    await page.goto('/products');
    await expect(cards).toHaveAttribute('aria-pressed', 'false');
    await columns.click();
    await expect(category).toBeChecked();
    await expect(panel(page).locator('[data-column-key="price"]')).toHaveCount(0);

    await context.clearCookies();
    await login(page);
    await page.goto('/products');
    await expect(cards).toHaveAttribute('aria-pressed', 'true');
    await columns.click();
    await expect(category).not.toBeChecked();
});

test('a Kategóriák szűrővázlata elkülönül a kereséstől, a lapozástól és a rendezéstől', async ({ page }) => {
    await login(page);
    await page.goto('/categories?type=root&per_page=25');
    const type = page.locator('#category-type');
    const filter = page.locator('[data-listing-filter-trigger]');
    await filter.click();
    await type.selectOption('child');
    await page.getByRole('button', { name: 'Mégse', exact: true }).click();
    await filter.click();
    await expect(type).toHaveValue('root');
    await type.selectOption('child');
    await page.locator('[data-listing-sort-trigger]').click();
    const sort = page.getByRole('dialog', { name: 'Rendezés beállítása' });
    await sort.getByLabel('Elsődleges szempont').selectOption('children_count');
    await sort.getByRole('button', { name: 'Rendezés alkalmazása' }).click();
    await expect(page).toHaveURL(url => url.searchParams.get('type') === 'root' && url.searchParams.get('sort_by') === 'children_count');
    await filter.click();
    await type.selectOption('child');
    await page.locator('[data-listing-filter-apply]').click();
    await expect(page).toHaveURL(url => url.searchParams.get('type') === 'child' && url.searchParams.get('per_page') === '25');
    await page.getByRole('link', { name: 'Alkategóriák szűrő eltávolítása' }).click();
    await expect(page).toHaveURL(url => !url.searchParams.has('type') && url.searchParams.get('sort_by') === 'children_count');
});

for (const [name, url, primary, secondary, optional, rowSelector = '[data-listing-record]'] of lists) {
    test(`${name} azonos listavezérlőket és érvényes kétlépcsős rendezést használ`, async ({ page }) => {
        await login(page);
        const path = name === 'Tárhelyek és kapacitás' ? url.replace('/1/', `/${shipment.pecs.warehouseId}/`)
            : name === 'Terhelésellenőrzések' ? url.replace('/1/', `/${loadCheck.warehouse_id}/`) : url;
        const response = await page.goto(path);
        expect(response?.status()).toBe(200);
        const root = page.locator('[data-standard-list]');
        const toolbar = root.locator('[data-listing-toolbar]');
        const search = toolbar.locator('input[type=search]').first();
        const filters = toolbar.getByRole('button', { name: /^Szűrők/ });
        const sort = toolbar.locator('[data-listing-sort-trigger]');
        const columns = picker(root);
        const table = root.getByRole('button', { name: 'Táblázatos nézet' });
        const cards = root.getByRole('button', { name: 'Kártyás nézet' });
        const visibleTables = root.locator('[data-listing-table]:visible');
        for (const width of widths) {
            await page.setViewportSize({ width, height: 850 });
            for (const control of [search, filters, sort, columns, table, cards]) await expect(control).toBeVisible();
            await expect(picker(toolbar)).toHaveCount(0);
            expect(await toolbar.locator('input[type=search], [data-listing-filter-trigger], [data-listing-sort-trigger]').evaluateAll(nodes => nodes.map(node => node.matches('input') ? 'search' : node.hasAttribute('data-listing-filter-trigger') ? 'filter' : 'sort')))
                .toEqual(['search', 'filter', 'sort']);
            const heights = await Promise.all([search, filters, sort].map(control => control.boundingBox()));
            expect(heights[0].height).toBeCloseTo(heights[1].height, 0);
            expect(heights[2].height).toBeCloseTo(heights[1].height, 0);
            const searchIcon = toolbar.getByRole('button', { name: 'Keresés', exact: true }).locator('svg');
            await expect(searchIcon).toBeVisible();
            if (width >= 768) {
                expect(heights[0].y).toBeCloseTo(heights[1].y, 0);
                expect(heights[1].y).toBeCloseTo(heights[2].y, 0);
            }
            expect(await page.evaluate(() => document.documentElement.scrollWidth), `${name} · ${width} px`).toBeLessThanOrEqual(width);
            await filters.press('Enter');
            await expect(filters).toHaveAttribute('aria-expanded', 'true');
            await toolbar.getByRole('button', { name: 'Mégse', exact: true }).click();
            await expect(filters).toBeFocused();

            await cards.click();
            await expect(root.locator('[data-listing-card-columns]')).toHaveCount(1);
            const cardFields = root.locator('[data-page-toolbar] [data-listing-card-columns]');
            await expect(cardFields.getByRole('button', { name: 'Mezők', exact: true })).toBeVisible();
            expect(await cardFields.evaluate(node => node.nextElementSibling?.hasAttribute('data-listing-toggle'))).toBe(true);
            await expect(picker(root.locator('thead'))).toHaveCount(0);
            await table.click();
            await expect(picker(visibleTables.locator('thead tr th:last-child'))).toBeVisible();
            await expect(picker(root.locator('[data-listing-card-columns]'))).toHaveCount(0);
            await expect(columns).toHaveCount(1);
            const tableOverflow = await visibleTables.evaluateAll(regions => regions.map(region => {
                const scroller = region.querySelector('[data-listing-scroll]') ?? region;
                const table = scroller.querySelector('table');
                return { client: scroller.clientWidth, scroll: scroller.scrollWidth, table: Math.round(table.getBoundingClientRect().width) };
            }));
            expect(tableOverflow.length).toBeGreaterThan(0);
            if (width >= 1440) {
                for (const sizes of tableOverflow) {
                    expect(Math.max(sizes.scroll, sizes.table), `${name} · ${width} px · ${JSON.stringify(sizes)}`).toBeLessThanOrEqual(sizes.client + 1);
                }
            }
            const anchor = await columns.boundingBox();
            const region = await visibleTables.first().boundingBox();
            expect(anchor.x + anchor.width, `${name} · oszlopválasztó · ${width} px`).toBeLessThanOrEqual(Math.min(width, region.x + region.width) + 1);
            expect(anchor.x + anchor.width).toBeGreaterThan(region.x + region.width - 14);
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        }

        const dialog = page.getByRole('dialog', { name: 'Rendezés beállítása' });
        await sort.click();
        await dialog.getByLabel('Elsődleges szempont').selectOption(primary);
        await dialog.getByLabel('Elsődleges irány').selectOption('asc');
        await dialog.getByRole('button', { name: /Másodlagos rendezés hozzáadása/ }).click();
        await dialog.getByLabel('Másodlagos szempont').selectOption(secondary);
        await dialog.getByLabel('Másodlagos irány').selectOption('desc');
        await dialog.getByRole('button', { name: 'Rendezés alkalmazása' }).click();
        await expect(page).toHaveURL(current => (current.searchParams.get('sort_by') === primary || (name === 'Járművek' && !current.searchParams.has('sort_by')))
            && current.searchParams.get('then_by') === secondary && current.searchParams.get('then_dir') === 'desc');
        await sort.click();
        await expect(dialog.getByLabel('Másodlagos szempont')).toHaveValue(secondary);
        await expect(dialog.getByLabel('Másodlagos irány')).toHaveValue('desc');
        await dialog.getByRole('button', { name: 'Mégse' }).click();

        await table.click();
        await expect(table).toHaveAttribute('aria-pressed', 'true');
        const sortable = visibleTables.locator('thead').first();
        const record = visibleTables.locator('tbody tr').filter({ has: page.locator('td[data-listing-column]') }).first();
        const headings = sortable.locator('th[data-listing-column]:not([data-listing-column-heading])');
        for (const key of numericColumns[name] ?? []) {
            const header = sortable.locator(`th[data-listing-column="${key}"]`);
            await expect(header, key).toHaveCSS('text-align', 'right');
            if (await record.count()) await expect(record.locator(`[data-listing-column="${key}"]`), key).toHaveCSS('text-align', 'right');
        }
        if (groups[name]) {
            await expect(record).toBeVisible();
            expect(await headings.evaluateAll(nodes => nodes.map(node => node.dataset.listingColumn))).toEqual(Object.keys(groups[name]));
            for (const [group, fields] of Object.entries(groups[name])) {
                const cell = record.locator(`[data-listing-column="${group}"]`);
                if (fields.length) {
                    expect(await cell.locator('[data-listing-field]').evaluateAll(nodes => nodes.map(node => node.dataset.listingField))).toEqual(fields);
                    await expect(sortable.locator(`[data-listing-column="${group}"]`).getByRole('link')).toHaveCount(name === 'Kategóriák' ? 1 : 0);
                    for (const field of fields) await expect(cell.locator(`[data-listing-field="${field}"]`)).toContainText(/\S/);
                }
            }
        }
        if (name === 'Átmozgatási igények') {
            await expect(sortable.locator('th[data-listing-column="quantity"]').getByRole('link')).toBeVisible();
        }
        const rows = root.locator(`${rowSelector}:visible`);
        const identifiers = nodes => nodes.map(node => node.dataset.listingRecord
            ?? Object.entries(node.dataset).find(([key, value]) => /(?:Id|Row)$/.test(key) && value !== '')?.[1]);
        const tableIds = await rows.evaluateAll(identifiers);
        await columns.focus();
        await page.keyboard.press('Enter');
        const checkbox = panel(root).locator(`[data-column-key="${optional}"]`);
        await checkbox.uncheck();
        await page.keyboard.press('Escape');
        await expect(root.locator(`[data-listing-column="${optional}"]:visible`)).toHaveCount(0);
        await cards.click();
        await expect(cards).toHaveAttribute('aria-pressed', 'true');
        if (name === 'Tárhelyek és kapacitás') {
            const looseLocations = root.locator('[data-listing-cards] summary', { hasText: /^Tárolórendszerhez nem rendelt tárhelyek/ });
            if (await looseLocations.isVisible() && await looseLocations.locator('..').getAttribute('open') === null) {
                await looseLocations.click();
            }
        }
        await expect(rows).toHaveCount(tableIds.length);
        expect(await rows.evaluateAll(identifiers)).toEqual(tableIds);
        await expect(columns).toBeVisible();
        await expect(root.locator(`[data-listing-column="${optional}"]:visible`)).toHaveCount(0);
        await page.reload();
        await expect(cards).toHaveAttribute('aria-pressed', 'true');
        const appliedUrl = page.url();
        await expect(page).toHaveURL(current => current.searchParams.get('then_by') === secondary && current.searchParams.get('then_dir') === 'desc');
        await columns.click();
        await expect(checkbox).not.toBeChecked();
        await root.getByRole('button', { name: 'Alapbeállítások visszaállítása' }).click();
        await expect(checkbox).toBeChecked();
        await page.keyboard.press('Escape');
        expect(page.url()).toBe(appliedUrl);
        await sort.click();
        await expect(dialog.getByLabel('Elsődleges szempont')).toHaveValue(primary);
        await expect(dialog.getByLabel('Elsődleges irány')).toHaveValue('asc');
        await expect(dialog.getByLabel('Másodlagos szempont')).toHaveValue(secondary);
        await expect(dialog.getByLabel('Másodlagos irány')).toHaveValue('desc');
        await dialog.getByRole('button', { name: 'Mégse' }).click();
        await expect(root.locator('select[id$=size], select[id$=per-page]').first()).toBeVisible();
        await expect(root.getByText(/\d+–\d+ \/ \d+ találat/).first()).toBeVisible();
    });
}

test('a régi mezőpreferenciák csoportokra kerülnek, az azonosító és az állapot látható marad', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await login(page);
    await page.goto('/raktari-feladatok/kitarolas?warehouse_id=' + shipment.source);
    const save = values => page.evaluate(values => {
        const key = `inventory.user.${document.body.dataset.listingUser}.warehouse-picking-pages.columns`;
        localStorage.setItem(key, JSON.stringify(values));
    }, values);
    await save({
        from_warehouse: false, to_warehouse: false, reference: false, product_name: false, sku: false,
        status: false, priority: false, expected_quantity: false, staged_quantity: false, remaining_quantity: true,
    });
    await page.reload();
    const row = page.locator('[data-listing-table] tbody [data-listing-record]').first();
    const cell = (name) => row.locator(`[data-listing-column="${name}"]`);
    await expect(cell('route')).toBeHidden();
    await expect(cell('intent_product')).toContainText('5C-KITAROLAS-');
    await expect(cell('quantities')).toContainText(/Kért:\s*9 db/);
    await expect(cell('quantities')).toContainText(/Kitárolt:\s*0 db/);
    await expect(cell('quantities')).toContainText(/Hátralévő:\s*9 db/);
    await expect(cell('state_priority')).toBeVisible();
    await picker(page).click();
    await expect(panel(page).locator('[data-column-key="route"]')).not.toBeChecked();
    await expect(panel(page).locator('[data-column-key="intent_product"]')).toBeDisabled();

    await save({ from_warehouse: false, to_warehouse: true });
    await page.reload();
    await expect(cell('route')).toContainText('Központi szerelvényelosztó raktár');
    await expect(cell('route')).toContainText('Pécs – Dél-dunántúli áruátvételi központ');
});
