import {test, expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
const time=Date.parse('2026-12-17T12:00:00Z')/1000;
const raw=(file,...args)=>execFileSync('php',[`tests/Browser/${file}.php`,...args.map(String)],{encoding:'utf8'}).trim();
const warning=page=>page.locator('[data-session-timeout] dialog');
test.use({trace:'off',screenshot:'off',video:'off'});
async function open(page,mode,draftEmail=null){
 const user=JSON.parse(raw('mfa-fixture','create','admin',''));
 await page.context().addCookies([{name:'inventory_browser_test_time',value:'2026-12-17T12:00:00Z',url:test.info().project.use.baseURL}]);
 await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(user.email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);
 await page.goto('/users/create');const activity=page.waitForResponse(r=>r.url().endsWith('/munkamenet/aktivitas'));await page.getByLabel('Teljes név',{exact:true}).fill('Megőrzendő piszkozat');await activity;
 if(draftEmail!==null)await page.getByLabel('E-mail-cím',{exact:true}).fill(draftEmail);
 await page.waitForFunction(()=>!Alpine.$data(document.querySelector('[data-session-timeout]')).busy);
 raw('session-timeout-fixture',mode,user.id,time,90);
 const response=page.waitForResponse(r=>r.url().endsWith('/munkamenet/allapot'));await page.evaluate(()=>window.dispatchEvent(new Event('online')));await response;await expect(warning(page)).toBeVisible();return user;
}
const rect=locator=>locator.evaluate(el=>{const r=el.getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height};});
async function expectKeyboardActionInView(action,height){
 // Native keyboard focus and the browser's scroll can commit on different frames.
 // Keep the original one-pixel bounds; wait for geometry, never retry the action.
 await expect.poll(async()=>{const b=await action.boundingBox();return b?Math.min(b.y+1,height+1-b.y-b.height):-Infinity;},{timeout:1000,intervals:[16,32,50,100]}).toBeGreaterThanOrEqual(0);
}

for(const mode of ['idle','overlap'])for(const [width,height] of [[1280,900],[320,300]]){
 test(`continuation loading keeps button and modal geometry: ${mode}, ${width}x${height}`,async({page})=>{
  await page.setViewportSize({width,height});await open(page,mode);
  const dialog=warning(page),button=dialog.getByRole('button',{name:'Munkamenet folytatása',exact:true});
  await button.scrollIntoViewIfNeeded();const before={dialog:await rect(dialog),button:await rect(button)};
  let release,entered,posts=0;const held=new Promise(resolve=>release=resolve),started=new Promise(resolve=>entered=resolve);
  await page.route('**/munkamenet/aktivitas',async route=>{posts++;entered();await held;await route.continue();});
  await button.click();await started;
  const after={dialog:await rect(dialog),button:await rect(dialog.locator('[data-timeout-primary]:visible'))};
  for(const item of ['dialog','button'])for(const key of ['x','y','width','height'])expect(Math.abs(after[item][key]-before[item][key]),JSON.stringify({item,key,before,after})).toBeLessThanOrEqual(1.5);
  const loading=dialog.getByRole('button',{name:'Folytatás folyamatban…',exact:true});await expect(loading).toBeDisabled();await expect(loading.locator('[data-timeout-loading]')).toBeVisible();await expect(dialog.getByRole('status')).toContainText('folytatása folyamatban');
  const counter=dialog.locator(mode==='idle'?'[data-timeout-countdown]':'[data-timeout-idle]'),old=await counter.textContent();await expect(counter).not.toHaveText(old);
  await loading.evaluate(el=>el.click());await page.locator('[data-session-timeout]').dispatchEvent('session-timeout-continue');expect(posts).toBe(1);
  release();await expect(dialog).toBeHidden();await expect(page.getByLabel('Teljes név',{exact:true})).toHaveValue('Megőrzendő piszkozat');
 });
}

for(const mode of ['idle','overlap','absolute']){
 test(`warning content and actions scroll in natural order without overlap: ${mode}`,async({page})=>{
  test.setTimeout(120000);await open(page,mode);const dialog=warning(page);
  for(const [width,height,scale] of [[320,256,1],[1440,900,1],[320,930,1],[375,420,1],[427,256,1],[256,205,1],[320,256,1.25],[320,256,1.5],[320,256,2]]){
   await page.setViewportSize({width,height});await page.evaluate(s=>document.documentElement.style.fontSize=16*s+'px',scale);
   await dialog.evaluate(el=>el.scrollTop=0);
   const geometry=await dialog.evaluate(el=>{
    const r=el.getBoundingClientRect(),content=el.querySelector('[data-timeout-content]'),actions=el.querySelector('[data-security-actions]');
    return {x:r.x,y:r.y,right:r.right,bottom:r.bottom,scrollWidth:el.scrollWidth,clientWidth:el.clientWidth,actionsY:actions.getBoundingClientRect().y,contentBottom:content.getBoundingClientRect().bottom,position:getComputedStyle(actions).position,nested:[...el.querySelectorAll('*')].filter(n=>['auto','scroll'].includes(getComputedStyle(n).overflowY)&&n.scrollHeight>n.clientHeight+1).length};
   });
   expect(geometry.x).toBeGreaterThanOrEqual(-1);expect(geometry.right).toBeLessThanOrEqual(width+1);expect(geometry.y).toBeGreaterThanOrEqual(-1);expect(geometry.bottom).toBeLessThanOrEqual(height+1);expect(geometry.scrollWidth).toBeLessThanOrEqual(geometry.clientWidth+1);
   expect(geometry.actionsY,JSON.stringify(geometry)).toBeGreaterThanOrEqual(geometry.contentBottom-1);expect(geometry.position).toBe('static');expect(geometry.nested).toBe(0);
   const title=await dialog.locator('[data-timeout-title]').boundingBox();expect(title.y).toBeGreaterThanOrEqual(geometry.y);
   const background=await page.evaluate(()=>scrollY);
   await dialog.evaluate(el=>el.scrollTop=el.scrollHeight/2);
   expect(await dialog.evaluate(el=>el.querySelector('[data-security-actions]').getBoundingClientRect().y>=el.querySelector('[data-timeout-content]').getBoundingClientRect().bottom-1)).toBe(true);
   for(const button of await dialog.locator('[data-security-actions] button:visible').all()){
    await button.focus();await button.scrollIntoViewIfNeeded();await expect(button).toBeFocused();const b=await button.boundingBox();const details=await dialog.evaluate(el=>({position:getComputedStyle(el).position,scroll:el.scrollTop,bodyY:scrollY,actualHeight:innerHeight,rect:el.getBoundingClientRect().toJSON(),active:document.activeElement?.textContent}));expect(b.y,JSON.stringify({width,height,scale,b,details})).toBeGreaterThanOrEqual(-1);expect(b.y+b.height,JSON.stringify({width,height,scale,b,details})).toBeLessThanOrEqual(height+1);
   }
   const actions=dialog.locator('[data-security-actions] button:visible');
   await actions.first().focus();await page.keyboard.press('Tab');await expect(actions.last()).toBeFocused();
   await expectKeyboardActionInView(actions.last(),height);
   await page.keyboard.press('Shift+Tab');await expect(actions.first()).toBeFocused();
   await expectKeyboardActionInView(actions.first(),height);
   await page.keyboard.press('Escape');await expect(dialog).toBeVisible();
   await dialog.evaluate(el=>el.scrollTop=el.scrollHeight);await dialog.hover();await page.mouse.wheel(0,600);
   expect(await page.evaluate(()=>scrollY),JSON.stringify({mode,width,height,scale,background,geometry,after:await dialog.evaluate(el=>({position:getComputedStyle(el).position,scroll:el.scrollTop,bodyY:scrollY,htmlOverflow:getComputedStyle(document.documentElement).overflowY,bodyOverflow:getComputedStyle(document.body).overflowY,rect:el.getBoundingClientRect().toJSON()}))})).toBe(background);
   await dialog.evaluate(el=>el.scrollTop=0);await expect(dialog.locator('[data-timeout-title]')).toBeInViewport();
  }
 });
}

for(const failure of ['server','network']){
 test(`loading resolves to an explicit safe ${failure} error without replay`,async({page})=>{
  await page.setViewportSize({width:320,height:420});await open(page,'idle');let posts=0;
  await page.route('**/munkamenet/aktivitas',route=>{posts++;return failure==='network'?route.abort():route.fulfill({status:500,body:'unavailable'});});
  const dialog=warning(page);await dialog.getByRole('button',{name:'Munkamenet folytatása',exact:true}).click();await expect(dialog.getByRole('alert')).toContainText('nem ellenőrizhető');await expect(dialog.getByRole('button',{name:'Munkamenet folytatása',exact:true})).toBeDisabled();await expect(dialog.getByRole('button',{name:'Állapot ellenőrzése',exact:true})).toBeEnabled();expect(posts).toBe(1);
 });
}

test('expiry while continuation is pending remains server enforced and does not replay the form',async({page})=>{
 const user=await open(page,'idle');let release,entered,posts=0;const held=new Promise(resolve=>release=resolve),started=new Promise(resolve=>entered=resolve);
 await page.route('**/munkamenet/aktivitas',async route=>{posts++;entered();await held;await route.continue();});
 await warning(page).getByRole('button',{name:'Munkamenet folytatása',exact:true}).click();await started;
 raw('session-timeout-fixture','idle',user.id,time,0);release();await expect(page).toHaveURL(/\/login$/);await expect(page.locator('[data-feedback-type="info"]')).toContainText('inaktivitás');expect(posts).toBe(1);
});

for(const failure of ['server','network']){
 test(`failed continuation restores usable focus and successful verification restores the primary action: ${failure}`,async({page})=>{
  await page.setViewportSize({width:320,height:300});await open(page,'idle');let posts=0;
  await page.route('**/munkamenet/aktivitas',route=>{posts++;return posts===1?(failure==='network'?route.abort():route.fulfill({status:500,body:'unavailable'})):route.continue();});
  const dialog=warning(page);await dialog.getByRole('button',{name:'Munkamenet folytatása',exact:true}).click();
  await expect(dialog.getByRole('alert')).toContainText('nem ellenőrizhető');
  const verify=dialog.getByRole('button',{name:'Állapot ellenőrzése',exact:true});
  await expect(verify,JSON.stringify(await page.evaluate(()=>({tag:document.activeElement?.tagName,id:document.activeElement?.id,text:document.activeElement?.textContent?.slice(0,80)})))).toBeFocused();
  const b=await verify.boundingBox();expect(b.y).toBeGreaterThanOrEqual(0);expect(b.y+b.height).toBeLessThanOrEqual(301);
  await verify.click();await expect(dialog.getByRole('alert')).toBeHidden();
  const primary=dialog.getByRole('button',{name:'Munkamenet folytatása',exact:true});await expect(primary).toBeFocused();await expect(primary).toBeEnabled();
  await primary.click();await expect(dialog).toBeHidden();expect(posts).toBe(2);await expect(page.getByLabel('Teljes név',{exact:true})).toHaveValue('Megőrzendő piszkozat');
 });
}

test('resizing during continuation keeps a single request, releases scroll lock and supports a fresh warning',async({page})=>{
 const user=await open(page,'idle');let release,entered,posts=0;const held=new Promise(resolve=>release=resolve),started=new Promise(resolve=>entered=resolve);
 await page.route('**/munkamenet/aktivitas',async route=>{posts++;entered();await held;await route.continue();});
 const dialog=warning(page);await dialog.getByRole('button',{name:'Munkamenet folytatása',exact:true}).click();await started;
 for(const [width,height] of [[320,256],[1440,900],[375,420]]){
  await page.setViewportSize({width,height});const loading=dialog.getByRole('button',{name:'Folytatás folyamatban…',exact:true});await loading.scrollIntoViewIfNeeded();await expect(loading).toBeDisabled();
  const b=await loading.boundingBox();expect(b.x).toBeGreaterThanOrEqual(0);expect(b.x+b.width).toBeLessThanOrEqual(width+1);expect(b.y).toBeGreaterThanOrEqual(0);expect(b.y+b.height).toBeLessThanOrEqual(height+1);
 }
 expect(posts).toBe(1);release();await expect(dialog).toBeHidden();
 await page.evaluate(()=>window.scrollTo(0,200));await expect.poll(()=>page.evaluate(()=>scrollY)).toBeGreaterThan(0);
 raw('session-timeout-fixture','idle',user.id,time,90);const checked=page.waitForResponse(r=>r.url().endsWith('/munkamenet/allapot'));await page.evaluate(()=>window.dispatchEvent(new Event('online')));await checked;
 await expect(dialog).toBeVisible();const primary=dialog.getByRole('button',{name:'Munkamenet folytatása',exact:true});await expect(primary).toBeEnabled();await expect(primary).toBeFocused();await expect(dialog.locator('[data-timeout-loading]')).toBeHidden();
 await primary.scrollIntoViewIfNeeded();await primary.click();await expect(dialog).toBeHidden();expect(posts).toBe(2);
});

test('cancelling logout preserves the warning, draft and usable actions without submitting',async({page})=>{
 await page.setViewportSize({width:320,height:300});await open(page,'overlap');let posts=0;page.on('request',r=>{if(r.url().endsWith('/logout'))posts++;});
 await expect(page.locator('[data-account-form]')).toHaveAttribute('data-form-dirty','true');
 const dialog=warning(page);page.once('dialog',async confirmation=>{expect(confirmation.type()).toBe('confirm');await confirmation.dismiss();});
 await dialog.getByRole('button',{name:'Kijelentkezés',exact:true}).click();await expect(dialog).toBeVisible();expect(posts).toBe(0);
 await expect(page.getByLabel('Teljes név',{exact:true})).toHaveValue('Megőrzendő piszkozat');const primary=dialog.getByRole('button',{name:'Munkamenet folytatása',exact:true});await expect(primary).toBeEnabled();await primary.click();await expect(dialog).toBeHidden();
});

test('normal read-only status refresh preserves intentional focus and scroll position',async({page})=>{
 await page.setViewportSize({width:320,height:300});await open(page,'overlap');const dialog=warning(page),logout=dialog.getByRole('button',{name:'Kijelentkezés',exact:true});
 await expect(dialog.getByRole('button',{name:'Munkamenet folytatása',exact:true})).toBeFocused();await logout.focus();await dialog.evaluate(el=>el.scrollTop=0);const before=await dialog.evaluate(el=>el.scrollTop);
 const response=page.waitForResponse(r=>r.url().endsWith('/munkamenet/allapot'));await page.evaluate(()=>window.dispatchEvent(new Event('online')));await response;
 await expect(logout).toBeFocused();expect(await dialog.evaluate(el=>el.scrollTop)).toBe(before);
});

for(const [width,height] of [[1280,900],[320,930]]){
 test(`cancel logout and recover a continuation through real browser offline mode: ${width}x${height}`,async({page,context})=>{
  await page.setViewportSize({width,height});const email='offline-draft@example.test';const user=await open(page,'idle',email);
  let logoutPosts=0,accountPosts=0,acceptedActivities=0;
  page.on('request',r=>{if(r.method()==='POST'){const path=new URL(r.url()).pathname;if(path==='/logout')logoutPosts++;if(path==='/users')accountPosts++;}});
  page.on('response',r=>{if(r.url().endsWith('/munkamenet/aktivitas')&&r.request().method()==='POST'&&r.status()===200)acceptedActivities++;});
  const dialog=warning(page),name=page.getByLabel('Teljes név',{exact:true}),mail=page.getByLabel('E-mail-cím',{exact:true});
  const draft=async()=>{await expect(name).toHaveValue('Megőrzendő piszkozat');await expect(mail).toHaveValue(email);await expect(page.locator('[data-account-form]')).toHaveAttribute('data-form-dirty','true');};
  await draft();let confirmations=0;page.once('dialog',async confirmation=>{confirmations++;expect(confirmation.type()).toBe('confirm');await confirmation.dismiss();});
  await dialog.getByRole('button',{name:'Kijelentkezés',exact:true}).click();await expect(dialog).toBeVisible();expect(confirmations).toBe(1);expect(logoutPosts).toBe(0);await draft();
  const before=JSON.parse(raw('session-timeout-fixture','state',user.id,time));
  await context.setOffline(true);
  await dialog.getByRole('button',{name:'Munkamenet folytatása',exact:true}).click();await expect(dialog.getByRole('alert')).toContainText('nem ellenőrizhető');
  await expect(dialog.getByRole('button',{name:'Állapot ellenőrzése',exact:true})).toBeFocused();
  await expect(dialog.locator('[data-timeout-loading]')).toBeHidden();await expect(dialog.getByRole('status')).toHaveText('');
  await expect(dialog.getByRole('button',{name:'Munkamenet folytatása',exact:true})).toBeDisabled();
  expect(await page.locator('[data-session-timeout]').evaluate(el=>Alpine.$data(el).busy)).toBe(false);await draft();
  const failed=JSON.parse(raw('session-timeout-fixture','state',user.id,time));expect(failed.timing.idle).toBe(before.timing.idle);expect(failed.timing.absolute).toBe(before.timing.absolute);expect(acceptedActivities).toBe(0);
  const checked=page.waitForResponse(r=>r.url().endsWith('/munkamenet/allapot')&&r.status()===200);
  await context.setOffline(false);await checked;
  await expect(dialog.getByRole('alert')).toBeHidden();const primary=dialog.getByRole('button',{name:'Munkamenet folytatása',exact:true});await expect(primary).toBeEnabled();await expect(primary).toBeFocused();
  const reconnected=JSON.parse(raw('session-timeout-fixture','state',user.id,time));expect(reconnected.timing.idle).toBe(before.timing.idle);expect(acceptedActivities).toBe(0);
  const continued=page.waitForResponse(r=>r.url().endsWith('/munkamenet/aktivitas')&&r.status()===200);await primary.click();await continued;
  await expect(dialog).toBeHidden();await draft();expect(acceptedActivities).toBe(1);expect(logoutPosts).toBe(0);expect(accountPosts).toBe(0);
  const after=JSON.parse(raw('session-timeout-fixture','state',user.id,time));expect(after.timing.idle).toBeGreaterThan(before.timing.idle);expect(after.timing.absolute).toBe(before.timing.absolute);expect(after.count).toBe(before.count);
 });
}
