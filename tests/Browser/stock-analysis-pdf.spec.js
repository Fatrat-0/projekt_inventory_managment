import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { writeFileSync, unlinkSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { randomUUID } from 'node:crypto';

let f;
test.beforeAll(()=>{f=JSON.parse(execFileSync('php',['tests/Browser/stock-analysis-fixture.php'],{encoding:'utf8'}));});
async function login(page,email=f.admin){await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);}
async function text(page,dialog){const url=await dialog.getByRole('link',{name:'PDF letöltése',exact:true}).getAttribute('href');const r=await page.request.get(url);expect(r.status()).toBe(200);expect(r.headers()['content-type']).toContain('application/pdf');const file=join(tmpdir(),'stock-analysis-pdf-'+randomUUID()+'.pdf');try{writeFileSync(file,await r.body());return execFileSync('pdftotext',['-enc','UTF-8',file,'-'],{encoding:'utf8'});}finally{unlinkSync(file);}}
const cases=[['statistics','Statisztika PDF','Készletstatisztika előnézete'],['shortages','Hiánylista PDF','Készlethiányok előnézete'],['replenishment','Javaslatok PDF','Utánpótlási javaslatok előnézete']];
const url=type=>type==='replenishment'?'/stock/shortages/'+f.stock:'/'+'stock/'+type+'?scope=local&product_id='+f.product+'&warehouse_id='+f.target;
for(const [type,label,title] of cases)for(const width of [1440,320]){
 test(type+' PDF a fejlécből nyílik, testreszabható és visszaadja a fókuszt '+width+'px',async({page})=>{
  await login(page);await page.setViewportSize({width,height:800});await page.goto(url(type));
  const state=page.url();const prefs=await page.evaluate(()=>JSON.stringify(localStorage));const trigger=page.getByRole('button',{name:label,exact:true});
  await trigger.focus();await page.keyboard.press('Enter');const dialog=page.getByRole('dialog',{name:title,exact:true});await expect(dialog).toBeVisible();
  await dialog.getByLabel('Dokumentum címe',{exact:true}).fill('Őrzött próba');await dialog.getByRole('button',{name:'Fekvő (A4)',exact:true}).click();
  const pdf=await text(page,dialog);expect(pdf).toContain('Őrzött próba');expect(pdf).toContain(f.sku);expect(pdf).not.toContain(f.secretName);
  const separate=await dialog.getByRole('link',{name:'Előnézet külön lapon',exact:true}).getAttribute('href');expect(new URL(separate).searchParams.get('preview')).toBe('1');
  const actual=await page.request.get(separate);expect(actual.status()).toBe(200);expect(actual.headers()['content-disposition']).toContain('inline');
  await dialog.getByRole('button',{name:'Beállítások elrejtése',exact:true}).click();await expect(dialog.locator('aside')).toBeHidden();
  expect(await dialog.evaluate(el=>el.scrollWidth<=el.clientWidth)).toBe(true);
  await page.keyboard.press('Escape');await expect(dialog).not.toBeVisible();await expect(trigger).toBeFocused();expect(page.url()).toBe(state);expect(await page.evaluate(()=>JSON.stringify(localStorage))).toBe(prefs);
 });
}
test('a hiányexport megtartja a két rendezési szintet és minden listalapot exportál',async({page})=>{
 await login(page);await page.goto('/stock/shortages?scope=local&warehouse_id='+f.target+'&sort_by=sku&sort_dir=desc&then_by=shortage&then_dir=asc&per_page=10&page=2');
 const before=page.url();await page.getByRole('button',{name:'Hiánylista PDF',exact:true}).click();const d=page.getByRole('dialog',{name:'Készlethiányok előnézete',exact:true});
 const link=new URL(await d.getByRole('link',{name:'PDF letöltése',exact:true}).getAttribute('href'));expect(link.searchParams.get('sort_by')).toBe('sku');expect(link.searchParams.get('then_by')).toBe('shortage');expect(link.searchParams.has('page')).toBe(false);
 const pdf=await text(page,d);expect(pdf).toContain(f.sku);expect(pdf).toContain('00');await page.keyboard.press('Escape');expect(page.url()).toBe(before);
});
test('a worker mennyiségi PDF-je ármentes, a hálózati nézetben nincs raktári részletező',async({page})=>{
 await login(page,f.worker);await page.goto(url('statistics'));await page.getByRole('button',{name:'Statisztika PDF',exact:true}).click();let d=page.getByRole('dialog',{name:'Készletstatisztika előnézete',exact:true});
 await expect(d.getByLabel('Fizikai készletérték',{exact:true})).toHaveCount(0);const pdf=await text(page,d);expect(pdf).not.toContain('Ft');expect(pdf).not.toContain(f.secretName);await page.keyboard.press('Escape');
 await page.goto('/stock/statistics?scope=network');await expect(page.getByRole('heading',{name:'403',exact:true})).toBeVisible();
});
test('gyors opcióváltás és bezárás után a régi iframe nem írja felül az új előnézetet',async({page})=>{
 await login(page);await page.goto(url('statistics'));let start,release,finish;const started=new Promise(r=>start=r),held=new Promise(r=>release=r),done=new Promise(r=>finish=r);let first=true;
 await page.route('**/riportok/keszletstatisztika.pdf?*',async route=>{if(!first)return route.continue();first=false;const response=await route.fetch();const body=await response.body();start();await held;try{await route.fulfill({response,body});}catch{/* Detached obsolete iframe cancels its request. */}finally{finish();}});
 await page.getByRole('button',{name:'Statisztika PDF',exact:true}).click();await started;const d=page.getByRole('dialog',{name:'Készletstatisztika előnézete',exact:true});
 await expect(d.locator('iframe')).toBeVisible();await d.locator('iframe').evaluate(el=>window.oldStockPdfFrame=el);
 await d.getByRole('button',{name:'Fekvő (A4)',exact:true}).click();await d.getByLabel('Dokumentum címe',{exact:true}).fill('Legfrissebb változat');
 await expect(d.locator('iframe')).toHaveAttribute('src',/Legfrissebb/);release();await done;await page.evaluate(()=>window.oldStockPdfFrame.dispatchEvent(new Event('load')));
 await expect(d.getByRole('link',{name:'PDF letöltése',exact:true})).toHaveAttribute('href',/Legfrissebb/);
 await page.keyboard.press('Escape');await page.evaluate(()=>window.oldStockPdfFrame.dispatchEvent(new Event('load')));await expect(d).not.toBeVisible();
 await page.getByRole('button',{name:'Statisztika PDF',exact:true}).click();expect(await text(page,d)).toContain('Legfrissebb változat');
 await d.getByRole('button',{name:'Alapbeállítások visszaállítása',exact:true}).click();await expect(d.getByLabel('Dokumentum címe',{exact:true})).toHaveValue('');
});
test('mindhárom új riport érintéssel is megnyitható és bezárható',async({browser})=>{
 const context=await browser.newContext({hasTouch:true,viewport:{width:375,height:812}});const page=await context.newPage();
 try{await login(page);for(const [type,label,title] of cases){await page.goto(url(type));const trigger=page.getByRole('button',{name:label,exact:true});await trigger.tap();const d=page.getByRole('dialog',{name:title,exact:true});await expect(d).toBeVisible();await d.getByRole('button',{name:'Előnézet bezárása',exact:true}).tap();await expect(d).toBeHidden();await expect(trigger).toBeFocused();}}finally{await context.close();}
});

for(const [type,label,title,parent,child] of [
 ['statistics','Statisztika PDF','Készletstatisztika előnézete','Fő készletmutatók','Készletérték megjelenítése'],
 ['shortages','Hiánylista PDF','Készlethiányok előnézete','Szűrt hiánylista','Üres megjegyzési oszlop'],
 ['replenishment','Javaslatok PDF','Utánpótlási javaslatok előnézete','Forrásraktári lehetőségek','Üres megjegyzési oszlop']]){
 test(type+' függő opció megmarad, rejtve nem önálló tartalom',async({page})=>{
  await login(page);await page.goto(url(type));await page.getByRole('button',{name:label,exact:true}).click();const d=page.getByRole('dialog',{name:title,exact:true});
  const p=d.getByLabel(parent,{exact:true}),c=d.getByLabel(child,{exact:true});await c.check();await p.uncheck();await expect(c).toBeHidden();await p.check();await expect(c).toBeChecked();
  // Only independent blocks are switched off: x-show hides dependent inputs asynchronously.
  // Their retained values are deliberately left untouched, even during Alpine's next tick.
  for(const input of await d.locator('fieldset > div:not([x-show]) input[type=checkbox]').all())await input.uncheck();
  await expect(d.getByRole('link',{name:'PDF letöltése',exact:true})).toHaveAttribute('aria-disabled','true');await expect(d.locator('iframe')).toHaveCount(0);
  await p.check();await expect(d.locator('iframe')).toHaveCount(1);await expect(c).toBeChecked();
 });
}
