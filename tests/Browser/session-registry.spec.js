import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
const raw=(file,...args)=>execFileSync('php',['tests/Browser/'+file+'.php',...args.map(String)],{encoding:'utf8'}).trim();
const create=()=>JSON.parse(raw('mfa-fixture','create','admin'));
const list=user=>JSON.parse(raw('session-registry-fixture','list',user.id));
const change=(action,user,id)=>raw('session-registry-fixture',action,user.id,...(id?[id]:[]));
const baseTime=Date.parse('2026-12-17T12:00:00Z')/1000;
async function login(page,user,pending=false){
 await page.context().addCookies([{name:'inventory_browser_test_time',value:'2026-12-17T12:00:00Z',url:test.info().project.use.baseURL}]);
 await page.goto('/login');await expect(page.locator('[name=remember]')).toHaveCount(0);
 await page.getByLabel('E-mail-cím',{exact:true}).fill(user.email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');
 await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(pending?/mfa\/ellenorzes$/:/dashboard/);
}
test.use({trace:'off',screenshot:'off',video:'off'});

test('selective revocation blocks stale writes JSON PDF and every tab while another browser remains valid',async({browser})=>{
 const user=create(),a=await browser.newContext(),b=await browser.newContext();
 try{
  const first=await a.newPage(),second=await b.newPage();await login(first,user);const own=list(user)[0].id;
  await login(second,user);const target=list(user).find(row=>row.id!==own).id;const tab=await b.newPage();await tab.goto('/profile');
  const token=await second.locator('meta[name=csrf-token]').getAttribute('content');const oldState=await b.storageState();
  const before=JSON.parse(change('counts',user));change('revoke',user,target);
  const issue=await second.request.post('/movements',{form:{_token:token,type:'out',product_id:'1',warehouse_id:'1',quantity:'1'},headers:{Accept:'application/json'},maxRedirects:0});
  expect(issue.status()).toBe(401);expect(JSON.parse(change('counts',user))).toEqual(before);
  expect((await tab.request.get('/read-access',{headers:{Accept:'application/json'},maxRedirects:0})).status()).toBe(401);
  const pdf=await second.request.get('/export-inventory',{headers:{Accept:'application/pdf'},maxRedirects:0});expect(pdf.status()).toBe(302);expect(pdf.headers()['content-type']??'').not.toContain('application/pdf');
  await first.goto('/profile');await expect(first).toHaveURL(/profile$/);
  const replay=await browser.newContext({storageState:oldState});try{const p=await replay.newPage();await p.goto('/profile');await expect(p).toHaveURL(/login$/);}finally{await replay.close();}
  await Promise.all([second.reload(),tab.reload()]);await expect(second).toHaveURL(/login$/);await expect(tab).toHaveURL(/login$/);
 }finally{await a.close();await b.close();}
});

test('password change keeps the current public identity and revokes another browser and the old cookie',async({browser})=>{
 const user=create(),a=await browser.newContext(),b=await browser.newContext();
 try{
  const first=await a.newPage(),second=await b.newPage();await login(first,user);const own=list(user)[0].id;await login(second,user);const oldState=await a.storageState();
  await first.goto('/profile/jelszo');await first.locator('#update_password_current_password').fill('browser-test-password');
  await first.locator('#update_password_password').fill('egy új egyedi böngészős jelmondat');await first.locator('#update_password_password_confirmation').fill('egy új egyedi böngészős jelmondat');
  await first.getByRole('button',{name:'Jelszó módosítása',exact:true}).click();await first.goto('/profile');await expect(first).toHaveURL(/profile$/);
  const rows=list(user);expect(rows.length).toBe(2);expect(rows.find(row=>row.id===own).revoked_at===null).toBe(true);
  expect((await second.request.get('/read-access',{headers:{Accept:'application/json'}})).status()).toBe(401);
  const replay=await browser.newContext({storageState:oldState});try{const p=await replay.newPage();await p.goto('/profile');await expect(p).toHaveURL(/login$/);}finally{await replay.close();}
 }finally{await a.close();await b.close();}
});

test('MFA activation renews the current binding without a duplicate active session and revokes the other browser',async({browser})=>{
 const user=create(),a=await browser.newContext(),b=await browser.newContext();
 try{
  const first=await a.newPage(),second=await b.newPage();await login(first,user);const own=list(user)[0].id;await login(second,user);
  await first.goto('/mfa/beallitas');await first.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await first.getByRole('button',{name:'Beállítás indítása',exact:true}).click();
  await expect(first.locator('[data-mfa-qr] svg')).toBeVisible();await first.getByText('Nem tudod beolvasni a QR-kódot?',{exact:true}).click();
  const secret=await first.locator('[data-mfa-secret]').inputValue();
  const code=execFileSync('php',['tests/Browser/mfa-fixture.php','provision-code',String(baseTime)],{input:secret,encoding:'utf8'}).trim();
  await first.locator('#setup-code').evaluate((el,value)=>{el.value=value;el.dispatchEvent(new Event('input',{bubbles:true}));},code);
  await first.getByRole('button',{name:'Aktiválás és helyreállítási kódok',exact:true}).click();await expect(first.locator('[data-recovery-code]')).toHaveCount(10);
  await first.goto('/profile/ketlepcsos-hitelesites');await expect(first.locator('[data-mfa-state]')).toHaveText('Aktív');
  const rows=list(user);expect(rows.length).toBe(2);expect(rows.find(row=>row.id===own).state).toBe('authenticated');
  expect(rows.filter(row=>row.revoked_at===null).length).toBe(1);
  expect((await second.request.get('/read-access',{headers:{Accept:'application/json'}})).status()).toBe(401);
 }finally{await a.close();await b.close();}
});

test('logout and all-session revocation cannot be reversed by another tab or stored browser state',async({browser})=>{
 const user=create(),a=await browser.newContext(),b=await browser.newContext();
 try{
  const first=await a.newPage(),second=await b.newPage();await login(first,user);await login(second,user);const oldState=await a.storageState();
  await first.locator('[data-account-menu]>summary').click();await first.getByRole('button',{name:'Kijelentkezés',exact:true}).click();await expect(first).toHaveURL(/login$/);
  await second.goto('/profile');await expect(second).toHaveURL(/profile$/);
  const replay=await browser.newContext({storageState:oldState});try{const p=await replay.newPage();await p.goto('/profile');await expect(p).toHaveURL(/login$/);}finally{await replay.close();}
  change('all',user);expect((await second.request.get('/read-access',{headers:{Accept:'application/json'}})).status()).toBe(401);
  await second.reload();await expect(second).toHaveURL(/login$/);expect(list(user).every(row=>row.revoked_at!==null)).toBe(true);
 }finally{await a.close();await b.close();}
});

test('a structurally valid legacy remember cookie cannot authenticate or create a registry admission',async({browser})=>{
 const user=create();const legacy=JSON.parse(raw('session-registry-fixture','legacy-cookie',user.id));const context=await browser.newContext();
 try{
  await context.addCookies([{...legacy,url:test.info().project.use.baseURL}]);const page=await context.newPage();await page.goto('/profile');await expect(page).toHaveURL(/login$/);
  expect((await page.request.get('/read-access',{headers:{Accept:'application/json'}})).status()).toBe(401);expect(list(user).length).toBe(0);
 }finally{await context.close();}
});

for(const exit of ['cancel','logout'])test(`pending MFA ${exit} closes its registry identity and rejects the old browser state`,async({browser})=>{
 const user=JSON.parse(raw('mfa-fixture','create','worker','active')),context=await browser.newContext();
 try{
  const page=await context.newPage();await login(page,user,true);const before=list(user);expect(before).toHaveLength(1);expect(before[0].state).toBe('mfa_pending');
  const oldState=await context.storageState();
  if(exit==='cancel')await page.getByRole('button',{name:'Bejelentkezés megszakítása',exact:true}).click();
  else{const token=await page.locator('input[name=_token]').first().inputValue();await page.request.post('/logout',{form:{_token:token}});await page.goto('/login');}
  await expect(page).toHaveURL(/login$/);expect(list(user).find(row=>row.id===before[0].id).state).toBe('logged_out');
  const replay=await browser.newContext({storageState:oldState});try{const p=await replay.newPage();await p.goto('/mfa/ellenorzes');await expect(p).toHaveURL(/login$/);}finally{await replay.close();}
  expect((await page.request.get('/read-access',{headers:{Accept:'application/json'}})).status()).toBe(401);
 }finally{await context.close();}
});

test('revoked pending MFA rejects a valid factor but a fresh password login can complete under one new identity',async({browser})=>{
 const user=JSON.parse(raw('mfa-fixture','create','worker','active')),context=await browser.newContext();
 const confirm=async page=>{
  const code=raw('mfa-fixture','code',user.id,baseTime);
  await page.locator('#mfa-code').evaluate((el,value)=>{el.value=value;el.dispatchEvent(new Event('input',{bubbles:true}));},code);
  await page.getByRole('button',{name:'Megerősítés',exact:true}).click();
 };
 try{
  const page=await context.newPage();await login(page,user,true);const original=list(user)[0].id;
  change('revoke',user,original);await confirm(page);await expect(page).toHaveURL(/login$/);
  expect(list(user).filter(row=>row.state==='authenticated')).toHaveLength(0);
  await login(page,user,true);const pending=list(user).find(row=>row.revoked_at===null);expect(pending.id).not.toBe(original);expect(pending.state).toBe('mfa_pending');
  await confirm(page);await expect(page).toHaveURL(/dashboard/);
  const rows=list(user);expect(rows).toHaveLength(2);expect(rows.find(row=>row.id===pending.id).state).toBe('authenticated');
  expect(rows.filter(row=>row.revoked_at===null)).toHaveLength(1);
 }finally{await context.close();}
});

test('cancelling authenticated enrollment preserves the current public identity and rejects the previous browser cookie',async({browser})=>{
 const user=create(),context=await browser.newContext();
 try{
  const page=await context.newPage();await login(page,user);const own=list(user)[0].id;
  await page.goto('/mfa/beallitas');await page.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');
  await page.getByRole('button',{name:'Beállítás indítása',exact:true}).click();await expect(page.locator('[data-mfa-qr] svg')).toBeVisible();
  const oldState=await context.storageState();
  await page.getByRole('button',{name:'Beállítás megszakítása',exact:true}).click();await expect(page).toHaveURL(/profile\/ketlepcsos-hitelesites$/);
  await page.goto('/profile');await expect(page).toHaveURL(/profile$/);expect(list(user)).toHaveLength(1);expect(list(user)[0].id).toBe(own);
  expect(JSON.parse(raw('mfa-fixture','inspect',user.id)).active).toBe(false);
  const replay=await browser.newContext({storageState:oldState});try{const old=await replay.newPage();await old.goto('/profile');await expect(old).toHaveURL(/login$/);}finally{await replay.close();}
  expect((await page.request.get('/read-access',{headers:{Accept:'application/json'}})).status()).toBe(200);
 }finally{await context.close();}
});
