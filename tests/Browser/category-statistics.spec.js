import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { openFilters, applyFilters } from './listing-controls';

let fixture;
test.beforeAll(() => { fixture = JSON.parse(execFileSync('php', ['tests/Browser/category-statistics-fixture.php'], { encoding: 'utf8' })); });
async function login(page) {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím', { exact: true }).fill('warehouse-admin@example.test');
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/dashboard/);
}
test.beforeEach(async ({ page }) => { await login(page); });
const statsUrl = () => '/categories/statistics?category_id=' + fixture.root;
const tableRow = (page, id) => page.locator('[data-listing-table] [data-category-statistic="'+id+'"]');

test('a részfa egyszer számít, a billentyűzetes kibontás és a közvetlen készlet részletei helyesek', async ({ page }) => {
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    await page.goto(statsUrl());
    for (const [key,value] of [['physical','135 db'],['available','110 db'],['transit','20 db'],['low','2']]) await expect(page.locator('[data-category-summary="'+key+'"]')).toHaveText(value);
    await expect(tableRow(page, fixture.child)).toBeHidden();
    const root = page.locator('[data-listing-table] [data-category-toggle="'+fixture.root+'"]');
    await root.focus(); await page.keyboard.press('ArrowRight');
    await expect(tableRow(page, fixture.child)).toBeVisible();
    await page.keyboard.press('ArrowDown');
    const focusedId = await page.locator(':focus').getAttribute('data-tree-main');
    expect([String(fixture.child),String(fixture.sibling)]).toContain(focusedId);
    await page.getByRole('button', { name: 'Összes kibontása', exact: true }).click();
    await expect(tableRow(page, fixture.leaf)).toBeVisible();
    await expect(tableRow(page, fixture.child).locator('[data-metric="physical"]')).toHaveText('65 db');
    await expect(tableRow(page, fixture.child).locator('[data-metric="available"]')).toHaveText('55 db');
    await tableRow(page, fixture.root).locator('summary').click();
    await expect(tableRow(page, fixture.root).getByText('20 db', { exact: true }).first()).toBeVisible();
    await expect(tableRow(page, fixture.root).getByRole('link', { name: 'Készlet az ágban' })).toHaveAttribute('href', new RegExp('category_id='+fixture.root));
    await root.focus(); await page.keyboard.press('ArrowLeft');
    await expect(tableRow(page, fixture.leaf)).toBeHidden();
    await page.getByRole('navigation', { name: 'Kategóriamodul nézetei' }).getByRole('link', { name: 'Kategórialista' }).click();
    await expect(page).toHaveURL(/\/categories(?:\?|$)/);
    expect(errors).toEqual([]);
});

test('a raktárváltás azonnali, a globális minimum és a tranzit cél szerinti hatóköre megmarad', async ({ page }) => {
    await page.goto('/categories/statistics?category_id='+fixture.global);
    await page.getByLabel('Raktár', { exact: true }).selectOption(String(fixture.warehouse));
    await expect(page).toHaveURL(url => url.searchParams.get('warehouse_id') === String(fixture.warehouse));
    await expect(page.locator('[data-category-summary="physical"]')).toHaveText('5 db');
    await expect(page.locator('[data-category-summary="low"]')).toHaveText('0');
    await expect(tableRow(page,fixture.global)).toContainText('Minimumot eléri');
    await expect(tableRow(page,fixture.global)).toContainText('105 db');
    await expect(page.getByRole('note')).toContainText('továbbra is globális');
    await page.goto(statsUrl()+'&warehouse_id='+fixture.source);
    await expect(page.locator('[data-category-summary="transit"]')).toHaveText('0 db');
    await page.getByLabel('Raktár', { exact: true }).selectOption(String(fixture.warehouse));
    await expect(page.locator('[data-category-summary="transit"]')).toHaveText('20 db');
});

test('a keresés útvonalat javasol, megtartja a fa környezetét, a szűrés és kétirányú rendezés működik', async ({ page }) => {
    await page.goto(statsUrl());
    const search = page.getByRole('combobox', { name: 'Kategóriastatisztika keresése', exact: true });
    await search.fill(fixture.key+' akkumulatoros');
    await expect(page.getByRole('option').filter({ hasText: 'Akkumulátoros fúrók' })).toHaveCount(1);
    await search.press('ArrowDown'); await search.press('Enter');
    await expect(page).toHaveURL(url => url.searchParams.get('detail_category_id') === String(fixture.leaf) && url.searchParams.get('category_id') === String(fixture.root) && !url.searchParams.has('null'));
    await expect(page.locator('[data-category-summary="physical"]')).toHaveText('135 db');
    await expect(page.locator('[data-detail-summary]')).toContainText('25 db');
    await page.goto(statsUrl()+'&search=akkumulatoros');
    await expect(tableRow(page,fixture.leaf)).toBeVisible();
    await expect(tableRow(page,fixture.root)).toHaveAttribute('data-category-context','1');
    await page.goto(statsUrl());
    await page.getByRole('columnheader', { name: 'Készlet', exact: true }).getByRole('link').click();
    await page.getByRole('columnheader', { name: /^Készlet/  }).getByRole('link').click();
    await page.getByRole('button', { name: 'Összes kibontása', exact: true }).click();
    expect(await page.locator('[data-listing-table] [data-category-statistic]').evaluateAll(rows => rows.map(row=>Number(row.dataset.categoryStatistic)))).toEqual([fixture.root,fixture.child,fixture.leaf,fixture.sibling]);
    await openFilters(page); await page.getByLabel('Készletállapot', { exact: true }).selectOption('low'); await applyFilters(page);
    await expect(page.locator('[data-category-summary="physical"]')).toHaveText('135 db');
    await expect(page.locator('[data-detail-summary]')).toContainText('65 db'); // child+leaf union, never 90
    await expect(tableRow(page,fixture.leaf)).toBeVisible();
});

test('a lapos nézet lapozható és a mezőválasztó, valamint a nézetpreferencia megmarad', async ({ page }) => {
    await page.goto('/categories/statistics?mode=flat&search='+fixture.key+'&per_page=15');
    await expect(page.locator('[data-listing-table] [data-category-statistic]')).toHaveCount(15);
    await page.locator('[data-listing-sort-trigger]').click();
    const sort = page.getByRole('dialog', { name: 'Rendezés beállítása', exact: true });
    await sort.getByLabel('Elsődleges szempont', { exact: true }).selectOption('physical');
    await sort.getByRole('button', { name: '+ Másodlagos rendezés hozzáadása', exact: true }).click();
    await sort.getByLabel('Másodlagos szempont', { exact: true }).selectOption('category_name');
    await sort.getByLabel('Másodlagos irány', { exact: true }).selectOption('desc');
    await sort.getByRole('button', { name: 'Rendezés alkalmazása', exact: true }).click();
    await expect(page).toHaveURL(url => url.searchParams.get('then_by') === 'category_name' && url.searchParams.get('then_dir') === 'desc' && url.searchParams.get('per_page') === '15');
    await page.getByRole('link', { name: /Következő/ }).click();
    await expect(page).toHaveURL(url=>url.searchParams.get('page')==='2');
    await page.getByRole('button', { name: 'Kártyás nézet', exact: true }).click();
    await expect(page.locator('[data-listing-cards]')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Mezők', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Mezők', exact: true }).click();
    const fields = page.getByRole('dialog', { name: 'Kártyák mezői', exact: true });
    await expect(fields.getByRole('checkbox', { name: 'Állapot oszlop megjelenítése', exact: true })).toBeDisabled();
    await fields.getByRole('checkbox', { name: 'Készlet oszlop megjelenítése', exact: true }).uncheck();
    await page.keyboard.press('Escape');
    await expect(page.locator('[data-listing-cards] [data-listing-column="stock"]:visible')).toHaveCount(0);
    await page.reload();
    await expect(page.getByRole('button', { name: 'Kártyás nézet', exact: true })).toHaveAttribute('aria-pressed','true');
    await expect(page.locator('[data-listing-cards] [data-listing-column="stock"]:visible')).toHaveCount(0);
});

test('hosszú nevek és nagy értékek mellett a mobilos és asztali nézet nem lóg ki', async ({ page }) => {
    for (const width of [320,375,768,1024,1440,1920,2048]) {
        await page.setViewportSize({width,height:900});
        await page.goto('/categories/statistics?category_id='+fixture.long);
        await expect(page.getByRole('heading', { name: 'Kategóriastatisztika', exact: true })).toBeVisible();
        const view = page.locator(width<768?'[data-listing-cards]':'[data-listing-table]');
        await expect(view).toBeVisible();
        await view.locator('summary').click();
        await expect(view).toContainText('214 748 364 678 525 163,53 Ft');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        if(width>=1024) expect(await view.evaluate(el=>el.scrollWidth<=el.clientWidth)).toBe(true);
    }
});

test('JavaScript nélkül a teljes kategóriafa és a szűrő is hozzáférhető', async ({ browser }) => {
    const context=await browser.newContext({javaScriptEnabled:false}); const page=await context.newPage();
    try {
        await login(page); await page.goto(statsUrl());
        await expect(tableRow(page,fixture.leaf)).toBeVisible();
        await expect(page.getByLabel('Készletállapot', { exact: true })).toBeVisible();
        await expect(page.locator('[data-category-summary="physical"]')).toHaveText('135 db');
    } finally { await context.close(); }
});

test('a diagramok pontos értékekkel fúrhatók le és a táblázat keresése nem módosítja az elemzési hatókört', async ({ page }) => {
    await page.goto(statsUrl());
    const chart = page.locator('[data-stock-distribution]');
    const categories = chart.locator('[data-distribution-group-panel="category"]');
    await expect(categories.locator('[data-distribution-item="direct"]')).toContainText('15 db');
    await chart.locator('[data-distribution-metric]').selectOption('physical');
    await expect(categories.locator('[data-distribution-item="direct"] [data-distribution-number="physical"]')).toHaveText('20 db');
    await expect(categories.locator('[data-distribution-item="'+fixture.child+'"] [data-distribution-number="physical"]')).toHaveText('65 db');
    await chart.locator('[data-distribution-metric]').selectOption('stock_value');
    await expect(chart.locator('[data-distribution-value]')).toHaveText('39,15 Ft');
    await expect(categories.locator('[data-distribution-item="'+fixture.child+'"] [data-distribution-number="stock_value"]')).toHaveText('18,85 Ft');
    const child = categories.locator('[data-distribution-item="'+fixture.child+'"] a');
    await child.focus(); await page.keyboard.press('Enter');
    await expect(page).toHaveURL(url=>url.searchParams.get('category_id')===String(fixture.child));
    await expect(page.locator('[data-category-summary="physical"]')).toHaveText('65 db');
    await page.getByRole('navigation', { name: 'Elemzett kategória útvonala' }).getByRole('link', { name: fixture.key+' Gépek', exact: true }).click();
    await expect(page.locator('[data-category-summary="physical"]')).toHaveText('135 db');
    await page.goBack(); await expect(page.locator('[data-category-summary="physical"]')).toHaveText('65 db');
    await page.goForward(); await expect(page.locator('[data-category-summary="physical"]')).toHaveText('135 db');
    await page.getByRole('combobox', { name:'Kategóriastatisztika keresése', exact:true }).fill('akkumulatoros');
    await page.keyboard.press('Escape'); await page.getByRole('combobox', { name:'Kategóriastatisztika keresése', exact:true }).press('Enter');
    await expect(page.locator('[data-detail-summary]')).toContainText('25 db');
    await expect(page.locator('[data-category-summary="physical"]')).toHaveText('135 db');
    await expect(page.locator('[data-category-summary="low"]')).toHaveText('2');
});

test('a fa valódi mélységet, azonos nyílhelyet és stabil oszlopokat tart lenyitáskor', async ({ page }) => {
    await page.setViewportSize({width:1440,height:900}); await page.goto(statsUrl());
    const positions = await page.locator('[data-listing-table] th').evaluateAll(nodes=>nodes.filter(node=>node.offsetParent!==null).map(node=>node.getBoundingClientRect().x));
    await page.getByRole('button', {name:'Összes kibontása',exact:true}).click();
    const label = id => tableRow(page,id).locator('[data-tree-label]');
    const [root,child,leaf,sibling] = await Promise.all([fixture.root,fixture.child,fixture.leaf,fixture.sibling].map(id=>label(id).boundingBox()));
    expect(child.x-root.x).toBeGreaterThanOrEqual(19); expect(leaf.x-child.x).toBeGreaterThanOrEqual(19);
    expect(Math.abs(sibling.x-child.x)).toBeLessThanOrEqual(1);
    const after = await page.locator('[data-listing-table] th').evaluateAll(nodes=>nodes.filter(node=>node.offsetParent!==null).map(node=>node.getBoundingClientRect().x));
    expect(after).toEqual(positions);
    expect(await tableRow(page,fixture.child).locator('[data-tree-guide]').evaluate(el=>getComputedStyle(el).backgroundImage)).toContain('repeating-linear-gradient');
    await page.locator('[data-listing-table] button[aria-label="Táblázat oszlopai"]').click();
    const panel=page.getByRole('dialog',{name:'Táblázat oszlopai',exact:true});
    const trigger=page.getByRole('button',{name:'Táblázat oszlopai',exact:true});
    for(const height of [900,700,1080]) {
        await page.setViewportSize({width:1440,height});
        await trigger.scrollIntoViewIfNeeded();
        if(await trigger.getAttribute('aria-expanded')!=='true') await trigger.click();
        await expect.poll(async()=>{const [p,t]=await Promise.all([panel.boundingBox(),trigger.boundingBox()]); return !!p&&!!t&&p.x>=0&&p.y>=0&&p.y+p.height<=height+1&&Math.abs(p.x+p.width-(t.x+t.width))<12;}).toBe(true);
    }
});

test('a kategórialista összevont mezői a régi preferenciákat átveszik és más listát nem törölnek', async ({ page }) => {
    await page.goto('/categories?category_id='+fixture.root);
    const account=await page.locator('body').getAttribute('data-listing-user');
    await page.evaluate(account=>{
        localStorage.setItem(`inventory.user.${account}.categories.columns`, JSON.stringify({products_count:false,children_count:false,default_item_min_stock:false,aggregate_min_stock:true}));
        localStorage.setItem(`inventory.user.${account}.stock.columns`, '{"sku":false}');
    }, account);
    await page.reload();
    await expect(page.getByRole('columnheader',{name:'Termékek és alkategóriák',exact:true})).toBeHidden();
    await expect(page.getByRole('columnheader',{name:'Minimumok',exact:true})).toBeVisible();
    const name=page.locator('[data-listing-table] td[data-listing-column="category_name"]');
    expect((await name.innerText()).split(fixture.key+' Gépek').length-1).toBe(1);
    await page.getByRole('button',{name:'Táblázat oszlopai',exact:true}).click();
    const columns=page.getByRole('dialog',{name:'Táblázat oszlopai',exact:true});
    await columns.getByRole('checkbox',{name:'Termékek és alkategóriák oszlop megjelenítése',exact:true}).check();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('columnheader',{name:'Termékek és alkategóriák',exact:true})).toBeVisible();
    expect(await page.evaluate(account=>localStorage.getItem(`inventory.user.${account}.stock.columns`),account)).toBe('{"sku":false}');
});

test('a felső kereshető kategóriaszűrő és a gyors raktárváltás az utolsó választást mutatja', async ({ page }) => {
    await page.goto(statsUrl());
    const category=page.getByRole('combobox',{name:'Kategória',exact:true});
    await category.fill(fixture.key+' akkumulatoros');
    await page.getByRole('listbox',{name:'Elemzési kategóriaágak',exact:true}).getByRole('option').first().click();
    await expect(page).toHaveURL(url=>url.searchParams.get('category_id')===String(fixture.leaf));
    await expect(page.locator('[data-category-summary="physical"]')).toHaveText('25 db');
    await page.getByRole('button',{name:'Kategóriaszűrő törlése',exact:true}).click();
    await expect(page).toHaveURL(url=>!url.searchParams.get('category_id'));
    await page.goto(statsUrl());
    const changed = await page.locator('#statistics-warehouse').evaluate((select,ids)=>{
        select.value=String(ids[0]); select.dispatchEvent(new Event('change',{bubbles:true}));
        select.value=String(ids[1]); select.dispatchEvent(new Event('change',{bubbles:true}));
        return { warehouse: select.value, scope: select.form.elements.namedItem('scope').value, valid: select.form.checkValidity() };
    }, [fixture.warehouse,fixture.source]);
    expect(changed).toEqual({warehouse:String(fixture.source),scope:'local',valid:true});
    await expect(page).toHaveURL(url=>url.searchParams.get('warehouse_id')===String(fixture.source));
    await expect(page.locator('[data-category-summary="physical"]')).toHaveText('0 db');
    await expect(page.locator('[data-category-summary="transit"]')).toHaveText('0 db');
});

test('a nulla és ismeretlen diagram nem ad hamis kitárolható értéket', async ({page})=>{
    const edge=JSON.parse(execFileSync('php',['tests/Browser/category-statistics-fixture.php','edge'],{encoding:'utf8'}));
    await page.goto('/categories/statistics?category_id='+edge.empty);
    await expect(page.locator('[data-category-summary="physical"]')).toHaveText('0 db');
    await expect(page.getByText('Nincs fizikai készlet.',{exact:true})).toBeVisible();
    await expect(page.locator('[data-distribution-empty="available"]:visible')).toBeVisible();
    await page.goto('/categories/statistics?category_id='+edge.unknown);
    await expect(page.locator('[data-category-summary="available"]')).toHaveText('Nem állapítható meg');
    await expect(page.locator('[data-category-analytics-charts]')).toContainText('A tárolási bontás nem állapítható meg.');
    await expect(page.locator('[data-distribution-bar="available"]')).toHaveCount(0);
    await expect(page.locator('[data-stock-distribution]')).toContainText('sávok nélkül');
});

test('a mély fa mobilon korlátozott behúzással és teljes útvonallal olvasható', async ({page})=>{
    const deep=JSON.parse(execFileSync('php',['tests/Browser/category-statistics-fixture.php','deep'],{encoding:'utf8'}));
    for(const width of [320,1440]) {
        await page.setViewportSize({width,height:900});
        await page.goto('/categories/statistics?category_id='+deep.nodes[0]);
        await page.getByRole('button',{name:'Összes kibontása',exact:true}).click();
        const region=page.locator(width<768?'[data-listing-cards]':'[data-listing-table]');
        const root=region.locator('[data-tree-label="'+deep.nodes[0]+'"]');
        const leaf=region.locator('[data-tree-label="'+deep.nodes.at(-1)+'"]');
        await expect(leaf).toBeVisible();
        const [a,b]=await Promise.all([root.boundingBox(),leaf.boundingBox()]);
        expect(b.x-a.x).toBeGreaterThanOrEqual(width<768?35:119);
        expect(b.x-a.x).toBeLessThanOrEqual(width<768?37:121);
        await expect(region.locator('[data-category-statistic="'+deep.nodes.at(-1)+'"]')).toContainText('11. szint');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    }
});

test('a raktári statisztika készletmutatói és megoszlása ugyanazokat a pontos értékeket mutatják', async ({page})=>{
    await page.goto('/warehouses/statistics');
    const chart=page.locator('[data-stock-distribution]');
    await chart.locator('[data-distribution-metric]').selectOption('physical');
    const warehouse=chart.locator('[data-distribution-item="'+fixture.warehouse+'"]');
    await expect(warehouse.locator('[data-distribution-number="physical"]')).toHaveText('2 147 483 787 db');
    await warehouse.getByRole('link').click();
    await expect(page).toHaveURL(url=>url.searchParams.get('warehouse_id')===String(fixture.warehouse));
    await expect(page.locator('[data-warehouse-metric="physical"]')).toHaveText('2 147 483 787 db');
    await expect(page.locator('[data-warehouse-metric="available"]')).toHaveText('2 147 483 762 db');
    await expect(page.locator('[data-warehouse-metric="stock_value"]')).toHaveText('214 748 364 678 525 204,13 Ft');
    await expect(page.locator('[data-stock-distribution]')).toHaveCount(0);
    await expect(page.getByRole('button',{name:'Statisztika PDF',exact:true})).toBeVisible();
});


test('a nem folytonos kategóriaazonosítók sem duplázzák meg a főág és gyermekág megoszlását', async ({ page }) => {
    const sparse=JSON.parse(execFileSync('php',['tests/Browser/category-statistics-fixture.php','sparse'],{encoding:'utf8'}));
    await page.goto('/categories/statistics?warehouse_id='+sparse.warehouse);
    const groups=page.locator('[data-distribution-group-panel="category"]');
    await expect(page.locator('[data-category-summary="physical"]')).toHaveText('7 db');
    await expect(groups.locator('[data-distribution-item="'+sparse.root+'"] [data-distribution-number="available"]')).toHaveText('7 db');
    await expect(groups.locator('[data-distribution-item="'+sparse.child+'"]')).toHaveCount(0);
    await groups.locator('[data-distribution-item="'+sparse.root+'"] a').click();
    await expect(page).toHaveURL(url=>url.searchParams.get('category_id')===String(sparse.root));
    await expect(page.locator('[data-category-summary="physical"]')).toHaveText('7 db');
    await expect(groups.locator('[data-distribution-item="'+sparse.child+'"] [data-distribution-number="available"]')).toHaveText('7 db');
});
