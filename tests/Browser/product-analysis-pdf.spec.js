import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {writeFileSync,unlinkSync} from 'node:fs';
import {join} from 'node:path';
import {tmpdir} from 'node:os';
import {randomUUID} from 'node:crypto';
let f;
test.beforeAll(()=>{f=JSON.parse(execFileSync('php',['tests/Browser/product-analysis-pdf-fixture.php'],{encoding:'utf8'}));});
async function login(page,email=f.admin){await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);}
async function pdfText(page,d){const url=await d.getByRole('link',{name:'PDF letöltése',exact:true}).getAttribute('href');const r=await page.request.get(url);expect(r.status()).toBe(200);expect(r.headers()['content-type']).toContain('application/pdf');const file=join(tmpdir(),'product-pdf-'+randomUUID()+'.pdf');try{writeFileSync(file,await r.body());return execFileSync('pdftotext',['-layout','-enc','UTF-8',file,'-'],{encoding:'utf8'});}finally{unlinkSync(file);}}
for(const [kind,label,title] of [['statistics','Statisztika PDF','Termékstatisztika előnézete'],['abc','ABC-elemzés PDF','ABC-elemzés előnézete']])for(const width of [1440,320]){
 test(`${kind} PDF teljes előnézeti szerződés, ${width}px`,async({page})=>{
  await login(page);await page.setViewportSize({width,height:width===320?568:800});await page.goto('/products/'+kind+'?scope=local&warehouse_id='+f.target+'&product_id='+f.product+'&basis=issue');
  const state=page.url(),prefs=await page.evaluate(()=>JSON.stringify(localStorage));const trigger=page.getByRole('button',{name:label,exact:true});await trigger.focus();await page.keyboard.press('Enter');const d=page.getByRole('dialog',{name:title,exact:true});await expect(d).toBeVisible();
  await d.getByLabel('Dokumentum címe',{exact:true}).fill('Őrzött termékelemzés');await d.getByRole('button',{name:'Fekvő (A4)',exact:true}).click();const text=await pdfText(page,d);expect(text).toContain('Őrzött termékelemzés');expect(text).not.toContain(f.secretName);
  const separate=await d.getByRole('link',{name:'Előnézet külön lapon',exact:true}).getAttribute('href');expect(new URL(separate).searchParams.get('preview')).toBe('1');const preview=await page.request.get(separate);expect(preview.status()).toBe(200);expect(preview.headers()['content-disposition']).toContain('inline');
  expect(await d.evaluate(el=>el.scrollWidth<=el.clientWidth)).toBe(true);await page.keyboard.press('Escape');await expect(d).toBeHidden();await expect(trigger).toBeFocused();expect(page.url()).toBe(state);expect(await page.evaluate(()=>JSON.stringify(localStorage))).toBe(prefs);
 });
}
test('a függő opciók megmaradnak, az üres és az önálló ABC-tartalom helyesen vált',async({page})=>{
 await login(page);await page.goto('/products/statistics?product_id='+f.product);await page.getByRole('button',{name:'Statisztika PDF',exact:true}).click();const d=page.getByRole('dialog',{name:'Termékstatisztika előnézete',exact:true});
 const parent=d.getByLabel('ABC-elemzés',{exact:true}),child=d.getByLabel('Részletes ABC-besorolás',{exact:true});await parent.check();await child.check();await parent.uncheck();await expect(child).toBeHidden();await parent.check();await expect(child).toBeChecked();
 for(const input of await d.locator('fieldset > div:not([x-show]) input[type=checkbox]').all())await input.uncheck();
 await expect(d.locator('iframe')).toHaveCount(0);for(const name of ['PDF letöltése','Előnézet külön lapon']){const link=d.getByRole('link',{name,exact:true});await expect(link).toHaveAttribute('aria-disabled','true');await expect(link).not.toHaveAttribute('href',/.+/);}
 await parent.check();await expect(d.locator('iframe')).toHaveCount(1);const text=await pdfText(page,d);expect(text).toContain('ABC-elemzés');expect(text).toContain(f.sku);expect(text).not.toContain('Top 10');
 await d.getByRole('button',{name:'Alapbeállítások visszaállítása',exact:true}).click();await expect(parent).not.toBeChecked();await expect(d.getByLabel('Részletes terméklista',{exact:true})).not.toBeChecked();
});
test('a képernyő forgalmi kijelölése átkerül, az export saját választása újranyitva megmarad',async({page})=>{
 await login(page);await page.goto('/products/statistics?product_id='+f.product);await page.locator('[data-flow-series="scrap"]').check();await page.getByRole('button',{name:'Statisztika PDF',exact:true}).click();const d=page.getByRole('dialog',{name:'Termékstatisztika előnézete',exact:true});
 await d.getByLabel('Időszaki könyvelt termékforgalom',{exact:true}).check();await expect(d.getByLabel('Selejtezés',{exact:true})).toBeChecked();await d.getByLabel('Selejtezés',{exact:true}).uncheck();await page.keyboard.press('Escape');await page.getByRole('button',{name:'Statisztika PDF',exact:true}).click();await expect(d.getByLabel('Selejtezés',{exact:true})).not.toBeChecked();
});
test('a worker mennyiségi PDF-et kap, ABC- vagy pénzügyi kerülőutat nem',async({page})=>{
 await login(page,f.supervisor);await page.goto('/products/statistics?scope=local&warehouse_id='+f.target);await page.getByRole('button',{name:'Statisztika PDF',exact:true}).click();const d=page.getByRole('dialog',{name:'Termékstatisztika előnézete',exact:true});
 for(const label of ['Készletérték megjelenítése','ABC-elemzés','ABC-diagram','Részletes ABC-besorolás'])await expect(d.getByLabel(label,{exact:true})).toHaveCount(0);
 expect(await pdfText(page,d)).not.toContain('Ft');const r=await page.request.get('/riportok/abc-elemzes.pdf');expect(r.status()).toBe(403);
 const manipulated=await page.request.get('/riportok/termekstatisztika.pdf?show_value=1&show_abc=1&scope=network');expect(manipulated.status()).toBe(403);
});
test('késői előnézeti esemény, gyors tájolásváltás és bezárás nem hoz vissza régi dokumentumot',async({page})=>{
 await login(page);await page.goto('/products/abc?product_id='+f.product);await page.getByRole('button',{name:'ABC-elemzés PDF',exact:true}).click();const d=page.getByRole('dialog',{name:'ABC-elemzés előnézete',exact:true});await expect(d.locator('iframe')).toHaveCount(1);await d.locator('iframe').evaluate(el=>window.obsoleteProductPdf=el);
 await d.getByRole('button',{name:'Fekvő (A4)',exact:true}).click();await d.getByLabel('Dokumentum címe',{exact:true}).fill('Legfrissebb ABC');await expect(d.locator('iframe')).toHaveAttribute('src',/Legfrissebb/);await page.evaluate(()=>window.obsoleteProductPdf.dispatchEvent(new Event('load')));expect(await pdfText(page,d)).toContain('Legfrissebb ABC');
 await page.keyboard.press('Escape');await page.evaluate(()=>window.obsoleteProductPdf.dispatchEvent(new Event('load')));await expect(d).toBeHidden();await page.getByRole('button',{name:'ABC-elemzés PDF',exact:true}).click();await expect(d.getByLabel('Dokumentum címe',{exact:true})).toHaveValue('Legfrissebb ABC');
});
test('az ABC PDF érintéssel is használható alacsony mobilablakban',async({browser})=>{
 const context=await browser.newContext({hasTouch:true,viewport:{width:375,height:568}});try{const page=await context.newPage();await login(page);await page.goto('/products/abc?product_id='+f.product);const trigger=page.getByRole('button',{name:'ABC-elemzés PDF',exact:true});await trigger.tap();const d=page.getByRole('dialog',{name:'ABC-elemzés előnézete',exact:true});await expect(d).toBeVisible();await d.getByRole('button',{name:'Előnézet bezárása',exact:true}).tap();await expect(d).toBeHidden();await expect(trigger).toBeFocused();}finally{await context.close();}
});
