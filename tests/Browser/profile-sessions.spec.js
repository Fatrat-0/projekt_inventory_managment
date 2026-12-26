import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {openModuleLink} from './module-navigation-helpers';
const raw=(file,...args)=>execFileSync('php',['tests/Browser/'+file+'.php',...args.map(String)],{encoding:'utf8'}).trim();
const create=(active=false)=>JSON.parse(raw('mfa-fixture','create','worker',active?'active':''));
const seed=(action,user,...args)=>raw('profile-sessions-fixture',action,user.id,...args);
const list=user=>JSON.parse(raw('session-registry-fixture','list',user.id));
const time=Date.parse('2026-12-17T12:00:00Z')/1000;
async function clock(page,t=time){await page.context().addCookies([{name:'inventory_browser_test_time',value:new Date(t*1000).toISOString().replace('.000Z','Z'),url:test.info().project.use.baseURL}]);}
async function login(page,user,t=time){
 await clock(page,t);await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(user.email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();
 await expect(page).not.toHaveURL(/\/login$/);await page.waitForLoadState('domcontentloaded');
 if(await page.locator('#mfa-code').count()){await page.locator('#mfa-code').fill(raw('mfa-fixture','code',user.id,t));await page.getByRole('button',{name:'Megerősítés',exact:true}).click();}
 await expect(page).toHaveURL(/dashboard/);
}
async function bulk(page){await page.locator('[data-session-danger]').getByRole('button',{name:'Kijelentkezés minden más eszközről',exact:true}).click();return page.getByRole('dialog',{name:'Kijelentkezés minden más eszközről',exact:true});}
test.use({trace:'off',screenshot:'off',video:'off'});

test('single revocation reauthenticates for each target with MFA and preserves a third real browser',async({browser})=>{
 const user=create(true),contexts=await Promise.all([browser.newContext(),browser.newContext(),browser.newContext()]);
 try{
  const [a,b,c]=await Promise.all(contexts.map(context=>context.newPage()));await login(a,user);const own=list(user)[0].id;
  await login(b,user,time+31);const second=list(user).find(row=>row.id!==own).id;await login(c,user,time+62);const third=list(user).find(row=>row.id!==own&&row.id!==second).id;
  await clock(a,time+93);await a.goto('/profile/munkamenetek');const row=a.locator('[data-other-session]').filter({has:a.locator('form[action$="/'+second+'/megszuntetes"]')});await row.getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();
  let dialog=a.getByRole('dialog',{name:'Munkamenet megszüntetése',exact:true}),button=dialog.getByRole('button',{name:'Munkamenet megszüntetése',exact:true});await expect(button).toBeDisabled();await expect(dialog.locator('[name=confirmed]')).toHaveCount(0);
  const code=raw('mfa-fixture','code',user.id,time+93);await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('wrong');await dialog.locator('[data-mfa-code]').fill(code);await button.click();await expect(dialog.getByRole('alert')).toContainText('A jelenlegi jelszó hibás');
  await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await dialog.locator('[data-mfa-code]').fill('bad');await expect(button).toBeDisabled();await dialog.locator('[data-mfa-code]').fill(code);await button.click();
  await expect(a.locator('[data-active-sessions]')).toHaveText('2');expect((await b.request.get('/read-access',{headers:{Accept:'application/json'}})).status()).toBe(401);expect((await b.request.get('/export-inventory',{maxRedirects:0})).status()).toBe(302);expect((await c.request.get('/read-access',{headers:{Accept:'application/json'}})).status()).toBe(200);
  const csrf=await a.locator('meta[name=csrf-token]').getAttribute('content'),url='/profile/munkamenetek/'+third+'/megszuntetes';
  expect((await a.request.post(url,{form:{_token:csrf},headers:{Accept:'application/json'}})).status()).toBe(422);
  expect((await a.request.post(url,{form:{_token:csrf,current_password:'browser-test-password',factor:code},headers:{Accept:'application/json'}})).status()).toBe(422);
  const recovery=seed('recovery',user);await a.locator('[data-other-session]').getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();dialog=a.getByRole('dialog',{name:'Munkamenet megszüntetése',exact:true});await expect(dialog.getByLabel('Jelenlegi jelszó',{exact:true})).toHaveValue('');
  await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await dialog.getByRole('button',{name:'Nem férek hozzá a hitelesítő alkalmazásomhoz',exact:true}).click();await dialog.getByLabel('Helyreállítási kód',{exact:true}).fill(recovery);await dialog.getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();
  await expect(a.locator('[data-active-sessions]')).toHaveText('1');await expect(a.locator('[data-current-method]')).toHaveText('Helyreállítási kóddal hitelesítve');expect(list(user).find(row=>!row.revoked_at).id).toBe(own);expect((await c.request.get('/read-access',{headers:{Accept:'application/json'}})).status()).toBe(401);
  await a.goto('/profile');await expect(a).toHaveURL(/profile$/);
 }finally{for(const context of contexts)await context.close();}
});

test('single and bulk share a persistent authentication budget across target and factor mode changes',async({page})=>{
 raw('mfa-fixture','rate-cache','on');
 try{
  const user=create();await login(page,user);seed('others',user,2);await page.goto('/profile/munkamenetek');const rows=list(user),csrf=await page.locator('meta[name=csrf-token]').getAttribute('content');
  for(let i=0;i<5;i++){
   const url=i%2?'/profile/munkamenetek/egyebek':'/profile/munkamenetek/'+rows[i%rows.length].id+'/megszuntetes',form={_token:csrf,current_password:'wrong',factor:'bad',recovery:String(i%2)};if(i%2)form.confirmed='1';
   expect((await page.request.post(url,{form,headers:{Accept:'application/json'}})).status()).toBe(422);
  }
  await page.locator('[data-other-session]').first().getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();const dialog=page.getByRole('dialog',{name:'Munkamenet megszüntetése',exact:true});await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await dialog.getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();await expect(dialog.getByRole('alert')).toContainText('Túl sok próbálkozás');await expect(page.locator('[data-active-sessions]')).toHaveText('3');
 }finally{raw('mfa-fixture','rate-cache','off');}
});

test('two actual browsers identify themselves, enforce CSRF and single revoke removes HTML JSON PDF access',async({browser})=>{
 const user=create(),a=await browser.newContext(),b=await browser.newContext();
 try{
  const first=await a.newPage(),second=await b.newPage();await login(first,user);await login(second,user);
  for(const p of [first,second]){await p.goto('/profile/munkamenetek');await expect(p.locator('[data-active-sessions]')).toHaveText('2');await expect(p.locator('[data-other-sessions]')).toHaveText('1');await expect(p.locator('[data-current-session]')).toContainText('Jelenlegi munkamenet');}
  const row=first.locator('[data-other-session]');const action=await row.locator('form').getAttribute('action');
  expect((await first.request.post(action,{data:{confirmed:1},headers:{Accept:'application/json'},maxRedirects:0})).status()).toBe(419);
  await row.getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();let dialog=first.getByRole('dialog',{name:'Munkamenet megszüntetése',exact:true});await expect(dialog).toBeVisible();await first.keyboard.press('Escape');await expect(dialog).toBeHidden();
  await row.getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await dialog.getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();
  await expect(first.locator('[data-other-sessions]')).toHaveText('0');await expect(first.locator('[data-session-empty]')).toBeVisible();
  expect((await second.request.get('/read-access',{headers:{Accept:'application/json'},maxRedirects:0})).status()).toBe(401);
  expect((await second.request.get('/export-inventory',{headers:{Accept:'application/pdf'},maxRedirects:0})).status()).toBe(302);
  await second.goto('/profile');await expect(second).toHaveURL(/login$/);await first.goto('/profile');await expect(first).toHaveURL(/profile$/);
 }finally{await a.close();await b.close();}
});

test('bulk requires correct password and fresh MFA, closes a real other browser and pending flow, keeps its current UUID',async({browser})=>{
 const user=create(true),a=await browser.newContext(),b=await browser.newContext();
 try{
  const first=await a.newPage(),second=await b.newPage();await login(first,user);const own=list(user)[0].id;await login(second,user,time+31);seed('pending',user);await clock(first,time+62);
  await first.goto('/profile/munkamenetek');let dialog=await bulk(first);await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('wrong');await dialog.locator('[name=factor]').first().fill(raw('mfa-fixture','code',user.id,time+62));await dialog.locator('[name=confirmed]').check();await dialog.getByRole('button',{name:'Minden más munkamenet megszüntetése',exact:true}).click();
  await expect(dialog.getByRole('alert')).toContainText('A jelenlegi jelszó hibás');await expect(dialog.locator('[name=current_password]')).toHaveValue('');
  await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await dialog.locator('[name=factor]').first().fill(raw('mfa-fixture','code',user.id,time+62));await dialog.locator('[name=confirmed]').check();await dialog.getByRole('button',{name:'Minden más munkamenet megszüntetése',exact:true}).click();
  await expect(first.locator('[data-active-sessions]')).toHaveText('1');await expect(first.locator('[data-other-sessions]')).toHaveText('0');
  const rows=list(user);expect(rows.filter(r=>r.revoked_at===null)).toHaveLength(1);expect(rows.find(r=>r.revoked_at===null).id).toBe(own);
  expect((await second.request.get('/read-access',{headers:{Accept:'application/json'}})).status()).toBe(401);
 }finally{await a.close();await b.close();}
});

test('recovery confirmation is accepted once and accurately labels the renewed current session',async({page})=>{
 const user=create(true);await login(page,user);seed('others',user,1);const code=seed('recovery',user);await page.goto('/profile/munkamenetek');let dialog=await bulk(page);
 await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await dialog.getByRole('button',{name:'Nem férek hozzá a hitelesítő alkalmazásomhoz',exact:true}).click();await dialog.getByLabel('Helyreállítási kód',{exact:true}).fill(code);await dialog.locator('[name=confirmed]').check();await dialog.getByRole('button',{name:'Minden más munkamenet megszüntetése',exact:true}).click();
 await expect(page.locator('[data-current-method]')).toHaveText('Helyreállítási kóddal hitelesítve');seed('others',user,1);await page.reload();dialog=await bulk(page);
 await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await dialog.getByRole('button',{name:'Nem férek hozzá a hitelesítő alkalmazásomhoz',exact:true}).click();await dialog.getByLabel('Helyreállítási kód',{exact:true}).fill(code);await dialog.locator('[name=confirmed]').check();await dialog.getByRole('button',{name:'Minden más munkamenet megszüntetése',exact:true}).click();await expect(dialog.getByRole('alert')).toContainText('A kód hibás');await expect(page.locator('[data-other-sessions]')).toHaveText('1');
});

test('bulk confirmation still renews current authentication when the last other session disappears while its dialog is open',async({page})=>{
 const user=create(true);await login(page,user);const own=list(user)[0].id;
 const [other]=JSON.parse(seed('others',user,1));const code=seed('recovery',user);await page.goto('/profile/munkamenetek');const dialog=await bulk(page);
 raw('session-registry-fixture','revoke',user.id,other);
 await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await dialog.getByRole('button',{name:'Nem férek hozzá a hitelesítő alkalmazásomhoz',exact:true}).click();await dialog.getByLabel('Helyreállítási kód',{exact:true}).fill(code);await dialog.locator('[name=confirmed]').check();await dialog.getByRole('button',{name:'Minden más munkamenet megszüntetése',exact:true}).click();
 await expect(page.locator('[data-current-method]')).toHaveText('Helyreállítási kóddal hitelesítve');await expect(page.locator('[data-active-sessions]')).toHaveText('1');await expect(page.locator('[data-other-sessions]')).toHaveText('0');
 expect(list(user).filter(row=>row.revoked_at===null).map(row=>row.id)).toEqual([own]);await page.goto('/profile');await expect(page).toHaveURL(/profile$/);
});

test('more than one hundred sessions are paginated, counted in full and bulk is not restricted to the visible page',async({page})=>{
 const user=create();await login(page,user);seed('others',user,105);seed('mixed',user);await page.goto('/profile/munkamenetek?page=9');
 await expect(page.locator('[data-active-sessions]')).toHaveText('106');await expect(page.locator('[data-other-sessions]')).toHaveText('105');await expect(page.locator('[data-other-session]')).toHaveCount(9);await expect(page.locator('[data-current-session]')).toBeVisible();
 const body=await page.content();for(const key of ['binding_digest','mfa_policy','access_version','remember_token'])expect(body).not.toContain(key);
 const dialog=await bulk(page);await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await dialog.locator('[name=confirmed]').check();await dialog.getByRole('button',{name:'Minden más munkamenet megszüntetése',exact:true}).click();await expect(page.locator('[data-active-sessions]')).toHaveText('1');await expect(page.locator('[data-session-pagination]')).toHaveCount(0);
});

test('pending-only other authentication does not inflate active counts and can still be terminated',async({page})=>{
 const user=create();await login(page,user);seed('pending',user);await page.goto('/profile/munkamenetek');await expect(page.locator('[data-other-sessions]')).toHaveText('0');await expect(page.locator('[data-session-empty]')).toBeVisible();const dialog=await bulk(page);await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await dialog.locator('[name=confirmed]').check();await dialog.getByRole('button',{name:'Minden más munkamenet megszüntetése',exact:true}).click();await expect(page.locator('[data-session-danger]').getByRole('button',{name:'Kijelentkezés minden más eszközről',exact:true})).toBeDisabled();
});

test('the fourth tab, cards, confirmation and enlarged text fit seven widths with both sidebar states',async({page})=>{
 test.setTimeout(120000);const user=create();await login(page,user);seed('long',user);const errors=[];page.on('pageerror',error=>errors.push(error.message));
 for(const width of [320,375,768,1024,1280,1440,1920])for(const collapsed of [false,true]){
  await page.setViewportSize({width,height:1000});await page.evaluate(v=>localStorage.setItem('inventory.sidebar.collapsed',String(v)),collapsed);await page.goto('/profile/munkamenetek');
  const nav=page.getByRole('navigation',{name:'Profilnézetek',exact:true});await openModuleLink(nav,'Munkamenetek és eszközök');await page.keyboard.press('Escape');
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
  const dialog=await bulk(page);await expect(dialog).toBeVisible();expect(await dialog.evaluate(el=>el.getBoundingClientRect().width<=innerWidth)).toBe(true);await page.keyboard.press('Escape');await expect(dialog).toBeHidden();
 }
 for(const scale of [1.25,1.5,2]){await page.setViewportSize({width:375,height:1100});await page.goto('/profile/munkamenetek');await page.evaluate(s=>document.documentElement.style.fontSize=16*s+'px',scale);expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);}
 expect(errors).toEqual([]);
});

test('a committed operation with a lost response stays uncertain until explicit state refresh and is not resubmitted',async({page})=>{
 const user=create();await login(page,user);seed('others',user,1);await page.goto('/profile/munkamenetek');let submissions=0;
 await page.route('**/profile/munkamenetek/*/megszuntetes',async route=>{submissions++;await route.fetch();await route.abort();});
 await page.locator('[data-other-session]').getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();const dialog=page.getByRole('dialog',{name:'Munkamenet megszüntetése',exact:true});await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await dialog.getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();await expect(dialog.getByRole('alert')).toContainText('A kérés eredménye nem állapítható meg');
 await expect(page.locator('[data-other-sessions]')).toHaveText('1');expect(submissions).toBe(1);await expect(dialog.getByRole('button',{name:'Munkamenet megszüntetése',exact:true})).toBeDisabled();await dialog.getByRole('link',{name:'Állapot ellenőrzése',exact:true}).click();await expect(page.locator('[data-other-sessions]')).toHaveText('0');expect(submissions).toBe(1);
});

test('a delayed response after leaving the page cannot navigate the user back or repeat the request',async({page})=>{
 const user=create();await login(page,user);seed('others',user,1);await page.goto('/profile/munkamenetek');let release,started;const waiting=new Promise(r=>release=r),entered=new Promise(r=>started=r);
 await page.route('**/profile/munkamenetek/*/megszuntetes',async route=>{started();await waiting;await route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({redirect:'/profile/munkamenetek'})}).catch(()=>{});});
 await page.locator('[data-other-session]').getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();await page.getByRole('dialog',{name:'Munkamenet megszüntetése',exact:true}).getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('dialog',{name:'Munkamenet megszüntetése',exact:true}).getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();await entered;await page.goto('/profile/jelszo');release();await page.waitForTimeout(150);await expect(page).toHaveURL(/profile\/jelszo$/);
});
