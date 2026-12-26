import {openModuleLink} from './module-navigation-helpers';
import {test, expect} from '@playwright/test';

test('alacsony ablakban a navigáció görgethető, a modulok és lapműveletek elérhetők', async ({page}) => {
    await page.setViewportSize({width:320,height:256});
    await page.goto('/login');
    await page.getByLabel('E-mail-cím', {exact:true}).fill('warehouse-admin@example.test');
    await page.getByLabel('Jelszó', {exact:true}).fill('browser-test-password');
    await page.getByRole('button', {name:'Bejelentkezés',exact:true}).click();
    await page.goto('/stock');
    await page.evaluate(() => {document.documentElement.style.fontSize='24px';});
    const header = page.locator('[data-app-topbar]');
    await expect(header).toHaveCSS('position','relative');
    const navigation = header.getByRole('navigation', {name:'Készletmodul nézetei'});
    await (await openModuleLink(navigation,'Statisztika')).click();
    await expect(page).toHaveURL(/stock\/statistics/);
    await page.evaluate(() => {document.documentElement.style.fontSize='24px';});
    await (await openModuleLink(navigation,'Készletlista')).click();
    await page.evaluate(() => {document.documentElement.style.fontSize='24px';});
    await page.getByRole('button',{name:'Kártyás nézet',exact:true}).click();
    await page.getByRole('button',{name:'Mezők',exact:true}).click();
    const panel = page.getByRole('dialog',{name:'Kártyák mezői',exact:true});
    await expect(panel).toBeVisible();
    await panel.getByRole('button',{name:'Alapbeállítások visszaállítása'}).click();
    await page.keyboard.press('Escape');
    await page.getByRole('button',{name:'Navigációs menü',exact:true}).click();
    const menu = page.getByRole('navigation',{name:'Mobil főmenü',exact:true});
    await menu.getByRole('link',{name:'Raktárak',exact:true}).click();
    await expect(page).toHaveURL(/warehouses/);
    await page.goto('/stock');
    for (const width of [320,375,768,1024,1440,1920,2048]) {
        await page.setViewportSize({width,height:800});
        await expect(header).toHaveCSS('position','sticky');
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    }
    // The offset follows a height-only media-query change, even if the header's own height stays equal.
    await page.setViewportSize({width:1440,height:400});
    await expect(header).toHaveCSS('position','relative');
    await expect.poll(() => page.locator('.app-shell').evaluate(el => el.style.getPropertyValue('--app-topbar-height'))).toBe('0px');
    await page.setViewportSize({width:1440,height:800});
    await expect(header).toHaveCSS('position','sticky');
    await expect.poll(() => page.locator('.app-shell').evaluate(el => parseInt(el.style.getPropertyValue('--app-topbar-height')))).toBeGreaterThan(0);
});
