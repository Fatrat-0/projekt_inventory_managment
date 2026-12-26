import {test, expect} from '@playwright/test';

async function login(page) {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím', {exact:true}).fill('warehouse-admin@example.test');
    await page.getByLabel('Jelszó', {exact:true}).fill('browser-test-password');
    await page.getByRole('button', {name:'Bejelentkezés', exact:true}).click();
    await expect(page).toHaveURL(/dashboard/);
}

async function observePaint(page) {
    await page.evaluate(() => {
        window.columnPaint = [];
        const sample = (phase, target = null) => {
            for (const menu of document.querySelectorAll('[data-listing-columns-panel]:popover-open')) {
                const css = getComputedStyle(menu);
                const rect = menu.getBoundingClientRect();
                const anchor = document.querySelector(`[aria-controls="${menu.id}"]`).getBoundingClientRect();
                const visible = css.visibility === 'visible' && css.display !== 'none';
                window.columnPaint.push({phase, visible, focused:!!target && menu.contains(target),
                    x:rect.x, y:rect.y, width:rect.width, height:rect.height,
                    ax:anchor.x, ay:anchor.y, aw:anchor.width, ah:anchor.height,
                    placement:menu.dataset.placement, left:menu.style.left, top:menu.style.top});
            }
        };
        document.addEventListener('focusin', event => sample('focus', event.target), true);
        const frame = () => {sample('frame'); window.columnPaintFrame = requestAnimationFrame(frame);};
        window.columnPaintFrame = requestAnimationFrame(frame);
    });
}

async function checkPaint(page) {
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    const records = await page.evaluate(() => window.columnPaint);
    expect(records.some(row => row.phase === 'frame' && row.visible), JSON.stringify(records)).toBe(true);
    for (const row of records.filter(row => row.visible || row.focused)) {
        expect(row.left, JSON.stringify(row)).not.toBe('');
        expect(row.top, JSON.stringify(row)).not.toBe('');
        expect(['above','below','viewport'], JSON.stringify(row)).toContain(row.placement);
        expect(row.x).toBeGreaterThanOrEqual(7);
        expect(row.y).toBeGreaterThanOrEqual(7);
        expect(row.x+row.width).toBeLessThanOrEqual(page.viewportSize().width-7);
        expect(row.y+row.height).toBeLessThanOrEqual(page.viewportSize().height-7);
        if (row.placement === 'below') expect(Math.abs(row.y-row.ay-row.ah-4)).toBeLessThanOrEqual(1);
        if (row.placement === 'above') expect(Math.abs(row.y+row.height-row.ay+4)).toBeLessThanOrEqual(1);
    }
}

for (const view of ['table','cards']) {
    test(`a ${view} mezőválasztó első látható képkockája és fókusza már pozicionált`, async ({page}) => {
        await login(page);
        await page.setViewportSize({width:1440,height:900});
        await page.goto('/users/access-overview');
        await page.getByRole('button', {name:view==='table'?'Táblázatos nézet':'Kártyás nézet',exact:true}).click();
        await page.reload();
        await observePaint(page);
        const trigger = page.getByRole('button', {name:view==='table'?'Táblázat oszlopai':'Mezők',exact:true});
        await trigger.click();
        await checkPaint(page);
        await expect(page.locator('[data-context-help-panel]:popover-open')).toHaveCount(0);
        await page.keyboard.press('Escape');
        await expect(trigger).toBeFocused();
        await page.evaluate(() => {window.columnPaint=[];});
        await page.keyboard.press('Enter');
        await checkPaint(page);
        await page.keyboard.press('Escape');
        await trigger.evaluate(el => {el.click();el.click();});
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        await expect(page.locator('[data-listing-columns-panel]:popover-open')).toHaveCount(0);
    });
}

test('az első képkocka más listákon, eltérő szélességen és görgetési helyzetben is helyes', async ({page}) => {
    test.setTimeout(90000);
    await login(page);
    for (const width of [320,375,768,1024,1440,1920,2048]) {
        await page.setViewportSize({width,height:700});
        for (const path of ['/stock','/products']) {
            await page.goto(path);
            await page.evaluate(() => {
                for (const where of ['prepend','append']) {
                    const spacer = document.createElement('div');
                    spacer.style.height = '1000px';
                    document.querySelector('main')[where](spacer);
                }
            });
            await observePaint(page);
            for (const view of ['cards','table']) {
                await page.getByRole('button', {name:view==='table'?'Táblázatos nézet':'Kártyás nézet',exact:true}).click();
                const trigger = page.getByRole('button', {name:view==='table'?'Táblázat oszlopai':'Mezők',exact:true});
                for (const edge of ['top','bottom']) {
                    await trigger.evaluate((el, edge) => {
                        const header = document.querySelector('[data-app-topbar]');
                        const desired = edge === 'bottom' ? innerHeight-70 : header.getBoundingClientRect().height+20;
                        window.scrollBy(0, el.getBoundingClientRect().top-desired);
                    }, edge);
                    await page.evaluate(() => {window.columnPaint=[];});
                    await trigger.click();
                    await checkPaint(page);
                    await page.keyboard.press('Escape');
                }
            }
        }
    }
});
