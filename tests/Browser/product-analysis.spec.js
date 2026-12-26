import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
let f;
test.beforeAll(()=>{f=JSON.parse(execFileSync('php',['tests/Browser/stock-analysis-fixture.php'],{encoding:'utf8'}));});
async function login(page,email){await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(email??f.admin);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);}
test('a termékfülek valós aktuális értéket és változatlan besorolást mutatnak részletes keresés után',async({page})=>{
 await login(page);await page.goto('/products/statistics?product_id='+f.product);await expect(page.getByRole('heading',{name:'Termékstatisztika',exact:true})).toBeVisible();await expect(page.locator('[data-product-counter="0"]')).toHaveText('1');
 await page.getByRole('navigation',{name:'Termékmodul nézetei'}).getByRole('link',{name:'ABC-elemzés',exact:true}).click();
 await page.goto('/products/abc?product_id='+f.product);await expect(page.locator('[data-abc-total]')).toHaveText('29,58 Ft');await expect(page.locator('[data-analysis-product]:visible [data-abc-class]')).toHaveText('A');
 await page.locator('#product-analysis-search').fill('NINCS-TALALAT');await page.locator('#product-analysis-search').press('Enter');await expect(page.locator('[data-abc-total]')).toHaveText('29,58 Ft');await expect(page.getByText('Nincs a részletes szűrésnek megfelelő termék.')).toBeVisible();
 await page.goto('/products/abc?product_id='+f.product+'&basis=issue');await expect(page.locator('[data-abc-total]')).toHaveText('0 Ft');await expect(page.locator('[data-analysis-product]:visible [data-abc-class]')).toHaveText('Nulla értékű');
});
test('a raktári hatókör és közvetlen URL jogosultsága megmarad',async({page})=>{
 await login(page,f.worker);expect((await page.request.get('/products/abc?product_id='+f.product)).status()).toBe(403);expect((await page.request.get('/products/statistics')).status()).toBe(403);
 await page.goto('/dashboard');await page.request.post('/logout',{headers:{'X-CSRF-TOKEN':await page.locator('meta[name=csrf-token]').getAttribute('content')}});
 await login(page,f.manager);await page.goto('/products/abc?product_id='+f.product);await expect(page.locator('[data-abc-total]')).toHaveText('0,58 Ft');expect((await page.request.get('/products/abc?warehouse_id='+f.secret)).status()).toBe(404);
});
test('az elemzések hét szélességen és nagy szöveggel, a hiánykártyák felső műveletével használhatók',async({page})=>{
 await login(page);
 for(const path of ['/products/statistics?product_id='+f.product,'/products/abc?category_id='+f.root,'/stock/shortages?category_id='+f.root]){
  await page.goto(path);
  for(const width of [320,375,768,1024,1440,1920,2048]){await page.setViewportSize({width,height:700});expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);}
  const cards=page.getByRole('button',{name:'Kártyás nézet',exact:true});await cards.click();await expect(page.getByRole('button',{name:'Mezők',exact:true})).toBeVisible();
  if(path.includes('shortages')){const card=page.locator('[data-shortage-card]').first();await expect(card.locator('header button[aria-haspopup=menu]')).toBeVisible();await expect(card.getByText('Műveletek',{exact:true})).toHaveCount(0);}
  await page.setViewportSize({width:1024,height:400});await page.evaluate(()=>document.documentElement.style.fontSize='24px');expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(1024);await page.evaluate(()=>document.documentElement.style.fontSize='');
 }
});


test('az egységár és az elemzési érték pontosan külön mezőben marad mindkét nézetben és ABC-alapon',async({page})=>{
 await login(page);await page.setViewportSize({width:1440,height:1000});
 for(const [path,value] of [['/products/statistics','29,58 Ft'],['/products/abc?basis=stock','29,58 Ft'],['/products/abc?basis=issue','0 Ft']]){
  await page.goto(path+(path.includes('?')?'&':'?')+'product_id='+f.product);
  for(const view of ['table','cards']){
   await page.getByRole('button',{name:view==='table'?'Táblázatos nézet':'Kártyás nézet',exact:true}).click();
   const root=page.locator(view==='table'?'[data-listing-table]':'[data-listing-cards]');
   const field=key=>root.locator((view==='table'?'tbody td':'article div')+'[data-listing-column="'+key+'"]');
   const expectedPrice=view==='table'?'0,29 Ft':'Egységár 0,29 Ft';
   const expectedValue=view==='table'?value:(path.startsWith('/products/statistics')?'Fizikai készletérték ':'Elemzési érték ')+value;
   if(path.startsWith('/products/statistics')){await page.getByRole('button',{name:view==='table'?'Táblázat oszlopai':'Mezők',exact:true}).click();await page.getByRole('dialog',{name:view==='table'?'Táblázat oszlopai':'Kártyák mezői',exact:true}).locator('[data-column-key="price"]').check();await page.keyboard.press('Escape');}
   await expect(field('price')).toHaveText(expectedPrice);await expect(field('value')).toHaveText(expectedValue);
   expect(await page.locator('body').innerText()).not.toMatch(/@(break|case|endswitch|endif|endforeach)\b/);
   const picker=page.getByRole('button',{name:view==='table'?'Táblázat oszlopai':'Mezők',exact:true});
   const dialog=page.getByRole('dialog',{name:view==='table'?'Táblázat oszlopai':'Kártyák mezői',exact:true});
   await picker.click();await dialog.locator('[data-column-key="price"]').uncheck();await page.keyboard.press('Escape');
   await expect(field('price')).toBeHidden();await expect(field('value')).toBeVisible();await expect(field('value')).toHaveText(expectedValue);
   await picker.click();await dialog.locator('[data-column-key="price"]').check();await dialog.locator('[data-column-key="value"]').uncheck();await page.keyboard.press('Escape');
   await expect(field('value')).toBeHidden();await expect(field('price')).toBeVisible();await expect(field('price')).toHaveText(expectedPrice);
   await picker.click();await dialog.locator('[data-column-key="value"]').check();await page.keyboard.press('Escape');
  }
 }
});


test('az ABC tengelyei, tényleges osztályhatárai és fókuszos magyarázatai együtt maradnak',async({page})=>{
 await login(page);await page.setViewportSize({width:1440,height:1000});
 await page.goto('/products/abc?category_id='+f.root+'&a=20&b=60');
 const chart=page.locator('[data-abc-chart]');await expect(chart.getByText('Kumulált értékarány (%)',{exact:true})).toBeVisible();
 await expect(chart.locator('[data-abc-threshold="20"]')).toHaveCount(1);await expect(chart.locator('[data-abc-threshold="60"]')).toHaveCount(1);
 for(const endpoint of await chart.locator('[data-abc-endpoint]').all()){
  const cls=await endpoint.getAttribute('data-abc-endpoint');
  expect(await endpoint.getAttribute('data-rank')).toBe(await chart.locator('[data-abc-band="'+cls+'"]').getAttribute('data-end-rank'));
 }
 const target=chart.locator('[data-chart-target]').first();await target.focus();await expect(chart.locator('[data-analysis-tooltip]')).toBeVisible();await page.keyboard.press('ArrowRight');await expect(chart.locator('[data-chart-target]').nth(1)).toBeFocused();await page.keyboard.press('Escape');await expect(chart.locator('[data-analysis-tooltip]')).toBeHidden();
 const total=await page.locator('[data-abc-total]').innerText();await page.locator('[data-abc-summary="A"]').click();await expect(page.locator('[data-abc-total]')).toHaveText(total);await expect(page.locator('#abc-class')).toHaveValue('A');
 await page.goto('/products/abc?product_id='+f.product+'&basis=issue');await expect(chart.locator('[data-abc-plot]')).toHaveCount(0);await expect(chart).toContainText('Nulla vagy nem teljesen ismert összeg');
});

test('a forgalmi diagram teljes időtengelyt, hét kapcsolható sorozatot és pontos adatokat ad',async({page})=>{
 const flow=JSON.parse(execFileSync('php',['tests/Browser/product-flow-fixture.php'],{encoding:'utf8'}));
 await login(page);await page.setViewportSize({width:1440,height:1000});
 await page.goto('/products/statistics?product_id='+flow.product+'&date_from=2026-03-28&date_to=2026-03-30');
 const chart=page.locator('[data-product-flow]');await expect(chart.locator('[data-flow-date]')).toHaveCount(3);
 await expect(chart.locator('[data-flow-series]:checked')).toHaveCount(2);
 const target=chart.locator('[data-flow-date="2026-03-29"]');await target.focus();await expect(chart.locator('[data-analysis-tooltip]')).toContainText('1 000 000 000');
 for(const checkbox of await chart.locator('[data-flow-series]').all())await checkbox.check();
 await expect(chart.locator('[data-flow-series]:checked')).toHaveCount(7);
 await target.focus();await expect(chart.locator('[data-analysis-tooltip]')).toContainText('Selejtezés: 3 db');
 for(const checkbox of await chart.locator('[data-flow-series]').all())await checkbox.uncheck();
 await expect(chart.getByText('Válassz legalább egy mozgássorozatot.')).toBeVisible();
 await chart.getByText('Forgalmi adatok táblázatban',{exact:true}).click();await expect(chart.locator('tbody tr')).toHaveCount(3);await expect(chart.locator('tbody tr').nth(1)).toContainText('1 000 000 000 db');
 await page.locator('[data-standard-list] [data-page-toolbar]').getByRole('button',{name:'Kártyás nézet',exact:true}).click();
 await expect(page.locator('[data-listing-cards] [data-listing-column="available"]')).toBeVisible();await expect(page.locator('[data-listing-cards] [data-listing-column="class"]')).toHaveCount(0);
 const link=page.locator('[data-product-rank="external_out"]').getByRole('link',{name:'Teljes mennyiségi rangsor'});expect(await link.getAttribute('href')).toContain('sort_by=external_out');expect(await link.getAttribute('href')).toContain('date_from=2026-03-28');
});

test('a két oldal korábbi mezőpreferenciái külön maradnak és a diagram érintéssel is magyaráz',async({browser})=>{
 const context=await browser.newContext({hasTouch:true,viewport:{width:375,height:812}});const page=await context.newPage();
 try{
  await login(page);await page.goto('/products/abc?product_id='+f.product);
  await page.evaluate(()=>{const user=document.body.dataset.listingUser;localStorage.setItem(`inventory.user.${user}.product-analysis-statistics.columns`,JSON.stringify({quantity:false,price:true,shares:false,class:false}));localStorage.setItem(`inventory.user.${user}.product-analysis-abc.columns`,JSON.stringify({quantity:true,price:false}));});
  await page.reload();await expect(page.locator('[data-listing-cards] [data-listing-column="price"]')).toBeHidden();
  const target=page.locator('[data-abc-chart] [data-chart-target]').first();await target.tap();await expect(page.locator('[data-abc-chart] [data-analysis-tooltip]')).toBeVisible();
  await page.goto('/products/statistics?product_id='+f.product);await expect(page.locator('[data-listing-cards] [data-listing-column="quantity"]')).toBeHidden();await expect(page.locator('[data-listing-cards] [data-listing-column="price"]')).toBeVisible();await expect(page.locator('[data-listing-cards] [data-listing-column="status"]')).toBeVisible();
  expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
 }finally{await context.close();}
});
