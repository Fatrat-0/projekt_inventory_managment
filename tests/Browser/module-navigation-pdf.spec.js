import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';

async function login(page,email='warehouse-admin@example.test') {
 await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);
}
const warehouseNav=page=>page.getByRole('navigation',{name:'Raktári nézetek',exact:true});
async function ready(nav){await expect(nav).toHaveAttribute('data-ready','');}
async function moduleLink(page,nav,name) {
 const link=nav.getByRole('link',{name,exact:true});
 if(!await link.isVisible())await nav.locator('[data-module-more]').click();
 await expect(link).toBeVisible();return link;
}
const geometry=async page=>expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);

for(const width of [320,375,768,1024,1280,1440,1920,2560]) test(`egysoros modulnavigáció és elérhető fiókműveletek ${width}px`,async({page})=>{
 const errors=[];page.on('pageerror',e=>errors.push(e.message));await page.setViewportSize({width,height:900});await login(page);await page.goto('/warehouses/1');const nav=warehouseNav(page);await ready(nav);
 await geometry(page);await expect(page.getByRole('link',{name:'Globális gyorskereső',exact:true})).toBeVisible();await expect(page.locator('[data-account-menu] summary')).toBeVisible();
 const rects=await nav.locator('[data-module-primary]>a:visible').evaluateAll(nodes=>nodes.map(n=>n.getBoundingClientRect().top));if(rects.length)expect(Math.max(...rects)-Math.min(...rects)).toBeLessThan(2);
 if(width===2560)await expect(nav.locator('[data-module-more]')).toBeHidden();
 if(await nav.locator('[data-module-more]').isVisible()){await nav.locator('[data-module-more]').click();await expect(nav.locator('[data-module-menu]')).toBeVisible();await page.keyboard.press('Escape');await expect(nav.locator('[data-module-more]')).toBeFocused();}
 expect(errors).toEqual([]);
});

test('pontosan egy és több túlcsorduló elem, majd visszatérés az összes közvetlen linkhez',async({page})=>{
 await page.setViewportSize({width:2560,height:1000});await login(page);await page.goto('/warehouses/1');const nav=warehouseNav(page);await ready(nav);
 const fit=await nav.evaluate(el=>{const links=[...el.querySelector('[data-module-primary]').children];return links.reduce((n,a)=>n+a.getBoundingClientRect().width,0)+(links.length-1)*4;});
 await nav.evaluate((el,w)=>el.style.width=w+'px',fit-1);await expect(nav).toHaveAttribute('data-overflow-count','1');
 await nav.evaluate(el=>el.style.width='140px');await expect.poll(async()=>Number(await nav.getAttribute('data-overflow-count'))).toBeGreaterThan(1);
 await nav.evaluate((el,w)=>el.style.width=w+'px',fit+10);await expect(nav).toHaveAttribute('data-overflow-count','0');await expect(nav.locator('[data-module-more]')).toBeHidden();await geometry(page);
});

test('aktív lap a Továbbiak menüben, fókusz megőrzése átméretezés és oldalsávváltás során',async({page})=>{
 await page.setViewportSize({width:2560,height:900});await login(page);await page.goto('/warehouses/1/munkatarsak');const nav=warehouseNav(page);await ready(nav);const current=nav.getByRole('link',{name:'Munkatársak',exact:true});await current.focus();
 await nav.evaluate(el=>el.style.width='140px');await expect(nav.locator('[data-module-menu]')).toBeVisible();await expect(current).toBeFocused();await expect(current).toHaveAttribute('aria-current','page');await expect(nav.locator('[data-module-more]')).toHaveAttribute('aria-label',/Aktív: Munkatársak/);
 await page.keyboard.press('Escape');await expect(nav.locator('[data-module-more]')).toBeFocused();
 await nav.evaluate(el=>el.style.removeProperty('width'));await expect(nav.locator('[data-module-more]')).toBeHidden();await expect(current).toBeFocused();
 await page.getByRole('button',{name:'Oldalsáv elrejtése',exact:true}).click();await geometry(page);await page.getByRole('button',{name:'Oldalsáv megjelenítése',exact:true}).click();await geometry(page);
});

test('billentyűzet, kívülre kattintás, első megjelenítés és nagy szöveg alacsony ablakban',async({page})=>{
 await page.setViewportSize({width:320,height:256});await login(page);await page.goto('/warehouses/1');await page.addStyleTag({content:'html {font-size:24px}'});const nav=warehouseNav(page);await ready(nav);await geometry(page);const more=nav.locator('[data-module-more]');await expect(more).toBeVisible();
 await more.focus();await page.keyboard.press('Space');const menu=nav.locator('[data-module-menu]');await expect(menu).toBeVisible();await expect(menu).toHaveAttribute('data-positioned','');
 const box=await menu.boundingBox();expect(box.x).toBeGreaterThanOrEqual(0);expect(box.x+box.width).toBeLessThanOrEqual(320);expect(box.y).toBeGreaterThanOrEqual(0);expect(box.y+box.height).toBeLessThanOrEqual(256);
 await page.keyboard.press('Tab');await expect(menu.getByRole('link').nth(1)).toBeFocused();await page.keyboard.press('Shift+Tab');await page.keyboard.press('Escape');await expect(more).toBeFocused();
 await more.click();await page.locator('h1').click();await expect(menu).toBeHidden();await geometry(page);
});

test('engedélyezett navigációs célok JavaScript nélkül is megnyithatók',async({browser})=>{
 const context=await browser.newContext({javaScriptEnabled:false,viewport:{width:320,height:700}});const page=await context.newPage();
 try{await login(page);await page.goto('/warehouses/1');const nav=warehouseNav(page);await nav.locator('summary').click();await expect(nav.getByRole('link',{name:'Tárhelyek és kapacitás',exact:true})).toBeVisible();await nav.getByRole('link',{name:'Tárhelyek és kapacitás',exact:true}).click();await expect(page).toHaveURL(/locations/);await geometry(page);}finally{await context.close();}
});

for(const [email,coworkers,pdf] of [['warehouse-admin@example.test',true,true],['business-manager@example.test',true,true],['business-operator@example.test',false,false]]) test('szerepkör szerinti hivatkozások a kompakt menüben: '+email,async({page})=>{
 await page.setViewportSize({width:320,height:700});await login(page,email);await page.goto('/warehouses/1');const nav=warehouseNav(page);await ready(nav);await nav.locator('[data-module-more]').click();await expect(nav.getByRole('link',{name:'Munkatársak',exact:true})).toHaveCount(coworkers?1:0);await page.keyboard.press('Escape');await expect(page.getByRole('button',{name:'Leltárív (PDF)',exact:true})).toHaveCount(pdf?1:0);await expect(nav.getByRole('link',{name:/PDF/})).toHaveCount(0);
});

test('raktári PDF modal: szűrés, rendezés, lapméret, görgetés és fókusz megőrzése',async({page})=>{
 await page.setViewportSize({width:1440,height:900});await login(page);await page.goto('/warehouses/1?stock=all&search=Alpha&sort_by=quantity&sort_dir=desc&per_page=25');const url=page.url();const trigger=page.getByRole('button',{name:'Leltárív (PDF)',exact:true});await page.evaluate(()=>window.scrollTo(0,20));const y=await page.evaluate(()=>scrollY);await trigger.click();
 const dialog=page.getByRole('dialog',{name:/Raktári leltárív előnézete/});await expect(dialog).toBeVisible();await expect(page.locator('body')).toHaveCSS('overflow','hidden');const frame=dialog.locator('iframe');await expect(frame).toHaveAttribute('src',/preview=1/);const parsed=new URL(await frame.getAttribute('src'));
 for(const [key,value]of Object.entries({search:'Alpha',stock:'all',sort_by:'quantity',sort_dir:'desc'}))expect(parsed.searchParams.get(key)).toBe(value);for(const key of ['page','per_page','context'])expect(parsed.searchParams.has(key)).toBe(false);
 await dialog.getByLabel('Vakleltár – mennyiségek elrejtése',{exact:true}).check();await expect(frame).toHaveAttribute('src',/blind_mode=1/);await expect(dialog.getByLabel('Számolt mennyiség – üres oszlop',{exact:true})).toBeDisabled();
 const download=new URL(await dialog.getByRole('link',{name:'PDF letöltése',exact:true}).getAttribute('href'));const separate=new URL(await dialog.getByRole('link',{name:'Előnézet külön lapon',exact:true}).getAttribute('href'));separate.searchParams.delete('preview');expect(separate.toString()).toBe(download.toString());const response=await page.request.get(download.toString());expect(response.ok()).toBe(true);expect((await response.body()).subarray(0,5).toString()).toBe('%PDF-');
 await dialog.getByRole('button',{name:'Előnézet bezárása',exact:true}).click();await expect(dialog).toBeHidden();await expect(dialog.locator('iframe')).toHaveCount(0);await expect(trigger).toBeFocused();expect(page.url()).toBe(url);await expect.poll(()=>page.evaluate(()=>scrollY)).toBe(y);await expect(page.getByLabel('Helyi találatok oldalanként',{exact:true})).toHaveValue('25');
});

test('gyors PDF-váltás nem engedi a régi keret eseményét érvényesnek tekinteni',async({page})=>{
 await login(page);await page.goto('/warehouses/1');await page.getByRole('button',{name:'Leltárív (PDF)',exact:true}).click();const dialog=page.getByRole('dialog',{name:/Raktári leltárív előnézete/});await expect(dialog.locator('iframe')).toHaveCount(1);
 await dialog.locator('iframe').evaluate(el=>window.oldPreviewFrame=el);await dialog.getByRole('button',{name:'Fekvő (A4)',exact:true}).click();await dialog.getByRole('button',{name:'Álló (A4)',exact:true}).click();await dialog.getByRole('button',{name:'Fekvő (A4)',exact:true}).click();await expect(dialog.locator('iframe')).toHaveAttribute('src',/orientation=landscape/);
 await page.evaluate(()=>window.oldPreviewFrame.dispatchEvent(new Event('load')));await expect(dialog.locator('iframe')).toHaveAttribute('src',/orientation=landscape/);await expect(dialog.locator('[role="alert"]:visible')).toHaveCount(0);await dialog.getByRole('button',{name:'Beállítások elrejtése',exact:true}).click();await dialog.getByRole('button',{name:'PDF testreszabása',exact:true}).focus();await page.keyboard.press('Escape');await expect(dialog).toBeHidden();
});

test('hosszú név, szövegméret és visszanavigálás mellett is újraszámol a közös navigáció',async({page})=>{
 const f=JSON.parse(execFileSync('php',['tests/Browser/navigation-pdf-fixture.php'],{encoding:'utf8'}));await page.setViewportSize({width:2560,height:900});await login(page,f.email);
 for(const path of ['/products','/stock','/movements','/raktari-feladatok/kitarolas','/atmozgatasok','/categories','/warehouses/1','/partners']){
  await page.goto(path);const nav=page.locator('[data-module-navigation]');await ready(nav);await page.setViewportSize({width:320,height:700});await geometry(page);await page.setViewportSize({width:2560,height:900});await geometry(page);
 }
 await page.goto('/warehouses/1');const nav=warehouseNav(page);await ready(nav);
 const width=await nav.locator('[data-module-primary]>a').evaluateAll(nodes=>nodes.reduce((sum,n)=>sum+n.getBoundingClientRect().width,0)+(nodes.length-1)*4+1);
 await nav.evaluate((el,w)=>el.style.width=w+'px',width);await expect(nav).toHaveAttribute('data-overflow-count','0');
 await page.addStyleTag({content:'html {font-size:20px}'});await expect.poll(async()=>Number(await nav.getAttribute('data-overflow-count'))).toBeGreaterThan(0);await geometry(page);
 await page.goto('/profile');await page.goBack();await ready(warehouseNav(page));await geometry(page);
});

test('PDF bezárása megtartja a lapozást, kártyanézetet, mezőket és a ténylegesen alkalmazott szűrést',async({page})=>{
 const f=JSON.parse(execFileSync('php',['tests/Browser/navigation-pdf-fixture.php'],{encoding:'utf8'}));await login(page,f.email);
 await page.goto('/products?search='+f.search+'&sort_by=sku&sort_dir=desc&per_page=15&page=2');await page.getByRole('button',{name:'Kártyás nézet',exact:true}).click();
 const view=page.locator('[data-listing-page="products"]');await expect(view).toHaveAttribute('data-listing-view','cards');
 await page.getByRole('button',{name:'Mezők',exact:true}).click();await page.getByRole('checkbox',{name:'Kategória oszlop megjelenítése',exact:true}).uncheck();await page.keyboard.press('Escape');
 const before=await page.evaluate(()=>({url:location.href,columns:localStorage.getItem(`inventory.user.${document.body.dataset.listingUser}.products.columns`)}));
 await page.getByRole('button',{name:'PDF-leltárív',exact:true}).click();const modal=page.getByRole('dialog',{name:'Leltárív PDF-előnézete',exact:true});await expect(modal.locator('iframe')).toHaveAttribute('src',/preview=1/);await modal.getByRole('button',{name:'Előnézet bezárása',exact:true}).click();
 expect(page.url()).toBe(before.url);await expect(view).toHaveAttribute('data-listing-view','cards');await expect(page.locator('[data-listing-cards] [data-listing-column="category"]:visible')).toHaveCount(0);
 expect(await page.evaluate(()=>localStorage.getItem(`inventory.user.${document.body.dataset.listingUser}.products.columns`))).toBe(before.columns);
});

test('új PDF-kérés jogosultság-visszavonás után nem adja vissza a korábbi dokumentumot',async({page})=>{
 const f=JSON.parse(execFileSync('php',['tests/Browser/navigation-pdf-fixture.php'],{encoding:'utf8'}));await login(page,f.email);await page.goto('/warehouses/1');await page.getByRole('button',{name:'Leltárív (PDF)',exact:true}).click();const modal=page.getByRole('dialog',{name:/Raktári leltárív előnézete/});await expect(modal.locator('iframe')).toHaveAttribute('src',/preview=1/);const url=await modal.getByRole('link',{name:'PDF letöltése',exact:true}).getAttribute('href');
 execFileSync('php',['tests/Browser/navigation-pdf-fixture.php','revoke',String(f.actor)],{encoding:'utf8'});const response=await page.request.get(url,{headers:{Accept:'application/json'},maxRedirects:0});expect([401,403]).toContain(response.status());expect(response.headers()['content-type']).not.toContain('application/pdf');
});

test('a hiányzó előugró API mellett a natív navigációs tartalék megmarad',async({browser})=>{
 const context=await browser.newContext({viewport:{width:320,height:700}});await context.addInitScript(()=>{HTMLElement.prototype.showPopover=undefined;});const page=await context.newPage();
 try{await login(page);await page.goto('/warehouses/1');const nav=warehouseNav(page);await nav.locator('[data-module-fallback]>summary').click();await expect(nav.getByRole('link',{name:'Tervrajz',exact:true})).toBeVisible();await nav.getByRole('link',{name:'Tervrajz',exact:true}).click();await expect(page).toHaveURL(/floor-plan/);}finally{await context.close();}
});

test('késleltetett PDF-válasz nem írja felül az új tájolást',async({page})=>{
 await login(page);await page.goto('/warehouses/1');let intercepted;const started=new Promise(resolve=>intercepted=resolve);let release;const held=new Promise(resolve=>release=resolve);let finished;const done=new Promise(resolve=>finished=resolve);let first=true;
 await page.route('**/warehouses/1/inventory.pdf?*',async route=>{
  if(!first){await route.continue();return;}first=false;const response=await route.fetch();const body=await response.body();intercepted();await held;
  try{await route.fulfill({response,body});}catch{/* The obsolete frame may already be detached and its request cancelled. */}finally{finished();}
 });
 await page.getByRole('button',{name:'Leltárív (PDF)',exact:true}).click();await started;
 const modal=page.getByRole('dialog',{name:/Raktári leltárív előnézete/});await modal.getByRole('button',{name:'Fekvő (A4)',exact:true}).click();await expect(modal.locator('iframe')).toHaveAttribute('src',/orientation=landscape/);
 release();await done;await expect(modal.locator('iframe')).toHaveCount(1);await expect(modal.locator('iframe')).toHaveAttribute('src',/orientation=landscape/);await expect(modal.locator('[role="alert"]:visible')).toHaveCount(0);await modal.getByRole('button',{name:'Előnézet bezárása',exact:true}).click();
});

test('érintéssel elérhető a kompakt modulmenü és a PDF bezárása',async({browser})=>{
 const context=await browser.newContext({hasTouch:true,viewport:{width:375,height:812}});const page=await context.newPage();
 try{await login(page);await page.goto('/warehouses/1');const nav=warehouseNav(page);await ready(nav);await nav.locator('[data-module-more]').tap();await expect(nav.getByRole('link',{name:'Tervrajz',exact:true})).toBeVisible();await page.touchscreen.tap(370,800);await expect(nav.locator('[data-module-menu]')).toBeHidden();await page.getByRole('button',{name:'Leltárív (PDF)',exact:true}).tap();const modal=page.getByRole('dialog',{name:/Raktári leltárív előnézete/});await expect(modal).toBeVisible();await modal.getByRole('button',{name:'Előnézet bezárása',exact:true}).tap();await expect(modal).toBeHidden();await geometry(page);}finally{await context.close();}
});
