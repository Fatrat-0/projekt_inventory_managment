import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
let f;
test.beforeAll(()=>{f=JSON.parse(execFileSync('php',['tests/Browser/partner-analysis-fixture.php'],{encoding:'utf8'}));});
async function login(page,email=f.admin){await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);}
const query=()=>`warehouse_id=${f.warehouse}&product_id=${f.product}&date_from=2026-03-28&date_to=2026-03-30`;

test('a partnernavigáció két fület és megőrzött törzsadatlista-állapotot ad',async({page})=>{
 await login(page);await page.goto('/partners?search=Partnerpróba&sort_by=name&sort_dir=desc&per_page=25');
 const nav=page.getByRole('navigation',{name:'Partnermodul nézetei'});await expect(nav.getByRole('link')).toHaveCount(2);
 await nav.getByRole('link',{name:'Statisztika',exact:true}).click();await expect(nav.getByRole('link',{name:'Statisztika',exact:true})).toHaveAttribute('aria-current','page');
 await nav.getByRole('link',{name:'Partnerlista',exact:true}).click();await expect(page).toHaveURL(/search=Partnerpr%C3%B3ba/);await expect(page).toHaveURL(/sort_dir=desc/);await expect(page).toHaveURL(/per_page=25/);
 await page.goto('/partners/'+f.partner+'/edit');await expect(nav.getByRole('link',{name:'Partnerlista',exact:true})).toHaveAttribute('aria-current','page');await expect(page.getByRole('link',{name:'Partnerstatisztika',exact:true})).toBeVisible();
});

test('a partnerösszesítés, részletes szűrés és jogosult mozgásnapló ugyanazt a forgalmat mutatja',async({page})=>{
 await login(page,f.manager);await page.goto('/partners/statistics?'+query());
 await expect(page.locator('[data-partner-summary="external_in"]')).toHaveText('15 db');await expect(page.locator('[data-partner-summary="external_out"]')).toHaveText('7 db');await expect(page.locator('[data-partner-summary="return_in"]')).toHaveText('2 db');await expect(page.locator('[data-partner-unassigned]')).toHaveText('1 könyvelési sor');
 expect(await page.locator('body').innerText()).not.toContain(f.privateEmail);expect(await page.locator('body').innerText()).not.toContain(f.privatePhone);
 await page.locator('#partner-analysis-search').fill('NINCS TALÁLAT');await page.locator('#partner-analysis-search').press('Enter');await expect(page.getByText('Nincs a részletes szűrésnek megfelelő partner.')).toBeVisible();await expect(page.locator('[data-partner-summary="external_out"]')).toHaveText('7 db');
 await page.goto('/partners/statistics?'+query()+'&partner_id='+f.partner);await page.getByRole('button',{name:'Táblázatos nézet',exact:true}).click();
 await page.getByRole('button',{name:'Táblázat oszlopai',exact:true}).click();await page.getByRole('dialog',{name:'Táblázat oszlopai',exact:true}).locator('[data-column-key="actions"]').check();await page.keyboard.press('Escape');
 await page.locator('[data-listing-table]').getByRole('link',{name:'Mozgásnapló',exact:true}).click();await expect(page).toHaveURL(/partner_analysis=1/);await expect(page).toHaveURL(/warehouse_id=/);await expect(page).toHaveURL(/date_from=2026-03-28/);await expect(page.locator('[data-standard-list]')).toContainText('Partnerstatisztikai hatókör');
 expect((await page.request.get('/partners/statistics?warehouse_id='+f.secret)).status()).toBe(404);
 expect((await page.request.get('/movements?partner_analysis=1&warehouse_id='+f.secret)).status()).toBe(404);
});

test('a partnerkereső dinamikus, késői válasz nem cseréli le az új találatokat',async({page})=>{
 await login(page);await page.goto('/partners/statistics?'+query());
 let release;const paused=new Promise(resolve=>release=resolve);let seen;const entered=new Promise(resolve=>seen=resolve);
 await page.route('**/partners/statistics?**',async route=>{
  const url=new URL(route.request().url());if(url.searchParams.get('lookup')==='partners'&&url.searchParams.get('search')==='lassu'){seen();await paused;await route.fulfill({json:{items:[{value:'999999',label:'Elavult találat'}]}});return;}await route.continue();
 });
 await page.locator('#analysis-partner').fill('lassu');await entered;
 await page.locator('#analysis-partner').fill('Partnerpróba');await expect(page.getByRole('option').filter({hasText:f.name}).first()).toBeVisible();release();
 await expect(page.getByRole('option').filter({hasText:'Elavult találat'})).toHaveCount(0);
 await page.getByRole('option').filter({hasText:f.name}).first().click();await expect(page).toHaveURL(new RegExp('partner_id='+f.partner));
});

test('a partnerdiagram és mezőválasztók hét szélességen, nagy szöveggel és érintéssel használhatók',async({browser,page})=>{
 await login(page);await page.goto('/partners/statistics?'+query()+'&partner_id='+f.partner);
 for(const width of [320,375,768,1024,1440,1920,2048]){await page.setViewportSize({width,height:800});expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);}
 await page.getByRole('button',{name:'Kártyás nézet',exact:true}).click();await page.getByRole('button',{name:'Mezők',exact:true}).click();const dialog=page.getByRole('dialog',{name:'Kártyák mezői',exact:true});await dialog.locator('[data-column-key="external_in"]').uncheck();await page.keyboard.press('Escape');await expect(page.locator('[data-listing-cards] [data-listing-column="external_in"]')).toBeHidden();await expect(page.locator('[data-listing-cards] [data-listing-column="external_out"]')).toContainText('7 db');
 await page.setViewportSize({width:1024,height:400});await page.evaluate(()=>document.documentElement.style.fontSize='24px');expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(1024);await page.evaluate(()=>document.documentElement.style.fontSize='');
 const chart=page.locator('[data-partner-flow]');await expect(chart.locator('[data-flow-series]')).toHaveCount(4);const ticks=await chart.locator('text[x-text]').allTextContents();expect(ticks).toHaveLength(5);for(const tick of ticks)expect(tick).toMatch(/^[0-9\s]+$/u);const target=chart.locator('[data-flow-date="2026-03-29"]');await target.focus();await expect(chart.locator('[data-analysis-tooltip]')).toContainText('15 db');await page.keyboard.press('Escape');await expect(chart.locator('[data-analysis-tooltip]')).toBeHidden();
 const ctx=await browser.newContext({hasTouch:true,viewport:{width:375,height:812}});const touch=await ctx.newPage();try{await login(touch);await touch.goto('/partners/statistics?'+query());await touch.locator('[data-partner-flow] [data-flow-date]').first().tap();await expect(touch.locator('[data-partner-flow] [data-analysis-tooltip]')).toBeVisible();}finally{await ctx.close();}
 expect(await page.locator('body').innerText()).not.toMatch(/@(break|case|endif|endforeach)\b/);
});


test('a partnerlefedettség irányonként pontos, az archivált és azonos nevű partner megkülönböztethető',async({page})=>{
 await login(page);await page.goto('/partners/statistics?'+query());
 await expect(page.locator('[data-coverage="external_in"]')).toContainText('62,5%');await expect(page.locator('[data-coverage="external_in"]')).toContainText('15 db / 24 db');await expect(page.locator('[data-coverage="external_out"]')).toContainText('100,0%');await expect(page.locator('[data-coverage="return_out"]')).toContainText('Nem alkalmazható');
 for(const [type,color] of [['customer','#4f46e5'],['supplier','#0284c7'],['both','#0d9488']])await expect(page.locator('[data-partner-type-swatch="'+type+'"]')).toHaveAttribute('style',new RegExp(color));
 const chart=page.locator('[data-partner-flow]');await chart.locator('[data-flow-date="2026-03-29"]').focus();await expect(chart.locator('[data-analysis-tooltip]')).toContainText('2026.03.29.');expect((await chart.locator('[data-analysis-tooltip]').innerText()).match(/2026\.03\.29\./g)).toHaveLength(1);await expect(chart).not.toContainText('A belső mozgatás');
 const csrf=await page.locator('meta[name="csrf-token"]').getAttribute('content');expect((await page.request.patch('/partners/'+f.partner+'/archive',{headers:{'X-CSRF-TOKEN':csrf},maxRedirects:0})).status()).toBe(302);
 await page.goto('/partners/statistics?'+query());await page.getByRole('button',{name:'Táblázatos nézet',exact:true}).click();await expect(page.locator(`[data-analysis-partner="${f.partner}"]`)).toContainText('Archivált a partnertörzsben');await expect(page.locator(`[data-analysis-partner="${f.partner}"]`)).toContainText('#'+f.partner);
 await page.getByRole('button',{name:'Kártyás nézet',exact:true}).click();await expect(page.locator('[data-listing-cards]')).toContainText('Archivált a partnertörzsben');
 await page.locator('#analysis-partner').fill('Partnerpróba');const copy=page.getByRole('option').filter({hasText:'#'+f.sameName+' ·'});await expect(copy).toBeVisible();await copy.click();await expect(page).toHaveURL(new RegExp('partner_id='+f.sameName));await expect(page.locator('[data-partner-summary="active"]')).toHaveText('0');
});
