import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';

async function login(page) {
    await page.goto('/login'); await page.getByLabel('E-mail-cím',{exact:true}).fill('warehouse-admin@example.test');
    await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');
    await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click(); await expect(page).toHaveURL(/dashboard/);
}
const tip=page=>page.locator('[data-context-help-panel]:popover-open');
const picker=page=>page.getByRole('button',{name:'Táblázat oszlopai',exact:true});
const panel=page=>page.getByRole('dialog',{name:'Táblázat oszlopai',exact:true});
let fixture;
test.beforeAll(()=>{ fixture=JSON.parse(execFileSync('php',['tests/Browser/context-help-fixture.php'],{encoding:'utf8'})); });
test.beforeEach(async({page})=>{await login(page);});

test('a súgó hoverrel, kattintással és fókuszból használható, Escape nem zárja be az oszlopválasztót',async({page})=>{
    const errors=[];page.on('pageerror',error=>errors.push(error.message));
    await page.goto('/stock?sort_by=product_name&then_by=warehouse_name&then_dir=desc'); const url=page.url();
    await picker(page).click(); const columns=panel(page);
    const physical=columns.getByRole('button',{name:'Fizikai készlet értelmezése',exact:true});
    const checkbox=columns.locator('[data-column-key="quantity"]'); const before=await checkbox.isChecked();
    await physical.hover(); await expect(tip(page)).toContainText('fizikailag nyilvántartott');
    await physical.click(); await expect(checkbox).toBeChecked({checked:before});
    await page.keyboard.press('Escape'); await expect(tip(page)).toHaveCount(0); await expect(columns).toBeVisible(); await expect(physical).toBeFocused();
    await page.keyboard.press('Space'); await expect(tip(page)).toBeVisible();
    const direct=columns.getByRole('button',{name:'Közvetlenül kiadható értelmezése',exact:true});
    await direct.focus(); await expect(tip(page)).toHaveCount(1); await expect(tip(page)).toContainText('Rekeszes kitárolás nélkül');
    const required=columns.locator('[data-column-key="quarantined_quantity"]'); await expect(required).toBeDisabled();
    await columns.getByRole('button',{name:'Elkülönített készlet értelmezése',exact:true}).click();
    await expect(tip(page)).toContainText('minősítéséig nem adható ki'); await expect(required).toBeChecked();
    await page.keyboard.press('Escape'); await page.keyboard.press('Escape'); await expect(columns).toBeHidden();
    await expect(page).toHaveURL(url); expect(errors).toEqual([]);
});

test('a fejléc súgója nem rendez, a normál rendezési link és a termékösszkészlet súgója megmarad',async({page})=>{
    await page.goto('/stock?sort_by=product_name'); const url=page.url();
    const header=page.getByRole('columnheader',{name:'Fizikai készlet',exact:true});
    const search=page.locator('[data-listing-toolbar] input[type="search"]');
    await search.focus(); await header.getByRole('button',{name:'Fizikai készlet értelmezése',exact:true}).hover();
    await expect(tip(page)).toBeVisible(); await page.keyboard.press('Escape'); await expect(search).toBeFocused();
    await header.getByRole('button',{name:'Fizikai készlet értelmezése',exact:true}).click();
    await expect(tip(page)).toBeVisible(); await expect(page).toHaveURL(url);
    await page.keyboard.press('Escape'); await header.getByRole('link').click();
    await expect(page).toHaveURL(current=>current.searchParams.get('sort_by')==='quantity');
    const table=page.locator('[data-stock-table]');
    await table.locator('table').evaluate(el=>el.style.minWidth='140rem');
    await header.getByRole('button',{name:'Fizikai készlet értelmezése',exact:true}).click();
    await expect(tip(page)).toBeVisible();
    // With different fixture names, the last column widths vary. Choose the edge that actually clips this trigger.
    const scrollTarget = await header.getByRole('button',{name:'Fizikai készlet értelmezése',exact:true}).evaluate(el=>{
        const viewport=el.closest('[data-listing-table]');
        const position=el.getBoundingClientRect().left-viewport.getBoundingClientRect().left+viewport.scrollLeft;
        return position>=viewport.clientWidth ? 0 : viewport.scrollWidth-viewport.clientWidth;
    });
    await table.evaluate((el,target)=>{el.scrollLeft=target;},scrollTarget);
    await expect(tip(page)).toHaveCount(0);
    await page.goto('/products');
    const stockHelp=page.getByRole('button',{name:'Az összkészlet értelmezése',exact:true});
    await stockHelp.focus(); await expect(tip(page)).toContainText('minden raktárból összesítve');
    await page.keyboard.press('Escape'); await expect(tip(page)).toHaveCount(0);
});

test('a súgó alacsony és nagyított ablakban, belső görgetés után is látható és a képernyőn belül marad',async({page})=>{
    await page.goto('/stock'); await page.getByRole('button',{name:'Táblázatos nézet',exact:true}).click();
    for (const [width,height,font] of [[1440,900,16],[1440,560,16],[320,568,16],[375,500,24],[2048,1080,16]]) {
        await page.setViewportSize({width,height}); await page.evaluate(font=>document.documentElement.style.fontSize=font+'px',font);
        await picker(page).scrollIntoViewIfNeeded(); await picker(page).click();
        const help=panel(page).getByRole('button',{name:'Helyi minimum értelmezése',exact:true});
        await help.scrollIntoViewIfNeeded(); await help.focus(); await expect(tip(page)).toBeVisible();
        const bounds=await tip(page).boundingBox(); expect(bounds.x).toBeGreaterThanOrEqual(7); expect(bounds.y).toBeGreaterThanOrEqual(7);
        expect(bounds.x+bounds.width).toBeLessThanOrEqual(width-7); expect(bounds.y+bounds.height).toBeLessThanOrEqual(height-7);
        expect(await tip(page).evaluate(el=>{const r=el.getBoundingClientRect();return el.contains(document.elementFromPoint(r.x+12,r.y+12));})).toBe(true);
        await page.evaluate(()=>document.dispatchEvent(new Event('fullscreenchange')));
        await expect(tip(page)).toBeVisible();
        await page.keyboard.press('Escape'); await expect(panel(page)).toBeVisible(); await page.keyboard.press('Escape');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    }
});

test('érintéssel is nyitható a kártyás mezők súgója, a nézet és jelölés megmarad',async({browser})=>{
    const context=await browser.newContext({hasTouch:true,viewport:{width:375,height:760}}); const page=await context.newPage();
    try { await login(page); await page.goto('/stock'); await page.getByRole('button',{name:'Mezők',exact:true}).tap();
        const fields=page.getByRole('dialog',{name:'Kártyák mezői',exact:true});
        const help=fields.getByRole('button',{name:'Közvetlenül kiadható értelmezése',exact:true});
        const checked=await fields.locator('[data-column-key="available"]').isChecked();
        await help.tap(); await expect(tip(page)).toContainText('Rekeszes kitárolás nélkül');
        await help.tap(); await expect(tip(page)).toHaveCount(0); await expect(fields).toBeVisible();
        await expect(fields.locator('[data-column-key="available"]')).toBeChecked({checked});
        await page.reload(); await expect(page.getByRole('button',{name:'Kártyás nézet',exact:true})).toHaveAttribute('aria-pressed','true');
    } finally {await context.close();}
});

test('a gyűrű és jelmagyarázat együtt marad, az arányok dinamikusak és a kis pozitív szelet nem nulla',async({page})=>{
    for(const width of [320,375,768,1024,1440,1920,2048]) {
        await page.setViewportSize({width,height:900}); await page.goto('/categories/statistics?category_id='+fixture.category);
        const chart=page.locator('[data-category-analytics-charts] [data-statistics-chart]');
        await expect(chart).toHaveAttribute('data-chart-state','ok');
        const ring=await chart.locator('[data-statistics-ring]').boundingBox(); const legend=await chart.locator('[data-statistics-legend]').boundingBox(); const card=await chart.boundingBox();
        expect(ring.width).toBeGreaterThanOrEqual(200); expect(ring.width).toBeLessThanOrEqual(240);
        expect(Math.abs(ring.x+ring.width/2-card.x-card.width/2)).toBeLessThanOrEqual(1);
        expect(legend.y-ring.y-ring.height).toBeGreaterThanOrEqual(0); expect(legend.y-ring.y-ring.height).toBeLessThanOrEqual(24);
        for(const [name,quantity,percent] of [['Tárhelyen','794 db','22,0%'],['Szabadon álló, nem elkülönített','2 432 db','67,4%'],['Elkülönítve','63 db','1,7%'],['Összekészítve','320 db','8,9%'],['Betárolásra vár','1 db','0,03%']]) {
            const row=chart.locator('[data-statistics-legend-row]').filter({has:page.getByText(name,{exact:true})});
            await expect(row.locator('[data-statistics-amount]')).toHaveText(quantity); await expect(row.locator('[data-statistics-percentage]')).toHaveText(percent);
            const [label,value]=await Promise.all([row.locator('dt').boundingBox(),row.locator('dd').boundingBox()]); expect(label.x+label.width).toBeLessThanOrEqual(value.x+1);
        }
        expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    }
    const list=page.locator('[data-distribution-group-panel="category"] ul');
    expect(await list.evaluate(el=>el.scrollHeight>el.clientHeight)).toBe(true);
    await list.scrollIntoViewIfNeeded();
    await list.evaluate(el=>{el.scrollTop=el.scrollHeight;});
    await expect(list.locator('[data-distribution-item="'+fixture.children.at(-1)+'"]')).toBeInViewport();
    await page.setViewportSize({width:375,height:900}); await page.evaluate(()=>document.documentElement.style.fontSize='24px');
    const ring=await page.locator('[data-category-analytics-charts] [data-statistics-ring]').boundingBox();
    const legend=await page.locator('[data-category-analytics-charts] [data-statistics-legend]').boundingBox();
    expect(legend.y-ring.y-ring.height).toBeLessThanOrEqual(25);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
    await page.evaluate(()=>document.documentElement.style.fontSize='16px');
    await page.goto('/warehouses/statistics?warehouse_id='+fixture.warehouse);
    const stock=page.getByRole('region',{name:'Helyi készlet összetétele',exact:true});
    await expect(stock.locator('[data-statistics-percentage]').last()).toHaveText('0,03%');
    await page.goto('/categories/statistics?category_id='+fixture.children[0]);
    expect(await page.locator('[data-distribution-group-panel="category"] ul').evaluate(el=>el.clientHeight)).toBeLessThan(80);
});

test('a túlterhelt kapacitás nem látszik normál 100 százalékos gyűrűnek',async({page})=>{
    execFileSync('php',['tests/Browser/context-help-fixture.php','overload',String(fixture.bin)],{encoding:'utf8'});
    try { await page.goto('/warehouses/statistics?warehouse_id='+fixture.warehouse);
        const chart=page.getByRole('region',{name:'Terhelési kapacitás',exact:true});
        await expect(chart).toHaveAttribute('data-chart-state','overloaded');
        await expect(chart.locator('[data-statistics-ring]')).toHaveCount(0);
        await expect(chart).toContainText('130,0%'); await expect(chart).toContainText('Kapacitástúllépés');
        await expect(chart.locator('[data-statistics-amount]').first()).toHaveText('13 kg');
    } finally {execFileSync('php',['tests/Browser/context-help-fixture.php','restore',String(fixture.bin)],{encoding:'utf8'});}
});
