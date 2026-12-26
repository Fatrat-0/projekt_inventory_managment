import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
const raw=(file,...args)=>execFileSync('php',['tests/Browser/'+file+'.php',...args.map(String)],{encoding:'utf8'}).trim();
const create=active=>JSON.parse(raw('mfa-fixture','create','worker',active?'active':''));
const time=Date.parse('2026-12-17T12:00:00Z')/1000;
async function login(page,user,finish=true){
 await page.context().addCookies([{name:'inventory_browser_test_time',value:'2026-12-17T12:00:00Z',url:test.info().project.use.baseURL}]);
 await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(user.email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();
 await expect(page).not.toHaveURL(/\/login$/);await page.waitForLoadState('domcontentloaded');
 if(finish&&await page.locator('#mfa-code').count()){await page.locator('#mfa-code').fill(raw('mfa-fixture','code',user.id,time));await page.getByRole('button',{name:'Megerősítés',exact:true}).click();}
 if(finish) await expect(page).toHaveURL(/dashboard/);
}
async function openBulk(page){await page.locator('[data-session-danger]').getByRole('button',{name:'Kijelentkezés minden más eszközről',exact:true}).click();return page.getByRole('dialog',{name:'Kijelentkezés minden más eszközről',exact:true});}
const submit=dialog=>dialog.getByRole('button',{name:'Minden más munkamenet megszüntetése',exact:true});
test.use({trace:'off',screenshot:'off',video:'off'});

test('rapid close and reopen cannot clear newly entered credentials and opening an already open dialog is idempotent',async({page})=>{
 const user=create(false);await login(page,user);raw('profile-sessions-fixture','others',user.id,1);await page.goto('/profile/munkamenetek');const dialog=await openBulk(page);
 await dialog.evaluate(el=>{
  const component=window.Alpine.$data(el.closest('[data-security-modal]'));
  component.close();component.open();
  const password=el.querySelector('[name=current_password]');password.value='newly entered value';password.dispatchEvent(new Event('input',{bubbles:true}));
  const checkbox=el.querySelector('[name=confirmed]');checkbox.checked=true;checkbox.dispatchEvent(new Event('change',{bubbles:true}));
 });
 await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
 await expect(dialog.getByLabel('Jelenlegi jelszó',{exact:true})).toHaveValue('newly entered value');await expect(submit(dialog)).toBeEnabled();
 await dialog.evaluate(el=>window.Alpine.$data(el.closest('[data-security-modal]')).open());
 await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
 await expect(dialog.getByLabel('Jelenlegi jelszó',{exact:true})).toHaveValue('newly entered value');await expect(submit(dialog)).toBeEnabled();
});

test('a late close from a different dialog cannot reset the active recovery mode',async({page})=>{
 const user=create(true);await login(page,user);raw('profile-sessions-fixture','others',user.id,1);await page.goto('/profile/munkamenetek');const dialog=await openBulk(page);
 await dialog.getByRole('button',{name:'Nem férek hozzá a hitelesítő alkalmazásomhoz',exact:true}).click();await dialog.getByLabel('Helyreállítási kód',{exact:true}).fill('12345678-12345678-12345678-12345678');
 await page.locator('[data-other-session] [data-security-modal]').evaluate(root=>window.Alpine.$data(root).closed());
 await expect(dialog.getByLabel('Helyreállítási kód',{exact:true})).toBeVisible();await expect(dialog.locator('[data-mfa-recovery]')).toBeEnabled();await expect(dialog.locator('[data-mfa-code]')).toBeDisabled();
 await page.evaluate(()=>window.dispatchEvent(new Event('mfa-clear')));await expect(dialog.locator('[data-mfa-code]')).toBeEnabled();await expect(dialog.locator('[data-mfa-recovery]')).toBeDisabled();
});

test('pending confirmation blocks duplicate submission, Escape and replacement, and an error is cleared on reopening',async({page})=>{
 const user=create(false);await login(page,user);raw('profile-sessions-fixture','others',user.id,1);await page.goto('/profile/munkamenetek');let release,entered,posts=0;const waiting=new Promise(resolve=>release=resolve),started=new Promise(resolve=>entered=resolve);
 await page.route('**/profile/munkamenetek/egyebek',async route=>{posts++;entered();await waiting;await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({errors:{current_password:['A jelenlegi jelszó hibás.']}})});});
 const dialog=await openBulk(page);await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('wrong');await dialog.locator('[name=confirmed]').check();
 await dialog.locator('form').evaluate(form=>{form.requestSubmit();window.Alpine.$data(document.querySelector('[data-other-session] [data-security-modal]')).open();});await started;
 await expect(submit(dialog)).toBeDisabled();await expect(dialog.getByRole('button',{name:'Mégse',exact:true})).toBeDisabled();await page.keyboard.press('Escape');await expect(dialog).toBeVisible();
 await page.locator('[data-other-session] [data-security-modal]').evaluate(root=>window.Alpine.$data(root).open());await expect(dialog).toBeVisible();await expect(page.locator('dialog[open]')).toHaveCount(1);
 await dialog.locator('form').evaluate(form=>form.requestSubmit());expect(posts).toBe(1);release();await expect(dialog.getByRole('alert')).toContainText('A jelenlegi jelszó hibás');await expect(submit(dialog)).toBeDisabled();
 await dialog.getByRole('button',{name:'Mégse',exact:true}).click();await openBulk(page);await expect(dialog.getByRole('alert')).toBeHidden();await expect(dialog.getByLabel('Jelenlegi jelszó',{exact:true})).toHaveValue('');await expect(submit(dialog)).toBeDisabled();
});

test('password-only confirmation is visibly gated, keeps exact input and clears secrets and visibility on reopen',async({page})=>{
 const user=create(false);await login(page,user);raw('profile-sessions-fixture','others',user.id,1);await page.goto('/profile/munkamenetek');let dialog=await openBulk(page);
 const password=dialog.getByLabel('Jelenlegi jelszó',{exact:true}),confirmed=dialog.locator('[name=confirmed]');
 await expect(submit(dialog)).toBeDisabled();await confirmed.check();await expect(submit(dialog)).toBeDisabled();await password.fill('  exact existing value  ');await expect(password).toHaveValue('  exact existing value  ');await expect(submit(dialog)).toBeEnabled();await confirmed.uncheck();await expect(submit(dialog)).toBeDisabled();
 await dialog.getByRole('button',{name:'Jelszó megjelenítése · Jelenlegi jelszó',exact:true}).click();await expect(password).toHaveAttribute('type','text');await dialog.getByRole('button',{name:'Mégse',exact:true}).click();dialog=await openBulk(page);
 await expect(dialog.getByLabel('Jelenlegi jelszó',{exact:true})).toHaveValue('');await expect(dialog.getByLabel('Jelenlegi jelszó',{exact:true})).toHaveAttribute('type','password');await expect(dialog.locator('[name=confirmed]')).not.toBeChecked();await expect(submit(dialog)).toBeDisabled();
 await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('wrong');await dialog.locator('[name=confirmed]').check();await submit(dialog).click();await expect(dialog.getByRole('alert')).toContainText('A jelenlegi jelszó hibás');await expect(submit(dialog)).toBeDisabled();await expect(page.locator('[data-other-sessions]')).toHaveText('1');
});

test('TOTP and recovery modes use existing native formats, ignore the disabled factor and retain server validation',async({page})=>{
 const user=create(true);await login(page,user);raw('profile-sessions-fixture','others',user.id,1);await page.goto('/profile/munkamenetek');let dialog=await openBulk(page);
 const password=dialog.getByLabel('Jelenlegi jelszó',{exact:true}),totp=dialog.locator('[data-mfa-code]');await password.fill('browser-test-password');await dialog.locator('[name=confirmed]').check();await expect(submit(dialog)).toBeDisabled();
 for(const code of ['12345','abcdef','1234567']){await totp.fill(code);await expect(submit(dialog)).toBeDisabled();}
 const used=raw('mfa-fixture','code',user.id,time);await totp.fill(used);await expect(submit(dialog)).toBeEnabled();await submit(dialog).click();await expect(dialog.getByRole('alert')).toContainText('A kód hibás');await expect(submit(dialog)).toBeDisabled();
 await password.fill('browser-test-password');await dialog.getByRole('button',{name:'Nem férek hozzá a hitelesítő alkalmazásomhoz',exact:true}).click();const recovery=dialog.getByLabel('Helyreállítási kód',{exact:true});await expect(totp).toBeDisabled();await expect(totp).toHaveValue('');await recovery.fill('12345678');await expect(submit(dialog)).toBeDisabled();await recovery.fill('12345678-12345678-12345678-12345678');await expect(submit(dialog)).toBeEnabled();
 await dialog.getByRole('button',{name:'Vissza a hitelesítő alkalmazáshoz',exact:true}).click();await expect(recovery).toBeDisabled();await expect(recovery).toHaveValue('');await expect(submit(dialog)).toBeDisabled();
 const csrf=await page.locator('meta[name=csrf-token]').getAttribute('content');const response=await page.request.post('/profile/munkamenetek/egyebek',{form:{_token:csrf,current_password:'browser-test-password',confirmed:1},headers:{Accept:'application/json'}});expect(response.status()).toBe(422);
 await expect(page.locator('[data-other-sessions]')).toHaveText('1');await page.keyboard.press('Escape');dialog=await openBulk(page);await expect(dialog.locator('[name=confirmed]')).not.toBeChecked();await expect(dialog.locator('[data-mfa-code]')).toHaveValue('');await expect(dialog.locator('[data-mfa-recovery]')).toHaveValue('');await expect(submit(dialog)).toBeDisabled();
});

test('both confirmation action rows fit seven widths, retain order, trap focus and remain reachable at small heights',async({page})=>{
 test.setTimeout(120000);const user=create(true);await login(page,user);raw('profile-sessions-fixture','long',user.id);const errors=[];page.on('pageerror',error=>errors.push(error.message));
 const check=async dialog=>{
  const actions=dialog.locator('[data-security-actions]'),buttons=actions.getByRole('button');await expect(buttons.nth(0)).toHaveText('Mégse');await expect(buttons.nth(1)).toContainText('megszüntetése');
  const boxes=await buttons.evaluateAll(items=>items.map(el=>{const r=el.getBoundingClientRect();return {x:r.x,y:r.y,right:r.right,height:r.height};}));
  if(page.viewportSize().width>=768){expect(Math.abs(boxes[0].y-boxes[1].y)).toBeLessThan(2);expect(boxes[1].x).toBeGreaterThan(boxes[0].right);}
  expect(await dialog.evaluate(el=>el.scrollWidth<=el.clientWidth+1&&el.matches(':modal'))).toBe(true);
  for(let i=0;i<8;i++){
   await page.keyboard.press('Tab');const focus=await dialog.evaluate(el=>({inside:el.contains(document.activeElement),browserBoundary:document.activeElement===document.body}));
   // Native Chrome dialogs allow a stop in browser chrome (BODY is active then), never in the inert background page.
   expect(focus.inside||focus.browserBoundary).toBe(true);
   if(focus.browserBoundary){await page.keyboard.press('Tab');expect(await dialog.evaluate(el=>el.contains(document.activeElement))).toBe(true);}
  }
  expect(await dialog.evaluate(()=>{const before=document.activeElement;document.querySelector('.app-skip-link').focus();return before===document.activeElement;})).toBe(true);
  await page.keyboard.press('Escape');await expect(dialog).toBeHidden();
 };
 for(const width of [320,375,768,1024,1280,1440,1920])for(const collapsed of [false,true]){
  await page.setViewportSize({width,height:900});await page.goto('/profile/munkamenetek');await page.evaluate(value=>localStorage.setItem('inventory.sidebar.collapsed',String(value)),collapsed);await page.reload();
  const trigger=page.locator('[data-other-session]').getByRole('button',{name:'Munkamenet megszüntetése',exact:true});await trigger.click();const single=page.getByRole('dialog',{name:'Munkamenet megszüntetése',exact:true});await expect(single.locator('[data-session-confirm-summary]')).toContainText('Maszkolt IP-cím');await expect(single.locator('time')).toHaveAttribute('datetime',/2026/);await check(single);await expect(trigger).toBeFocused();await check(await openBulk(page));expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
 }
 for(const scale of [1.25,1.5,2]){await page.setViewportSize({width:375,height:420});await page.goto('/profile/munkamenetek');await page.evaluate(value=>document.documentElement.style.fontSize=16*value+'px',scale);const dialog=await openBulk(page);await dialog.getByRole('button',{name:'Mégse',exact:true}).scrollIntoViewIfNeeded();const box=await dialog.getByRole('button',{name:'Mégse',exact:true}).boundingBox();expect(box.y).toBeGreaterThanOrEqual(0);expect(box.y+box.height).toBeLessThanOrEqual(421);await page.keyboard.press('Escape');}
 expect(errors).toEqual([]);
});

test('local branded icons decode at small sizes on light and dark backgrounds and all HTML layout families share them',async({page})=>{
 const check=async()=>{const links=page.locator('link[rel=icon]');await expect(links).toHaveCount(2);expect(await page.locator('link[rel=icon][type="image/svg+xml"]').getAttribute('href')).toMatch(/\/favicon.svg\?v=[a-f0-9]{12}$/);expect(await page.locator('link[rel=icon][type="image/x-icon"]').getAttribute('href')).toMatch(/\/favicon.ico\?v=[a-f0-9]{12}$/);
  for(const src of await page.locator('script[type=module][src]').evaluateAll(items=>items.map(item=>item.src))){const asset=new URL(src);expect(asset.origin).toBe(new URL(test.info().project.use.baseURL).origin);expect(asset.pathname).toMatch(/^\/build\/assets\//);}
 };
 for(const path of ['/login','/forgot-password','/reset-password/invalid?email=test@example.test','/fiokmuvelet/invalid']){await page.goto(path);await check();}
 for(const theme of ['light','dark']){
  await page.emulateMedia({colorScheme:theme});await page.goto('/login');
  for(const [path,type] of [['/favicon.svg',/image\/svg\+xml/],['/favicon.ico',/image\/(x-icon|vnd.microsoft.icon)/]]){const response=await page.request.get(path);expect(response.status()).toBe(200);expect(response.headers()['content-type']).toMatch(type);}
  const ico=await page.evaluate(async()=>{const image=new Image();image.src='/favicon.ico';await image.decode();return {width:image.naturalWidth,height:image.naturalHeight};});expect([16,32]).toContain(ico.width);expect(ico.height).toBe(ico.width);
  const stats=await page.evaluate(async theme=>{const image=new Image();image.src='/favicon.svg';await image.decode();return [16,32].map(size=>{const canvas=document.createElement('canvas');canvas.width=canvas.height=size;const context=canvas.getContext('2d');context.fillStyle=theme==='dark'?'#111827':'#ffffff';context.fillRect(0,0,size,size);context.drawImage(image,0,0,size,size);const data=context.getImageData(0,0,size,size).data;let purple=0,light=0;for(let i=0;i<data.length;i+=4){if(data[i+2]>data[i]+60&&data[i+2]>data[i+1]+60)purple++;if(data[i]>180&&data[i+1]>180&&data[i+2]>180)light++;}return {purple,light};});},theme);
  for(const stat of stats){expect(stat.purple).toBeGreaterThan(30);expect(stat.light).toBeGreaterThan(3);}
 }
 const user=create(true);await login(page,user,false);await expect(page).toHaveURL(/mfa\/ellenorzes/);await check();await page.locator('#mfa-code').fill(raw('mfa-fixture','code',user.id,time));await page.getByRole('button',{name:'Megerősítés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);await page.goto('/profile/munkamenetek');await check();
});
