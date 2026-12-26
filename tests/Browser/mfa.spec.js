import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {createServer} from 'node:net';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
const raw=(...args)=>execFileSync('php',['tests/Browser/mfa-fixture.php',...args.map(String)],{encoding:'utf8'}).trim();
const fixture=(...args)=>JSON.parse(raw(...args));
const baseTime=Date.parse('2026-12-17T12:00:00Z')/1000;
const currentCode=(user,time=baseTime)=>raw('code',user.id,time);
async function clock(page,time=baseTime){await page.context().addCookies([{name:'inventory_browser_test_time',value:new Date(time*1000).toISOString().replace('.000Z','Z'),url:test.info().project.use.baseURL??'http://127.0.0.1:'+Number(process.env.INVENTORY_BROWSER_PORT??8019)}]);}
async function login(page,user,remember=false){await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(user.email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');if(remember){await expect(page.locator('[name=remember]')).toHaveCount(0);await page.locator('form').evaluate(form=>{const input=document.createElement('input');input.type='hidden';input.name='remember';input.value='1';form.append(input);});}await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).not.toHaveURL(/\/login$/);await page.waitForLoadState('domcontentloaded');}
async function logout(page){await page.locator('[data-account-menu]>summary').click();await page.getByRole('button',{name:'Kijelentkezés',exact:true}).click();await expect(page).toHaveURL(/\/login$/);}
async function enterSecret(locator,value){await expect(locator).toBeVisible();await locator.evaluate((el,text)=>{el.value=text;el.dispatchEvent(new Event('input',{bubbles:true}));},value);}
async function enroll(page,user,time=baseTime){
 await page.goto('/mfa/beallitas');await page.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Beállítás indítása',exact:true}).click();
 await expect(page.locator('[data-mfa-qr] svg')).toBeVisible();
 await page.getByText('Nem tudod beolvasni a QR-kódot?',{exact:true}).click();const secret=await page.locator('[data-mfa-secret]').inputValue();
 const code=execFileSync('php',['tests/Browser/mfa-fixture.php','provision-code',String(time)],{input:secret,encoding:'utf8'}).trim();
 await enterSecret(page.locator('#setup-code'),code);await page.getByRole('button',{name:'Aktiválás és helyreállítási kódok',exact:true}).click();
 await expect(page.getByRole('heading',{name:'Helyreállítási kódok mentése',exact:true})).toBeVisible();
 const codes=await page.locator('[data-recovery-code]').allTextContents();expect(codes.length).toBe(10);expect(codes.every(code=>/^[a-f0-9]{8}(-[a-f0-9]{8}){3}$/.test(code))).toBe(true);
 return codes;
}
test.use({trace:'off',screenshot:'off',video:'off'});
test.afterEach(async({page})=>{raw('policy','');raw('rate-cache','off');await page.goto('about:blank').catch(()=>{});});

const securityPath='/profile/ketlepcsos-hitelesites';
async function safeGeometry(page){return page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth);}

test('profile pages have real routes, preserve history and fit seven widths with both sidebar states',async({page})=>{
 test.setTimeout(120000);const user=fixture('create','worker');await clock(page);await login(page,user);
 const errors=[];page.on('pageerror',error=>errors.push(error.message));
 const pages=[['/profile','Személyes adatok'],['/profile/jelszo','Jelszó módosítása'],[securityPath,'Kétlépcsős hitelesítés']];
 for(const width of [1920,1440,1280,1024,768,390,320]){
  await page.setViewportSize({width,height:900});
  for(const collapsed of [false,true]){
   await page.evaluate(value=>localStorage.setItem('inventory.sidebar.collapsed',String(value)),collapsed);
   for(const [path,title]of pages){
    await page.goto(path);await expect(page.locator('h1')).toHaveText(title);await expect(page.locator('[data-module-navigation]')).toBeVisible();
    expect(await safeGeometry(page)).toBe(true);
    expect(await page.locator('[data-app-topbar]').evaluate(el=>el.getBoundingClientRect().height<=65)).toBe(true);
    await expect(page.locator('form[action$="/password"]')).toHaveCount(path==='/profile/jelszo'?1:0);
    await expect(page.locator('form[action$="/profile"]')).toHaveCount(path==='/profile'?1:0);
   }
  }
 }
 await page.setViewportSize({width:1920,height:1000});await page.goto('/profile');
 await page.getByRole('navigation',{name:'Profilnézetek'}).getByRole('link',{name:'Jelszó módosítása',exact:true}).click();
 await expect(page).toHaveURL(/profile\/jelszo$/);await page.goBack();await expect(page).toHaveURL(/profile$/);await page.goForward();await page.reload();await expect(page.locator('h1')).toHaveText('Jelszó módosítása');
 await page.setViewportSize({width:320,height:800});await page.goto(securityPath);
 await page.locator('[data-module-more]').click();await expect(page.getByRole('dialog',{name:'További modulnézetek'})).toBeVisible();
 await page.getByRole('dialog',{name:'További modulnézetek'}).getByRole('link',{name:'Személyes adatok',exact:true}).click();await expect(page).toHaveURL(/profile$/);
 for(const width of [1280,320]){
  await page.setViewportSize({width,height:900});
  for(const [path]of pages){
   await page.goto(path);await page.evaluate(()=>document.documentElement.style.fontSize='20px');
   await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
   expect(await safeGeometry(page),'enlarged text '+width+' '+path).toBe(true);
   expect(await page.locator('[data-app-topbar]').evaluate(top=>{const left=top.querySelector('[data-module-slot]').getBoundingClientRect(),right=top.querySelector('[data-topbar-controls]').getBoundingClientRect();return left.right<=right.left+1;})).toBe(true);
  }
 }
 expect(errors).toEqual([]);
});

test('security modals restore focus, clear secrets and keep validation in the active operation',async({page})=>{
 const user=fixture('create','worker');await clock(page);await login(page,user);await enroll(page,user);await clock(page,baseTime+31);await page.goto(securityPath);
 const open=page.getByRole('button',{name:'Új helyreállítási kódok készítése',exact:true});await open.click();
 let dialog=page.locator('dialog[open]');await expect(dialog).toHaveCount(1);await expect(dialog.getByLabel('Jelenlegi jelszó',{exact:true})).toBeFocused();
 await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('wrong-password');await dialog.getByRole('button',{name:/Jelszó megjelenítése/}).click();await enterSecret(dialog.locator('[data-mfa-code]'),'000000');await dialog.getByRole('checkbox',{name:/Megértettem/}).check();
 await dialog.getByRole('button',{name:'Új kódok készítése',exact:true}).click();await expect(dialog.getByRole('alert')).toContainText('A jelenlegi jelszó hibás.');
 expect(await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).inputValue()==='').toBe(true);
 await expect(dialog.getByLabel('Jelenlegi jelszó',{exact:true})).toHaveAttribute('type','password');
 expect(await dialog.locator('[data-mfa-code]').inputValue()==='').toBe(true);
 await dialog.getByRole('button',{name:'Mégse',exact:true}).click();await expect(open).toBeFocused();
 await open.click();await expect(dialog.getByRole('checkbox',{name:/Megértettem/})).not.toBeChecked();await page.keyboard.press('Escape');await expect(open).toBeFocused();
 raw('codes-left',user.id,3);await page.reload();await expect(page.locator('[data-remaining-codes]')).toHaveText('3');await expect(page.getByText(/Kevés helyreállítási kód maradt/)).toBeVisible();
 raw('codes-left',user.id,0);await page.reload();await expect(page.getByText(/Nincs megmaradt helyreállítási kód/)).toBeVisible();
});

test('uncertain network result is never automatically resubmitted and leaves MFA unchanged',async({page})=>{
 const user=fixture('create','worker');await clock(page);await login(page,user);await enroll(page,user);await clock(page,baseTime+31);await page.goto(securityPath);
 let requests=0;await page.route('**/mfa/muvelet/disable',route=>{requests++;return route.abort('connectionreset');});
 await page.getByRole('button',{name:'Kétlépcsős hitelesítés kikapcsolása',exact:true}).click();const dialog=page.locator('dialog[open]');
 await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await enterSecret(dialog.locator('[data-mfa-code]'),currentCode(user,baseTime+31));await dialog.getByRole('checkbox',{name:/Megértettem/}).check();
 await dialog.getByRole('button',{name:'Kikapcsolás megerősítése',exact:true}).click();await expect(dialog.getByRole('alert')).toContainText('A kérés eredménye nem állapítható meg.');
 await expect(dialog.getByRole('button',{name:'Kikapcsolás megerősítése',exact:true})).toBeDisabled();expect(requests).toBe(1);expect(fixture('inspect',user.id).active).toBe(true);
 expect(await dialog.locator('[data-mfa-code]').inputValue()==='').toBe(true);await expect(dialog.getByRole('link',{name:'Állapot ellenőrzése',exact:true})).toBeVisible();
});

test('leading zero and full paste remain intact, while mode changes clear values and do not reset rate limits',async({page})=>{
 raw('rate-cache','on');
 const user=fixture('create','worker','active');const time=Number(raw('zero-time',user.id,baseTime));await clock(page,time);await login(page,user);
 const code=currentCode(user,time);expect(code.length===6&&code.startsWith('0')).toBe(true);
 await enterSecret(page.locator('#mfa-code'),'0123456');expect((await page.locator('#mfa-code').inputValue()).length).toBe(7);expect(await page.locator('#mfa-code').evaluate(el=>el.checkValidity())).toBe(false);
 await enterSecret(page.locator('#mfa-code'),code);expect((await page.locator('#mfa-code').inputValue())===code).toBe(true);
 await page.getByRole('button',{name:'Nem férek hozzá a hitelesítő alkalmazásomhoz',exact:true}).click();expect(await page.locator('#mfa-code').inputValue()==='').toBe(true);
 await enterSecret(page.locator('#mfa-recovery'),'11111111-11111111-11111111-11111111');await page.getByRole('button',{name:'Vissza a hitelesítő alkalmazáshoz',exact:true}).click();expect(await page.locator('#mfa-recovery').inputValue()==='').toBe(true);
 await enterSecret(page.locator('#mfa-code'),code);await page.getByRole('button',{name:'Megerősítés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);
 await page.goto('/profile');await logout(page);await login(page,user);
 for(let i=0;i<5;i++){
  if(i===2){await page.getByRole('button',{name:'Nem férek hozzá a hitelesítő alkalmazásomhoz',exact:true}).click();await page.reload();}
  const token=await page.locator('meta[name=csrf-token]').getAttribute('content');const response=await page.request.post('/mfa/ellenorzes',{form:{code:'invalid',recovery:'0'},headers:{Accept:'application/json','X-CSRF-TOKEN':token}});expect(response.status()).toBe(i===4?429:422);
 }
});

test('enrollment countdown survives reload, expires without extending the server flow and offers restart',async({page})=>{
 const user=fixture('create','worker');await clock(page);await login(page,user);await page.goto('/mfa/beallitas');await page.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Beállítás indítása',exact:true}).click();
 await expect(page.locator('[data-mfa-qr] svg')).toBeVisible();await page.clock.install();await clock(page,baseTime+120);await page.reload();await expect(page.locator('[data-mfa-countdown] strong')).toHaveText(/^[23]:[0-5][0-9]$/);
 await page.clock.runFor(181000);await expect(page.getByText('A folyamat lejárt. Kezdd újra az ellenőrzést vagy a beállítást.',{exact:true})).toBeVisible();
 await expect(page.getByRole('button',{name:'Aktiválás és helyreállítási kódok',exact:true})).toBeHidden();expect(fixture('inspect',user.id).active).toBe(false);
 await clock(page,baseTime+301);await page.getByRole('link',{name:'Biztonságos újrakezdés',exact:true}).click();await expect(page.locator('[data-mfa-qr]')).toHaveCount(0);await expect(page.getByRole('button',{name:'Beállítás indítása',exact:true})).toBeVisible();
});

test('isolated visual review covers profile pages, all setup stages, codes, modal errors and both login modes',async({page})=>{
 test.setTimeout(120000);const output=resolve('storage/framework/testing/9e31/visual');
 const shot=async name=>{
  const viewport=page.viewportSize();
  for(const width of [1920,1440,1280,1024,768,390,320]){
   await page.setViewportSize({width,height:900});await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
   expect(await safeGeometry(page),name+' '+width).toBe(true);
   expect(await page.locator('[data-recovery-code]').evaluateAll(nodes=>nodes.every(node=>!node.getClientRects().length||node.scrollWidth<=node.clientWidth)),name+' code width '+width).toBe(true);
   expect(await page.locator('dialog[open]').evaluateAll(nodes=>nodes.every(node=>{const box=node.getBoundingClientRect();return box.top>=0&&box.bottom<=innerHeight+1;})),name+' modal height '+width).toBe(true);
  }
  await page.setViewportSize(viewport);await page.evaluate(()=>scrollTo(0,0));
  if(process.env.INVENTORY_MFA_VISUAL==='1'){
   mkdirSync(output,{recursive:true});
   await page.screenshot({path:resolve(output,name+'.png'),fullPage:true,mask:[page.locator('[data-mfa-qr], [data-mfa-secret], [data-recovery-code], [data-mfa-code], [data-mfa-recovery], [data-password-field] input')],maskColor:'#e5e7eb'});
  }
 };
 const user=fixture('create','worker');await page.setViewportSize({width:1440,height:1000});await clock(page);await login(page,user);
 await page.goto('/profile');await shot('01-personal');await page.goto('/profile/jelszo');await shot('02-password');await page.goto(securityPath);await shot('03-inactive');
 await page.goto('/mfa/beallitas');await shot('04-identification');await page.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Beállítás indítása',exact:true}).click();await expect(page.locator('[data-mfa-qr] svg')).toBeVisible();await shot('05-qr');
 await page.getByText('Nem tudod beolvasni a QR-kódot?',{exact:true}).click();await shot('06-manual');const secret=await page.locator('[data-mfa-secret]').inputValue();
 const code=execFileSync('php',['tests/Browser/mfa-fixture.php','provision-code',String(baseTime)],{input:secret,encoding:'utf8'}).trim();await enterSecret(page.locator('#setup-code'),code);await page.getByRole('button',{name:'Aktiválás és helyreállítási kódok',exact:true}).click();await expect(page.locator('[data-recovery-code]')).toHaveCount(10);await shot('07-codes');
 await page.getByRole('link',{name:'Elmentettem a kódokat, tovább a profilhoz',exact:true}).click();await expect(page).toHaveURL(/profile\/ketlepcsos-hitelesites$/);await shot('08-active');
 await page.getByRole('button',{name:'Új helyreállítási kódok készítése',exact:true}).click();await shot('09-regenerate');await page.keyboard.press('Escape');
 await page.getByRole('button',{name:'Kétlépcsős hitelesítés kikapcsolása',exact:true}).click();await shot('10-disable');await page.keyboard.press('Escape');
 await page.setViewportSize({width:320,height:800});await page.goto(securityPath);await shot('11-mobile-profile');await page.locator('[data-module-more]').click();await shot('12-mobile-navigation');await page.keyboard.press('Escape');
 await page.getByRole('button',{name:'Új helyreállítási kódok készítése',exact:true}).click();const dialog=page.locator('dialog[open]');await shot('13-mobile-modal');
 await dialog.getByLabel('Jelenlegi jelszó',{exact:true}).fill('wrong');await enterSecret(dialog.locator('[data-mfa-code]'),'000000');await dialog.getByRole('checkbox',{name:/Megértettem/}).check();await dialog.getByRole('button',{name:'Új kódok készítése',exact:true}).click();await expect(dialog.getByRole('alert')).toContainText('A jelenlegi jelszó hibás.');await shot('14-modal-error');await page.keyboard.press('Escape');
 await logout(page);await login(page,user);await shot('15-login');await page.getByRole('button',{name:'Nem férek hozzá a hitelesítő alkalmazásomhoz',exact:true}).click();await shot('16-recovery-login');
 await page.getByRole('button',{name:'Bejelentkezés megszakítása',exact:true}).click();await expect(page).toHaveURL(/\/login$/);const required=fixture('create','manager');raw('policy','manager');await login(page,required);await shot('17-required');
});

test('one-time code list supports local HTTP copy, explicit download and cannot be recovered through history',async({page})=>{
 const user=fixture('create','worker');await clock(page);await login(page,user);const codes=await enroll(page,user);
 await page.evaluate(()=>{Object.defineProperty(window,'isSecureContext',{value:false,configurable:true});document.execCommand=command=>command==='copy';});
 await page.getByRole('button',{name:'Kódok másolása',exact:true}).click();await expect(page.locator('[data-mfa-code-list]').getByRole('status')).toContainText('A bizalmas adatot a vágólapra másoltuk.');
 const downloadPromise=page.waitForEvent('download');await page.getByRole('button',{name:'Mentés szövegfájlként',exact:true}).click();const download=await downloadPromise;
 expect(download.suggestedFilename()).toBe('keszletkezelo-helyreallitasi-kodok.txt');const stream=await download.createReadStream(),chunks=[];for await(const chunk of stream)chunks.push(chunk);
 expect(Buffer.concat(chunks).toString('utf8')===codes.join('\n')).toBe(true);await download.delete();
 await page.getByRole('link',{name:'Elmentettem a kódokat, tovább a profilhoz',exact:true}).click();await expect(page).toHaveURL(/profile\/ketlepcsos-hitelesites$/);await page.goBack().catch(()=>{});await page.waitForLoadState('networkidle');
 expect((await page.content()).includes(codes[0])).toBe(false);await page.goto(securityPath);expect((await page.content()).includes(codes[0])).toBe(false);
});

test('completed authenticator replacement rejects the previous app and accepts the newly paired app',async({page})=>{
 const user=fixture('create','worker','active');const candidates=[93,124,155].map(offset=>({time:baseTime+offset,code:currentCode(user,baseTime+offset)}));
 await clock(page);await login(page,user);await enterSecret(page.locator('#mfa-code'),currentCode(user));await page.getByRole('button',{name:'Megerősítés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);
 await clock(page,baseTime+31);await page.goto('/mfa/beallitas');await page.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await enterSecret(page.locator('#setup-factor-code'),currentCode(user,baseTime+31));await page.getByRole('button',{name:'Beállítás indítása',exact:true}).click();
 await page.getByText('Nem tudod beolvasni a QR-kódot?',{exact:true}).click();const secret=await page.locator('[data-mfa-secret]').inputValue();
 const activation=execFileSync('php',['tests/Browser/mfa-fixture.php','provision-code',String(baseTime+31)],{input:secret,encoding:'utf8'}).trim();await enterSecret(page.locator('#setup-code'),activation);await page.getByRole('button',{name:'Aktiválás és helyreállítási kódok',exact:true}).click();await expect(page.locator('[data-recovery-code]')).toHaveCount(10);
 const selected=candidates.find(candidate=>[-30,0,30].every(offset=>currentCode(user,candidate.time+offset)!==candidate.code));expect(Boolean(selected)).toBe(true);
 await page.getByRole('link',{name:'Elmentettem a kódokat, tovább a profilhoz',exact:true}).click();await expect(page).toHaveURL(/profile\/ketlepcsos-hitelesites$/);await logout(page);await clock(page,selected.time);await login(page,user);
 await enterSecret(page.locator('#mfa-code'),selected.code);await page.getByRole('button',{name:'Megerősítés',exact:true}).click();await expect(page.getByRole('alert')).toContainText('A kód hibás, lejárt vagy már felhasználtad.');
 await enterSecret(page.locator('#mfa-code'),currentCode(user,selected.time));await page.getByRole('button',{name:'Megerősítés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);
});

test('partial MFA state blocks password-only access and cannot be overwritten by enrollment',async({page})=>{
 const user=fixture('create','worker','active');raw('partial',user.id);await clock(page);await login(page,user);
 await page.goto('/mfa/beallitas');
 await expect(page.getByRole('alert')).toContainText('A fiók kétlépcsős hitelesítési adatai hiányosak.');
 await expect(page.locator('[data-mfa-qr]')).toHaveCount(0);
 await expect(page.getByRole('button',{name:'Beállítás indítása',exact:true})).toHaveCount(0);
 // Password validation created only a pending MFA identity, not an authenticated user.
 expect((await page.request.get('/read-access',{headers:{Accept:'application/json'},maxRedirects:0})).status()).toBe(401);
 expect(fixture('inspect',user.id).active).toBe(false);
});

test('valid encoded-colon email can enroll using a safe authenticator label',async({page})=>{
 const created=fixture('create','worker'),user=fixture('encoded-email',created.id);
 await clock(page);await login(page,user);await enroll(page,user);
 expect(fixture('inspect',user.id).active).toBe(true);
});

test('optional enrollment, one-time codes and TOTP login preserve intended filters without early remember rights',async({page})=>{
 const user=fixture('create','admin');await clock(page);await login(page,user);await expect(page).toHaveURL(/dashboard/);
 const codes=await enroll(page,user);const state=fixture('inspect',user.id);expect(state.active).toBe(true);expect(state.codes).toBe(10);
 await expect(page.locator('[data-mfa-code-source]')).toHaveAttribute('readonly','');
 await page.getByRole('link',{name:'Elmentettem a kódokat, tovább a profilhoz',exact:true}).click();
 expect((await page.content()).includes(codes[0])).toBe(false);await expect(page.getByRole('heading',{name:'Kétlépcsős hitelesítés',exact:true})).toBeVisible();
 await logout(page);
 await page.goto('/products?search=ALPHA&per_page=50');await login(page,user,true);await expect(page).toHaveURL(/mfa\/ellenorzes$/);
 expect((await page.context().cookies()).some(c=>c.name.startsWith('remember_web_'))).toBe(false);
 expect((await page.request.get('/read-access',{headers:{Accept:'application/json'},maxRedirects:0})).status()).toBe(401);
 await clock(page,baseTime+31);await enterSecret(page.locator('#mfa-code'),currentCode(user,baseTime+31));await page.getByRole('button',{name:'Megerősítés',exact:true}).click();
 await expect(page).toHaveURL(url=>url.pathname==='/products'&&url.searchParams.get('search')==='ALPHA'&&url.searchParams.get('per_page')==='50');
 expect((await page.context().cookies()).some(c=>c.name.startsWith('remember_web_'))).toBe(false);
});

test('mobile challenge supports keyboard, recovery codes, replay rejection and cancel',async({page})=>{
 const user=fixture('create','worker');await page.setViewportSize({width:390,height:844});await clock(page);await login(page,user);const codes=await enroll(page,user);
 await page.goto('/profile');await logout(page);await login(page,user);
 await expect(page.locator('#mfa-code')).toHaveAttribute('type','text');await expect(page.locator('#mfa-code')).toHaveAttribute('inputmode','numeric');
 await page.getByRole('button',{name:'Nem férek hozzá a hitelesítő alkalmazásomhoz',exact:true}).click();await expect(page.locator('#mfa-recovery')).toBeFocused();
 await enterSecret(page.locator('#mfa-recovery'),codes[0]);await page.getByRole('button',{name:'Megerősítés',exact:true}).focus();await page.keyboard.press('Enter');await expect(page).toHaveURL(/dashboard/);
 await page.goto('/profile/ketlepcsos-hitelesites');await expect(page.getByRole('meter')).toHaveAttribute('aria-valuenow','9');await expect(page.locator('[data-code-stock] [data-filled=true]')).toHaveCount(9);
 await page.goto('/profile');await logout(page);await login(page,user);
 await page.getByRole('button',{name:'Nem férek hozzá a hitelesítő alkalmazásomhoz',exact:true}).click();await enterSecret(page.locator('#mfa-recovery'),codes[0]);await page.getByRole('button',{name:'Megerősítés',exact:true}).click();
 await expect(page.getByText('A kód hibás, lejárt vagy már felhasználtad. Próbálj új kódot.',{exact:true})).toBeVisible();await expect(page.locator('#mfa-code')).toHaveAttribute('aria-invalid','true');await expect(page.getByRole('alert')).toContainText('A kód hibás');
 expect(await page.locator('#mfa-recovery').inputValue()).toBe('');expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
 await page.getByRole('button',{name:'Bejelentkezés megszakítása',exact:true}).click();await expect(page).toHaveURL(/login$/);
 expect(fixture('inspect',user.id).codes).toBe(9);
});

test('required policy enrolls without business access and cannot be disabled',async({page})=>{
 const user=fixture('create','manager');raw('policy','manager');await clock(page);await login(page,user);await expect(page).toHaveURL(/mfa\/beallitas$/);
 expect((await page.request.get('/export-inventory',{headers:{Accept:'application/json'},maxRedirects:0})).status()).toBe(401);
 await enroll(page,user);await page.goto('/profile/ketlepcsos-hitelesites');await expect(page.getByText('A szerepkörödhöz kötelező a kétlépcsős hitelesítés, ezért nem kapcsolható ki. Hitelesítőcserét kezdeményezhetsz.',{exact:true})).toBeVisible();
 await expect(page.getByRole('button',{name:'Kétlépcsős hitelesítés kikapcsolása',exact:true})).toHaveCount(0);
});

test('remember cookie alone cannot bypass password and MFA; expired and revoked pending states fail closed',async({page,browser})=>{
 const user=fixture('create','admin','active');await clock(page);await login(page,user,true);await enterSecret(page.locator('#mfa-code'),currentCode(user));await page.getByRole('button',{name:'Megerősítés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);
 const legacy=JSON.parse(execFileSync('php',['tests/Browser/session-registry-fixture.php','legacy-cookie',String(user.id)],{encoding:'utf8'}));
 const other=await browser.newContext();try{
  await other.addCookies([{...legacy,url:test.info().project.use.baseURL}]);const p=await other.newPage();await p.goto('/products');await expect(p).toHaveURL(/login$/);await p.close();
 }finally{await other.close();}
 await page.goto('/profile');await logout(page);await login(page,user);
 raw('revoke',user.id);const r=await page.request.post('/mfa/ellenorzes',{form:{code:currentCode(user)},headers:{'X-CSRF-TOKEN':await page.locator('meta[name=csrf-token]').getAttribute('content')}});expect(r.status()).toBe(200); // Redirect ends at safe login/challenge, never business.
 await page.goto('/mfa/ellenorzes');await expect(page).toHaveURL(/login$/);
 await login(page,user);await clock(page,baseTime+301);await page.goto('/mfa/ellenorzes');await expect(page).toHaveURL(/login$/);
});

test('replacement retains old factor until confirmation and regenerated codes revoke the old set',async({page})=>{
 const user=fixture('create','admin');await clock(page);await login(page,user);const old=await enroll(page,user);
 await page.goto('/profile/ketlepcsos-hitelesites');const before=fixture('inspect',user.id);await clock(page,baseTime+31);
 await page.getByRole('link',{name:'Hitelesítő alkalmazás cseréje',exact:true}).click();await page.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await enterSecret(page.locator('#setup-factor-code'),currentCode(user,baseTime+31));await page.getByRole('button',{name:'Beállítás indítása',exact:true}).click();
 await expect(page.locator('[data-mfa-qr] svg')).toBeVisible();expect(fixture('inspect',user.id).version).toBe(before.version);
 await page.getByRole('button',{name:'Beállítás megszakítása',exact:true}).click();await expect(page).toHaveURL(/profile\/ketlepcsos-hitelesites$/);expect(fixture('inspect',user.id).active).toBe(true);
 await clock(page,baseTime+62);await page.getByRole('button',{name:'Új helyreállítási kódok készítése',exact:true}).click();
 const form=page.locator('form[action$="/muvelet/codes"]');await form.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await enterSecret(form.locator('[data-mfa-code]'),currentCode(user,baseTime+62));await form.getByRole('checkbox',{name:/Megértettem/}).check();await form.getByRole('button',{name:'Új kódok készítése',exact:true}).click();
 await expect(page.locator('dialog[open] [data-recovery-code]')).toHaveCount(10);expect((await page.locator('dialog[open] [data-recovery-code]').allTextContents()).includes(old[0])).toBe(false);
 expect(fixture('inspect',user.id).version).toBeGreaterThan(before.version);
 const stockHtml=await (await page.request.get('/profile/ketlepcsos-hitelesites')).text();expect(stockHtml.includes('aria-valuenow="10"')).toBe(true);
 await page.locator('dialog[open]').getByRole('button',{name:'Bezárás',exact:true}).click();await expect(page.getByRole('meter')).toHaveAttribute('aria-valuenow','10');await expect(page.locator('[data-code-stock] [data-filled=true]')).toHaveCount(10);
});

test('MFA security notification uses isolated SMTP HTML and plain text without recovery material',async({page})=>{
 const messages=[];
 const sink=createServer(socket=>{
  let pending='',data=false,lines=[];socket.write('220 isolated.test ESMTP\r\n');
  socket.on('data',chunk=>{pending+=chunk.toString();while(pending.includes('\r\n')){
   const end=pending.indexOf('\r\n'),line=pending.slice(0,end);pending=pending.slice(end+2);
   if(data){if(line==='.'){messages.push(lines.join('\r\n').replace(/=\r?\n/g,'').replace(/(?:=[0-9A-F]{2})+/gi,bytes=>Buffer.from(bytes.replaceAll('=',''),'hex').toString('utf8')));lines=[];data=false;socket.write('250 accepted\r\n');}else lines.push(line.replace(/^\.\./,'.'));}
   else if(/^(EHLO|HELO)/i.test(line))socket.write('250 isolated.test\r\n');
   else if(/^DATA/i.test(line)){data=true;socket.write('354 send data\r\n');}
   else if(/^QUIT/i.test(line))socket.end('221 bye\r\n');else socket.write('250 ok\r\n');
  }});
 });
 await new Promise(resolve=>sink.listen(0,'127.0.0.1',resolve));
 execFileSync('php',['tests/Browser/account-security-fixture.php','smtp',String(sink.address().port)]);
 try{
  const user=fixture('create','worker');await clock(page);await login(page,user);const codes=await enroll(page,user);
  expect(messages.length).toBe(1);const mail=messages[0];
  expect(mail.includes('text/plain')&&mail.includes('text/html')).toBe(true);
  expect(mail.includes('Kétlépcsős hitelesítés bekapcsolva')).toBe(true);
  expect(codes.some(code=>mail.includes(code))).toBe(false);expect(mail.includes('otpauth://')).toBe(false);
 }finally{execFileSync('php',['tests/Browser/account-security-fixture.php','smtp-off']);await new Promise(resolve=>sink.close(resolve));}
});

test('admin recovery UI is read-only for secrets and requires independent identity confirmation and both actor factors',async({page})=>{
 const admin=fixture('create','admin','active'),target=fixture('create','worker','active');await clock(page);await login(page,admin);
 await enterSecret(page.locator('#mfa-code'),currentCode(admin));await page.getByRole('button',{name:'Megerősítés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);
 await clock(page,baseTime+31);await page.goto('/users/'+target.id);
 await expect(page.locator('[data-mfa-secret],#recovery-codes,[data-mfa-qr]')).toHaveCount(0);
 await page.getByRole('button',{name:'Ellenőrzött hitelesítő-helyreállítás',exact:true}).click();
 const form=page.locator('form[action$="/helyreallitas/'+target.id+'"]');
 await form.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await enterSecret(form.locator('[data-mfa-code]'),currentCode(admin,baseTime+31));
 await form.getByLabel('Indok',{exact:true}).selectOption('lost_authenticator');
 await form.getByRole('checkbox',{name:/Külön eljárásban igazoltam/}).check();await form.getByRole('checkbox',{name:/Megerősítem az összes/}).check();
 await form.getByRole('button',{name:'Helyreállítás és korlátozás megerősítése',exact:true}).click();
 await expect(page).toHaveURL(new RegExp('/users/'+target.id+'$'));await expect(page.getByText('Új hitelesítő beállítása szükséges',{exact:true})).toBeVisible();
 const state=fixture('inspect',target.id);expect(state.recovery&&state.forced&&!state.active).toBe(true);
 expect((await page.content()).includes('otpauth://')).toBe(false);
});

test('expired MFA form returns to a fresh Hungarian login without replaying the submitted code',async({page})=>{
 const user=fixture('create','worker','active');await clock(page);await login(page,user);
 const token=await page.locator('meta[name=csrf-token]').getAttribute('content');await page.context().clearCookies();
 const response=await page.request.post('/mfa/ellenorzes',{form:{_token:token,code:'000000'},maxRedirects:0});
 expect(response.status()).toBe(303);expect(new URL(response.headers().location).pathname).toBe('/login');
 await page.goto('/login');await expect(page.getByText('A hitelesítési űrlap lejárt. A kódot nem küldtük be újra; kezdd újra az ellenőrzést.',{exact:true})).toBeVisible();
 expect(fixture('inspect',user.id).active).toBe(true);
});
