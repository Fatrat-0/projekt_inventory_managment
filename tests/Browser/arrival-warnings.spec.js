import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {mkdirSync} from 'node:fs';

test.use({trace:'off',screenshot:'off',video:'off'});
async function capture(locator,name){
    if(process.env.INVENTORY_ARRIVAL_CAPTURE!=='1')return;
    mkdirSync('tests/Browser/.runtime',{recursive:true});
    await locator.screenshot({path:`tests/Browser/.runtime/arrival-warning-${name}.png`});
}
for(const [mode,label] of [['long','Hosszú ideje úton'],['current','3 igény érkezési határideje lejárt'],['history','3 igény késéssel átvéve'],['both','3 igény érkezési határideje lejárt']]){
    test(`arrival warning ${mode} agrees in table and cards`,async({page,baseURL})=>{
        const fixture=JSON.parse(execFileSync('php',['tests/Browser/prepare-arrival-warnings.php',mode],{encoding:'utf8'}));
        await page.context().addCookies([{name:'inventory_browser_test_time',value:'2026-12-27T12:00:00Z',url:baseURL}]);
        await page.goto('/login');
        await page.getByLabel('E-mail-cím',{exact:true}).fill('warehouse-admin@example.test');
        await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');
        await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();
        await expect(page).toHaveURL(/dashboard/);
        await page.goto('/shipments?search='+fixture.number);
        for(const view of ['[data-listing-table]','[data-listing-cards]']){
            const alerts=page.locator(view+' [data-listing-alert]');
            await expect(alerts.filter({hasText:label})).toHaveCount(1);
            await expect(alerts).toHaveCount(mode==='both'?2:1);
            if(mode==='both')await expect(alerts.filter({hasText:'Késéssel indult'})).toHaveCount(1);
        }
        await capture(page.locator('[data-listing-table]'),mode);
        await page.setViewportSize({width:390,height:844});
        await expect(page.locator('[data-listing-cards]')).toBeVisible();
        if(mode==='both')await capture(page.locator('[data-listing-cards]'),'mobile');
        await page.evaluate(()=>document.documentElement.style.fontSize='20px');
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    });
}
