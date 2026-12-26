import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
let f;
test.beforeAll(()=>{f=JSON.parse(execFileSync('php',['tests/Browser/product-analysis-pdf-fixture.php'],{encoding:'utf8'}));});
async function open(page){
 await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(f.admin);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);
 await page.goto('/products/statistics?product_id='+f.product);await page.getByRole('button',{name:'Statisztika PDF',exact:true}).click();const dialog=page.getByRole('dialog');await expect(dialog).toHaveAccessibleName('Termékstatisztika előnézete');return dialog;
}
for(const width of [320,375,768,1024,1280,1440,1920])test(`közös PDF fejléc, változatlan kapcsoló és dokumentum ${width}px`,async({page})=>{
 await page.setViewportSize({width,height:width<768?568:720});const d=await open(page);
 await expect.poll(()=>d.evaluate(el=>!Alpine.$data(el.closest('[data-pdf-preview]')).loading)).toBe(true);
 await page.waitForLoadState('networkidle');
 const button=d.locator('[data-pdf-settings-toggle]');await expect(button).toHaveCount(1);await expect(button).toHaveAttribute('aria-expanded','true');
 await d.evaluate(el=>{window.pdfLayoutBefore={button:el.querySelector('[data-pdf-settings-toggle]'),frame:el.querySelector('iframe'),src:el.querySelector('iframe').src,options:JSON.stringify(Alpine.$data(el.closest('[data-pdf-preview]')).options)};});
 const before=await button.boundingBox(),frameBefore=await d.locator('iframe').boundingBox();let requests=0;page.on('request',r=>{if(r.url().includes('/riportok/termekstatisztika.pdf'))requests++;});
 await button.click();await expect(button).toBeFocused();await expect(button).toHaveAttribute('aria-expanded','false');await expect(button).toHaveAttribute('aria-label','PDF testreszabása');await expect(d.locator('aside')).toBeHidden();
 const after=await button.boundingBox(),frameAfter=await d.locator('iframe').boundingBox();expect(after.x).toBeCloseTo(before.x,0);expect(after.y).toBeCloseTo(before.y,0);
 if(width>=768)expect(frameAfter.width).toBeGreaterThan(frameBefore.width+200);else expect(frameAfter.height).toBeGreaterThan(frameBefore.height+100);
 await page.keyboard.press('Space');await expect(button).toHaveAttribute('aria-expanded','true');await expect(button).toBeFocused();await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
 expect(await d.evaluate(el=>window.pdfLayoutBefore.button===el.querySelector('[data-pdf-settings-toggle]')&&window.pdfLayoutBefore.frame===el.querySelector('iframe')&&window.pdfLayoutBefore.src===el.querySelector('iframe').src&&window.pdfLayoutBefore.options===JSON.stringify(Alpine.$data(el.closest('[data-pdf-preview]')).options))).toBe(true);expect(requests).toBe(0);
 await d.locator('h3').evaluate(el=>el.textContent='Árvíztűrő hosszú magyar dokumentumcím '.repeat(8));
 expect(await d.evaluate(el=>el.scrollWidth<=el.clientWidth)).toBe(true);
 const title=await d.locator('h3').boundingBox(),actions=await d.locator('header a').first().boundingBox();expect(title.x).toBeGreaterThan(before.x+before.width-1);expect(title.y+title.height<=actions.y||title.x+title.width<=actions.x).toBe(true);
 await button.click();await page.keyboard.press('Tab');expect(await page.evaluate(()=>document.activeElement.closest('aside')===null)).toBe(true);
 await page.keyboard.press('Escape');await expect(d).toBeHidden();expect(await page.evaluate(()=>document.body.style.overflow)).not.toBe('hidden');
});
test('PDF fejléc érintéssel, alacsony és nagyított nézetben',async({browser})=>{
 const context=await browser.newContext({hasTouch:true,viewport:{width:375,height:420}});try{const page=await context.newPage();const d=await open(page);await page.evaluate(()=>document.documentElement.style.zoom='1.25');const button=d.locator('[data-pdf-settings-toggle]');await button.tap();await expect(button).toHaveAttribute('aria-expanded','false');await button.tap();await expect(button).toHaveAttribute('aria-expanded','true');await d.getByRole('button',{name:'Előnézet bezárása',exact:true}).tap();await expect(d).toBeHidden();}finally{await context.close();}
});
