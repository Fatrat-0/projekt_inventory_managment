import {test,expect} from '@playwright/test';
async function login(page){await page.goto('/login');
 await page.getByLabel('E-mail-cím',{exact:true}).fill('warehouse-admin@example.test');
 await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');
 await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();
 await expect(page).toHaveURL(/dashboard/);}
const tips=page=>page.locator('[data-context-help-panel]:popover-open');
for(const view of ['table','cards']){
 test('a Hozzáférések '+view+' mezőválasztójának megnyitása önmagában nem nyit súgót',async({page})=>{
  await login(page);
 await page.setViewportSize({width:1440,height:1000});
 await page.goto('/users/access-overview');
 await page.getByRole('button',{name:view==='table'?'Táblázatos nézet':'Kártyás nézet',exact:true}).click();
  await page.evaluate(()=>{window.columnHelpEvents=[];
 for(const type of ['focusin','pointerover','beforetoggle'])document.addEventListener(type,event=>{const target=event.target;window.columnHelpEvents.push({type,label:target.getAttribute?.('aria-label'),help:target.matches?.('[data-context-help-trigger]'),panel:target.hasAttribute?.('data-listing-columns-panel')});},true);});
  await page.mouse.move(1,1);
 await page.getByRole('button',{name:view==='table'?'Táblázat oszlopai':'Mezők',exact:true}).click();
  await expect(page.getByRole('dialog',{name:view==='table'?'Táblázat oszlopai':'Kártyák mezői',exact:true})).toBeVisible();
  await expect(page.getByRole('button',{name:view==='table'?'Táblázat oszlopai':'Mezők',exact:true})).toHaveAttribute('aria-expanded','true');
  const events=await page.evaluate(()=>window.columnHelpEvents);
  expect(await tips(page).count(),JSON.stringify(events)).toBe(0);
 });
}


test('a panel alá kerülő álló mutató és a puszta blur nem hagy nyitva súgót',async({page})=>{
 await login(page);
 await page.setViewportSize({width:1440,height:1000});
 await page.goto('/users/access-overview');
 await page.getByRole('button',{name:'Táblázatos nézet',exact:true}).click();
 const trigger=page.getByRole('button',{name:'Táblázat oszlopai',exact:true});
 const panel=page.getByRole('dialog',{name:'Táblázat oszlopai',exact:true});
 await trigger.click();
 const help=panel.locator('[data-context-help-trigger]').first();
 const bounds=await help.boundingBox();
 await page.keyboard.press('Escape');
 await expect(panel).toBeHidden();
 await page.mouse.move(bounds.x+bounds.width/2,bounds.y+bounds.height/2);
 await trigger.focus();
 await page.keyboard.press('Enter');
 await expect(trigger).toHaveAttribute('aria-expanded','true');
 await page.mouse.move(bounds.x+bounds.width/2,bounds.y+bounds.height/2);
 await expect(tips(page)).toHaveCount(0);
 await page.mouse.move(1,1);
 await help.focus();
 await expect(tips(page)).toBeVisible();
 await help.evaluate(el=>el.blur());
 await expect(tips(page)).toHaveCount(0);
});


test('a hoverelhető súgó váltása, blur, Escape és újranyitás nem tart meg régi állapotot',async({page})=>{
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await login(page);
 await page.setViewportSize({width:1440,height:1000});
 await page.goto('/users/access-overview');
 await page.getByRole('button',{name:'Táblázatos nézet',exact:true}).click();
 const trigger=page.getByRole('button',{name:'Táblázat oszlopai',exact:true});
 const panel=page.getByRole('dialog',{name:'Táblázat oszlopai',exact:true});
 await trigger.click();
 const help=panel.locator('[data-context-help-trigger]');
 await expect(panel.locator('input:not(:disabled)').first()).toBeFocused();
 await help.nth(0).hover();
 await expect(tips(page)).toBeVisible();
 const box=await tips(page).boundingBox();
 await page.mouse.move(box.x+box.width/2,box.y+box.height/2);
 await page.waitForTimeout(200);
 await expect(tips(page)).toBeVisible();
 await page.mouse.move(1,1);
 await expect(tips(page)).toHaveCount(0);
 await help.last().hover();
 await expect(tips(page)).toHaveAttribute('id',await help.last().getAttribute('aria-controls'));
 await help.first().hover();
 await expect(tips(page)).toHaveCount(1);
 await expect(tips(page)).toHaveAttribute('id',await help.first().getAttribute('aria-controls'));
 await page.keyboard.press('Escape');
 await expect(tips(page)).toHaveCount(0);
 await expect(panel).toBeVisible();
 await page.keyboard.press('Escape');
 await expect(panel).toBeHidden();
 await expect(trigger).toBeFocused();
 await trigger.click();
 await expect(tips(page)).toHaveCount(0);
 await page.mouse.move(1,1);
 await panel.locator('input:not(:disabled)').first().focus();
 await page.keyboard.press('Shift+Tab');
 await expect(help.first()).toBeFocused();
 await expect(tips(page)).toBeVisible();
 await page.keyboard.press('Tab');
 await expect(tips(page)).toHaveCount(0);
 const choice=panel.locator('input:not(:disabled)').first();
 const before=await choice.isChecked();
 await page.keyboard.press('Space');
 await expect(choice).toBeChecked({checked:!before});
 await expect(tips(page)).toHaveCount(0);
 await page.keyboard.press('Escape');
 await page.reload();
 await trigger.click();
 await expect(choice).toBeChecked({checked:!before});
 await expect(tips(page)).toHaveCount(0);
 await panel.getByRole('button',{name:'Alapbeállítások visszaállítása'}).click();
 await expect(tips(page)).toHaveCount(0);
 // The longer optional-field list can open above its anchor and cover the view switch.
 // Keep this outside-click lifecycle check in a viewport where that button is exposed.
 await page.setViewportSize({width:1440,height:1600});
 await help.first().click();
 await expect(tips(page)).toBeVisible();
 await page.getByRole('button',{name:'Kártyás nézet',exact:true}).click();
 await expect(panel).toBeHidden();
 await expect(tips(page)).toHaveCount(0);
 await page.getByRole('button',{name:'Mezők',exact:true}).click();
 await expect(tips(page)).toHaveCount(0);
 expect(errors).toEqual([]);
});

test('görgetés, átméretezés és komponenseltávolítás lezárja vagy helyesen pozicionálja a súgót', async ({page}) => {
 const errors = [];
 page.on('pageerror', e => errors.push(e.message));
 await login(page);
 await page.goto('/users/access-overview');
 const trigger = page.getByRole('button', {name:'Mezők', exact:true});
 const panel = page.getByRole('dialog', {name:'Kártyák mezői', exact:true});
 for (const width of [320,375,768,1024,1440,1920,2048]) {
  await test.step(width + ' px: fókusz és görgetés', async () => {
   await page.setViewportSize({width, height:600});
   await page.getByRole('button', {name:'Kártyás nézet', exact:true}).click();
   await trigger.click();
   await expect(tips(page)).toHaveCount(0);
   await panel.locator('[data-context-help-trigger]').first().focus();
   await expect(tips(page)).toBeVisible();
   const b = await tips(page).boundingBox();
   expect(b.x).toBeGreaterThanOrEqual(7);
   expect(b.y).toBeGreaterThanOrEqual(7);
   expect(b.x+b.width).toBeLessThanOrEqual(width-7);
   expect(b.y+b.height).toBeLessThanOrEqual(593);
   await panel.locator('[data-listing-column-options]').evaluate(el => el.scrollTop=el.scrollHeight);
   await expect(tips(page)).toHaveCount(0);
   await page.keyboard.press('Escape');
   await expect(panel).toBeHidden();
  });
 }
 await test.step('Átméretezés nagyított szöveggel', async () => {
  await page.setViewportSize({width:1024, height:400});
  await page.evaluate(() => document.documentElement.style.fontSize='24px');
  await trigger.click();
  await panel.locator('[data-listing-column-options]').evaluate(el => el.scrollTop=0);
  await panel.locator('[data-context-help-trigger]').first().focus();
  await expect(tips(page)).toBeVisible();
  await page.setViewportSize({width:768, height:500});
  // Resize may validly close the help between two protocol calls; inspect visibility and geometry atomically.
  await expect.poll(() => page.evaluate(() => {
   const tip=document.querySelector('[data-context-help-panel]:popover-open');
   if (!tip) return true;
   const b=tip.getBoundingClientRect();
   return b.x>=7 && b.y>=7 && b.right<=761 && b.bottom<=493;
  })).toBe(true);
 });
 await test.step('Eltávolított listaelem és újranyitás', async () => {
  await page.keyboard.press('Escape');
  if (await panel.isVisible()) await page.keyboard.press('Escape');
  await page.evaluate(() => document.documentElement.style.fontSize='');
  await page.setViewportSize({width:1440, height:1000});
  await trigger.click();
  await panel.locator('[data-listing-column-options]').evaluate(el => el.scrollTop=0);
  const help = panel.locator('[data-context-help-trigger]');
  await page.mouse.move(1,1);
  await help.first().hover();
  await expect(tips(page)).toBeVisible();
  await help.first().locator('..').evaluate(el => el.remove());
  await expect(tips(page)).toHaveCount(0);
  if (!await panel.isVisible()) await trigger.click();
  await help.first().focus();
  await expect(tips(page)).toBeVisible();
  await page.keyboard.press('Escape');
  await page.keyboard.press('Escape');
  await expect(panel).toBeHidden();
  await trigger.click();
  await expect(tips(page)).toHaveCount(0);
 });
 expect(errors).toEqual([]);
});

test('érintéssel az oszlop- és mezőválasztó nyitása nem nyit súgót, az ikonok külön kezelhetők',async({browser})=>{
 const context=await browser.newContext({hasTouch:true,viewport:{width:375,height:812}});
 const page=await context.newPage();
 try{await login(page);
 await page.goto('/users/access-overview');
 for(const view of ['cards','table']){
  await page.getByRole('button',{name:view==='table'?'Táblázatos nézet':'Kártyás nézet',exact:true}).tap();
 const trigger=page.getByRole('button',{name:view==='table'?'Táblázat oszlopai':'Mezők',exact:true});
 await trigger.tap();
 const panel=page.getByRole('dialog',{name:view==='table'?'Táblázat oszlopai':'Kártyák mezői',exact:true});
 await expect(tips(page)).toHaveCount(0);
 const help=panel.locator('[data-context-help-trigger]');
 await help.first().tap();
 await expect(tips(page)).toBeVisible();
 await help.last().tap();
 await expect(tips(page)).toHaveCount(1);
 await expect(tips(page)).toHaveAttribute('id',await help.last().getAttribute('aria-controls'));
 await help.last().tap();
 await expect(tips(page)).toHaveCount(0);
 await help.first().tap();
 await page.keyboard.press('Escape');
 await expect(panel).toBeVisible();
 await page.keyboard.press('Escape');
 await expect(panel).toBeHidden();
 await trigger.tap();
 await expect(tips(page)).toHaveCount(0);
 await trigger.tap();
 }}finally{await context.close();}
});

test('minden közös mezőválasztós modul ugyanazzal a tiszta kezdeti állapottal nyílik',async({page})=>{
 test.setTimeout(180000);
 await login(page);
 await page.setViewportSize({width:1440,height:1000});
 await page.goto('/warehouses');
 const warehouse=await page.locator('main a[href]').evaluateAll(links=>links.map(a=>new URL(a.href).pathname).find(path=>/^\/warehouses\/\d+$/.test(path)));
 expect(warehouse).toBeTruthy();
 const paths=['/stock','/stock/shortages','/movements','/transfers','/shipments','/atmozgatasok','/atmozgatasok/jarmuvek','/raktari-feladatok/kitarolas','/raktari-feladatok/atvetel','/raktari-feladatok/betarolas','/raktari-feladatok/athelyezes','/products','/products/statistics','/products/abc','/categories','/categories/statistics','/warehouses',warehouse+'/locations',warehouse+'/terhelesellenorzes',warehouse+'/relocations','/partners','/partners/statistics','/users','/users/access-overview'];
 for(const path of paths){await page.goto(path);
 await expect(page.locator('main h1'),path).toHaveCount(1);
  for(const view of ['table','cards']){const toggle=page.getByRole('button',{name:view==='table'?'Táblázatos nézet':'Kártyás nézet',exact:true}).first();
 await expect(toggle,path).toBeVisible();
 await toggle.click();
 const trigger=page.getByRole('button',{name:view==='table'?'Táblázat oszlopai':'Mezők',exact:true}).first();
 await trigger.click();
 await expect(trigger,path).toHaveAttribute('aria-expanded','true');
 await expect(tips(page),path+' '+view).toHaveCount(0);
 await page.keyboard.press('Escape');
 await expect(trigger,path).toHaveAttribute('aria-expanded','false');}
 }
});
