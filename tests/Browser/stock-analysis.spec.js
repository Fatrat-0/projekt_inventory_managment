import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';

let f;
test.beforeAll(() => { f=JSON.parse(execFileSync('php',['tests/Browser/stock-analysis-fixture.php'],{encoding:'utf8'})); });
async function login(page, email) {
    await page.goto('/login'); await page.getByLabel('E-mail-cím',{exact:true}).fill(email ?? f.admin);
    await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password'); await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click(); await expect(page).toHaveURL(/dashboard/);
}
const stats = extra => '/stock/statistics?'+new URLSearchParams({product_id:String(f.product),...extra});
const shortages = extra => '/stock/shortages?'+new URLSearchParams({product_id:String(f.product),...extra});

test('a három készletfül aktív állapota és a készletlista visszatérési kontextusa megmarad',async({page})=>{
    await login(page); await page.goto('/stock?warehouse_id='+f.target+'&per_page=10&sort_by=sku&sort_dir=desc');
    const nav=page.getByRole('navigation',{name:'Készletmodul nézetei'});
    await expect(nav.getByRole('link',{name:'Készletlista',exact:true})).toHaveAttribute('aria-current','page');
    await nav.getByRole('link',{name:'Statisztika',exact:true}).click();
    await expect(page.getByRole('heading',{name:'Készletstatisztika',exact:true})).toBeVisible();
    await expect(nav.getByRole('link',{name:'Statisztika',exact:true})).toHaveAttribute('aria-current','page');
    await nav.getByRole('link',{name:'Készletlista',exact:true}).click();
    await expect(page).toHaveURL(u=>u.pathname==='/stock'&&u.searchParams.get('warehouse_id')===String(f.target)&&u.searchParams.get('per_page')==='10'&&u.searchParams.get('sort_by')==='sku');
    await nav.getByRole('link',{name:'Készlethiányok',exact:true}).click(); await expect(nav.getByRole('link',{name:'Készlethiányok',exact:true})).toHaveAttribute('aria-current','page');
});

test('a statisztika tényleges értékeket, külön helyi hatókört és közös skálájú lefúrást mutat',async({page})=>{
    await login(page); await page.goto(stats({group:'category'}));
    await expect(page.locator('[data-analysis-summary=physical]')).toHaveText('102 db'); await expect(page.locator('[data-analysis-summary=stock_value]')).toHaveText('29,58 Ft');
    await expect(page.locator('[data-analysis-summary=network]')).toHaveText('102 db');
    await expect(page.locator('[data-stock-distribution] #analysis-metric')).toBeVisible();
    await expect(page.locator('#stock-analysis-form #analysis-metric')).toHaveCount(0);
    await expect(page.locator('[data-availability-comparison=available] [data-availability-percentage]')).toHaveText('100,0%');
    const groups=page.locator('[data-distribution-group-panel=category] [data-distribution-item]');
    const nonzero=groups.filter({has:page.locator('[data-distribution-number=available]',{hasText:'102 db'})}); await expect(nonzero).toHaveCount(1);
    await nonzero.getByRole('link').click(); await expect(page).toHaveURL(u=>u.searchParams.get('category_id')===String(f.root));
    await expect(page.locator('[data-analysis-summary=physical]')).toHaveText('102 db');
    await page.locator('#analysis-warehouse').selectOption(String(f.target)); await expect(page.locator('[data-analysis-summary=physical]')).toHaveText('2 db');
    await expect(page.locator('[data-analysis-summary=network]')).toHaveCount(0);
    await page.locator('#analysis-metric').selectOption('direct'); await page.locator('#analysis-group').selectOption('warehouse');
    await expect(page.locator('[data-distribution-group-panel=warehouse]')).toBeVisible();
    await expect(page.locator('[data-distribution-number=direct]:visible').filter({hasText:'2 db'})).toHaveCount(1);
    await page.getByRole('navigation',{name:'Elemzési visszalépés'}).getByRole('link',{name:'Összes jogosult raktár'}).click(); await expect(page.locator('[data-analysis-summary=physical]')).toHaveText('102 db');
});

test('a szerveroldali termékválasztó a késői választ eldobja és a kiválasztott termékre szűr',async({page})=>{
    await login(page); await page.goto('/stock/statistics?warehouse_id='+f.target);
    let release; const held=new Promise(resolve=>{release=resolve;}); let started;
    const firstStarted=new Promise(resolve=>{started=resolve;});
    await page.route('**/stock/statistics?*',async route=>{
        const u=new URL(route.request().url());
        if(u.searchParams.get('lookup')==='products'&&u.searchParams.get('search')==='Elem'){const response=await route.fetch(); started(); await held; await route.fulfill({response});} else await route.continue();
    });
    const input=page.locator('#analysis-product'); await input.fill('Elem'); await firstStarted;
    await input.fill('NINCS-TALALAT'); await expect(page.getByRole('listbox',{name:'Terméktalálatok'}).getByRole('option')).toHaveCount(0);
    release(); await expect(page.getByRole('option',{name:new RegExp(f.sku)})).toHaveCount(0);
    await input.fill(f.sku); const option=page.getByRole('option',{name:new RegExp(f.sku)}); await expect(option).toBeVisible(); await input.press('ArrowDown'); await input.press('Enter');
    await expect(page).toHaveURL(u=>u.searchParams.get('product_id')===String(f.product)); await expect(page.locator('[data-analysis-summary=physical]')).toHaveText('2 db');
    await page.getByRole('button',{name:'Termékszűrő törlése'}).click(); await expect(page).toHaveURL(u=>!u.searchParams.get('product_id'));
});

test('a helyi és globális hiány nem keveredik, a kritikus mezők nem rejthetők el',async({page})=>{
    await login(page); await page.goto(shortages({})); await expect(page.locator('[data-shortage-row]:visible')).toHaveCount(1);
    await expect(page.locator('[data-shortage-quantity]:visible')).toHaveText('8 db');
    await page.getByRole('button',{name:'Táblázat oszlopai'}).click();
    await expect(page.getByRole('checkbox',{name:'Hiány oszlop megjelenítése'})).toBeDisabled();
    await page.getByRole('checkbox',{name:'Raktár oszlop megjelenítése'}).uncheck(); await page.keyboard.press('Escape');
    await page.getByRole('button',{name:'Kártyás nézet',exact:true}).click(); await expect(page.getByRole('button',{name:'Mezők',exact:true})).toBeVisible();
    await expect(page.locator('[data-shortage-card] [data-shortage-quantity]')).toHaveText('8 db');
    await page.getByRole('link',{name:'Globális készlethiányok',exact:true}).click(); await expect(page.getByText('Nincs a feltételeknek megfelelő készletprobléma.').first()).toBeVisible();
    await expect(page.locator('[data-shortage-summary=global_low]')).toContainText('0');
    await page.getByRole('button',{name:'Készlet és minimum értelmezése',exact:true}).click(); await expect(page.locator('[data-context-help-panel]:popover-open')).toContainText('A termék saját minimuma'); await page.keyboard.press('Escape');
});

test('az utánpótlás a meglévő igényűrlapot tölti ki és egyetlen explicit beküldéssel hoz létre igényt',async({page})=>{
    await login(page); await page.goto(shortages({})); await page.locator('[data-replenishment-direct]:visible').click();
    await expect(page.getByRole('heading',{name:'Utánpótlás áttekintése',exact:true})).toBeVisible();
    await page.locator('[data-replenishment-create]').click();
    await expect(page.locator('input[name=product_id]')).toHaveValue(String(f.product)); await expect(page.locator('input[name=from_warehouse_id]')).toHaveValue(String(f.source)); await expect(page.locator('input[name=to_warehouse_id]')).toHaveValue(String(f.target)); await expect(page.locator('#intent-quantity')).toHaveValue('8');
    await page.locator('#intent-reason').fill('Készlethiány pótlása böngészős ellenőrzésben.');
    await page.getByRole('button',{name:'Igény benyújtása',exact:true}).click(); await expect(page).toHaveURL(/\/atmozgatasok\/igenyek\/\d+/);
    await page.goto('/stock/shortages/'+f.stock); await expect(page.locator('[data-replenishment-planned]')).toHaveText('8 db'); await expect(page.locator('[data-replenishment-create]')).toHaveCount(0);
});

test('a helyi szerepkör csak a saját raktár készletét és engedélyezett utánpótlási adatait látja',async({page})=>{
    await login(page,f.worker); await page.goto(stats({})); await expect(page.locator('[data-analysis-summary=physical]')).toHaveText('2 db');
    await expect(page.locator('#analysis-warehouse')).not.toContainText(f.secretName);
    const response=await page.request.get('/stock/statistics?lookup=products&search=SECRET',{headers:{Accept:'application/json'}}); expect((await response.json()).items).toEqual([]);
    expect((await page.request.get('/stock/statistics?warehouse_id='+f.secret)).status()).toBe(404);
    expect((await page.request.get('/stock/shortages?mode=global')).status()).toBe(403);
    await page.goto(shortages({})); await expect(page.getByRole('link',{name:'Globális készlethiányok',exact:true})).toHaveCount(0);
    await page.locator('[data-replenishment-direct]:visible').click(); await expect(page.locator('[data-replenishment-create]')).toHaveCount(0); await expect(page.getByText('Nincs megfelelő, jogosultság szerint elérhető forrásraktár.')).toBeVisible();
});

test('a hét szélesség, alacsony ablak, nagy betű és hosszú sorok mellett használható mindkét új felület',async({page})=>{
    await login(page);
    for(const path of [stats({}),'/stock/shortages?category_id='+f.root+'&per_page=25']){
        await page.goto(path);
        for(const width of [320,375,768,1024,1440,1920,2048]){
            await page.setViewportSize({width,height:700}); expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
            if(path.includes('shortages')){
                const table=page.getByRole('button',{name:'Táblázatos nézet',exact:true}); await table.click();
                const picker=page.getByRole('button',{name:'Táblázat oszlopai'}); await picker.click();
                const panel=page.locator('[data-listing-columns-panel]:popover-open'); const box=await panel.boundingBox(); expect(box.x).toBeGreaterThanOrEqual(0); expect(box.x+box.width).toBeLessThanOrEqual(width); await page.keyboard.press('Escape');
                if(width>=1440) { const sizes=await page.locator('[data-listing-table]').evaluate(el=>({scroll:el.scrollWidth,client:el.clientWidth})); expect(sizes.scroll,JSON.stringify({width,...sizes})).toBeLessThanOrEqual(sizes.client+1); }
                await page.getByRole('button',{name:'Kártyás nézet',exact:true}).click(); await expect(page.getByRole('button',{name:'Mezők',exact:true})).toBeVisible();
            }
        }
        await page.setViewportSize({width:1024,height:400}); await page.evaluate(()=>document.documentElement.style.fontSize='24px');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(1024);
        await page.evaluate(()=>document.documentElement.style.fontSize='');
    }
});

test('a hiánylista keresése, kétszintű rendezése, lapozása és böngészős visszatérése megőrzi az állapotot',async({page})=>{
    await login(page); await page.goto('/stock/shortages?category_id='+f.root+'&per_page=10');
    await page.locator('#shortage-search').fill('Hosszú'); await page.locator('#shortage-search').press('Enter');
    await expect(page.locator('[data-listing-total]')).toHaveText('13 találat');
    await page.locator('[data-listing-sort-trigger]').click(); const dialog=page.getByRole('dialog',{name:'Rendezés beállítása'});
    await dialog.getByLabel('Elsődleges szempont').selectOption('shortage'); await dialog.getByLabel('Elsődleges irány').selectOption('desc'); await dialog.getByRole('button',{name:/Másodlagos rendezés hozzáadása/}).click(); await dialog.getByLabel('Másodlagos szempont').selectOption('product_name'); await dialog.getByRole('button',{name:'Rendezés alkalmazása'}).click();
    await expect(page).toHaveURL(u=>u.searchParams.get('then_by')==='product_name'&&u.searchParams.get('search')==='Hosszú'); const sorted=page.url();
    await page.locator('[data-listing-table] a[data-sort-field=available]').click(); await page.goBack(); await expect(page).toHaveURL(sorted);
    await page.locator('[data-listing-sort-trigger]').click(); await expect(dialog.getByLabel('Másodlagos szempont')).toHaveValue('product_name'); await dialog.getByRole('button',{name:'Mégse'}).click();
    await page.getByRole('link',{name:'2. oldal'}).click(); await expect(page).toHaveURL(u=>u.searchParams.get('page')==='2'&&u.searchParams.get('then_by')==='product_name');
});
