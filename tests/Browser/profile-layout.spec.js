import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {mkdirSync,writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
const raw=(...args)=>execFileSync('php',['tests/Browser/mfa-fixture.php',...args.map(String)],{encoding:'utf8'}).trim();
const fixture=(...args)=>JSON.parse(raw(...args));
const time=Date.parse('2026-12-17T12:00:00Z')/1000;
async function login(page,user,landing=/\/dashboard$/){
 await page.context().addCookies([{name:'inventory_browser_test_time',value:'2026-12-17T12:00:00Z',url:test.info().project.use.baseURL}]);
 await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(user.email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();
 await expect(page).not.toHaveURL(/\/login$/);await page.waitForLoadState('domcontentloaded');
 if(await page.locator('#mfa-code').count()){const value=raw('code',user.id,time);await page.locator('#mfa-code').evaluate((el,value)=>{el.value=value;el.dispatchEvent(new Event('input',{bubbles:true}));},value);await page.getByRole('button',{name:'Megerősítés',exact:true}).click();}
 await expect(page).toHaveURL(landing);await page.waitForLoadState('domcontentloaded');
}
const paths=['/profile','/profile/jelszo','/profile/ketlepcsos-hitelesites'];
test.use({trace:'off',screenshot:'off',video:'off'});
// These scenarios intentionally navigate away from edited forms; keep the real guard enabled.
test.beforeEach(async({page})=>{
 page.on('dialog',async dialog=>{
  if(dialog.type()!=='beforeunload'){await dialog.dismiss();throw new Error('Nem várt natív párbeszédablak a profiltesztben.');}
  await dialog.accept();
 });
});

test.afterEach(async({page})=>{await page.goto('about:blank').catch(()=>{});});

test('profile workspace uses available width and its own responsive columns',async({page})=>{
 test.setTimeout(120000);const user=fixture('create','worker','active-codes');await login(page,user);const rows=[];
 for(const width of [2560,1920,1440,1280,1024,768,390,320]){
  await page.setViewportSize({width,height:1000});
  for(const collapsed of [false,true]){
   await page.evaluate(value=>localStorage.setItem('inventory.sidebar.collapsed',String(value)),collapsed);
   for(const path of paths){
    await page.goto(path);await expect(page.locator('h1')).toHaveCount(1);
    const data=await page.evaluate(()=>{
     const content=document.querySelector('[data-profile-page]')??document.querySelector('main > .app-page');const r=content.getBoundingClientRect();
     const cards=[...document.querySelectorAll('[data-profile-management-card]')].map(el=>{const box=el.getBoundingClientRect(),button=el.querySelector('[data-profile-card-action] button,[data-profile-card-action] a').getBoundingClientRect();return{top:box.top,height:box.height,left:box.left,bottom:box.bottom,buttonBottom:button.bottom};});
     return{container:r.width,available:document.querySelector('main').getBoundingClientRect().width,overflow:document.documentElement.scrollWidth>innerWidth,cards};
    });rows.push({width,collapsed,path,...data});expect(data.overflow).toBe(false);
    if(process.env.INVENTORY_PROFILE_BASELINE!=='1'){
     expect(data.container).toBeGreaterThanOrEqual(Math.min(data.available,1440)-2);expect(data.container).toBeLessThanOrEqual(1441);
     if(data.cards.length===2&&data.cards[0].top===data.cards[1].top){expect(Math.abs(data.cards[0].height-data.cards[1].height)).toBeLessThan(2);expect(Math.abs(data.cards[0].buttonBottom-data.cards[1].buttonBottom)).toBeLessThan(2);}
     if(width<=768&&data.cards.length===2) expect(data.cards[1].top).toBeGreaterThanOrEqual(data.cards[0].bottom);
    }
   }
  }
 }
 const output=resolve('storage/framework/testing/9e32');mkdirSync(output,{recursive:true});writeFileSync(resolve(output,process.env.INVENTORY_PROFILE_BASELINE==='1'?'baseline.json':'geometry.json'),JSON.stringify(rows));
});

test('profile visual states, code stock and modal actions fit the full workspace',async({page})=>{
 test.setTimeout(180000);const user=fixture('create','worker','active-codes');await login(page,user);
 const output=resolve('storage/framework/testing/9e32/visual');let captures=0;
 const capture=async name=>{
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),name).toBe(true);
  if(process.env.INVENTORY_PROFILE_VISUAL==='1'){
   mkdirSync(output,{recursive:true});await page.screenshot({path:resolve(output,name+'.png'),fullPage:true,mask:[page.locator('[data-password-field] input,[data-mfa-code],[data-mfa-recovery],[data-mfa-secret],[data-mfa-qr],[data-recovery-code]')],maskColor:'#e5e7eb'});captures++;
  }
 };
 await page.setViewportSize({width:1920,height:1080});await page.goto('/profile');await capture('01-personal-desktop');
 await page.goto('/profile/jelszo');await capture('02-password-empty');await page.locator('#update_password_password').fill('egy saját egyedi kerti jelmondat');await expect(page.locator('[data-password-strength] strong')).toHaveText('Erős');await capture('03-password-strength');
 await page.locator('#update_password_current_password').fill('wrong');await page.locator('#update_password_password_confirmation').fill('másik saját hosszú jelmondat');await page.locator('form[action$="/password"]').evaluate(form=>HTMLFormElement.prototype.submit.call(form));await expect(page.locator('#update_password_current_password')).toHaveAttribute('aria-invalid','true');await capture('04-password-error');
 for(const remaining of [10,9,6,4,3,2,1,0]){
  raw('codes-left',user.id,remaining);await page.goto('/profile/ketlepcsos-hitelesites');await expect(page.locator('[data-remaining-codes]')).toHaveText(String(remaining));
  await expect(page.locator('[data-code-stock] [data-filled=true]')).toHaveCount(remaining);await expect(page.getByRole('meter')).toHaveAttribute('aria-valuenow',String(remaining));
  const layout=await page.locator('[data-profile-management-card]').evaluateAll(cards=>cards.map(card=>{const box=card.getBoundingClientRect();return{height:box.height,top:box.top};}));expect(Math.abs(layout[0].height-layout[1].height)).toBeLessThan(2);expect(layout[0].top).toBe(layout[1].top);
  expect(await page.locator('[data-profile-danger]').evaluate(danger=>danger.getBoundingClientRect().top>Math.max(...[...document.querySelectorAll('[data-profile-management-card]')].map(card=>card.getBoundingClientRect().bottom)))).toBe(true);
  await capture('05-mfa-'+remaining);
 }
 await page.getByRole('button',{name:'Új helyreállítási kódok készítése',exact:true}).click();await capture('06-regenerate-modal');await page.keyboard.press('Escape');
 await page.getByRole('button',{name:'Kétlépcsős hitelesítés kikapcsolása',exact:true}).click();await capture('07-disable-modal');await page.keyboard.press('Escape');
 for(const path of paths){await page.setViewportSize({width:390,height:844});await page.goto(path);await capture('08-mobile-'+paths.indexOf(path));}
 await page.setViewportSize({width:1920,height:1080});await page.evaluate(()=>localStorage.setItem('inventory.sidebar.collapsed','true'));await page.goto('/profile');await capture('09-collapsed');
 raw('profile-state',user.id,'long');await page.reload();await capture('10-long-profile');
 await page.locator('[data-account-menu]>summary').click();await page.getByRole('button',{name:'Kijelentkezés',exact:true}).click();
 const inactive=fixture('create','worker');await login(page,inactive);await page.goto('/profile/ketlepcsos-hitelesites');await expect(page.locator('[data-profile-management-card]')).toHaveCount(0);await expect(page.locator('[data-profile-danger]')).toHaveCount(0);await capture('11-inactive');
 raw('profile-state',inactive.id,'unverified');await page.goto('/profile');await expect(page.locator('[data-profile-account]')).toContainText('Nincs hitelesítve');await capture('12-unverified');
 raw('profile-state',inactive.id,'pending');await page.reload();await expect(page.getByText('Függő e-mail-csere',{exact:true})).toBeVisible();await capture('13-pending-email');
 // Required enrollment remains behind the existing security gate, never a fake profile state.
 await page.locator('[data-account-menu]>summary').click();await page.getByRole('button',{name:'Kijelentkezés',exact:true}).click();
 const manager=fixture('create','manager');raw('policy','manager');try{await login(page,manager,/\/mfa\/beallitas$/);await expect(page).toHaveURL(/mfa\/beallitas$/);await capture('14-required-gate');}finally{raw('policy','');}
 if(captures) console.log('Masked profile layout captures:',captures);
});

test('profile layout reflows for enlarged text and zoom-like CSS scaling without overlapping navigation',async({page})=>{
 test.setTimeout(120000);const user=fixture('create','worker','active-codes');await login(page,user);
 for(const width of [1440,1024,390,320]) for(const scale of [1.25,1.5,2]) for(const path of paths){
  if(width/scale<320) continue; // Do not turn a supported 320 CSS-pixel minimum into a 160-pixel test.
  await page.setViewportSize({width,height:1000});await page.goto(path);await page.evaluate(scale=>{document.documentElement.style.zoom=String(scale);},scale);
  await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'CSS zoom '+scale+' '+width+' '+path).toBe(true);
 }
 for(const path of paths){await page.goto(path);await page.evaluate(()=>document.documentElement.style.fontSize='20px');expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);}
});

test('personal cards align naturally and keep inactivation information inside the saved account summary',async({page})=>{
 test.setTimeout(180000);const user=fixture('create','worker');await login(page,user);await page.goto('/profile');
 const rows=[];
 const inspect=async(state)=>{
  const info=page.locator('[data-profile-inactivation]');await expect(info).toHaveCount(1);
  await expect(page.locator('[data-profile-account] [data-profile-inactivation]')).toHaveCount(1);
  await expect(page.getByText('A fiók inaktiválását a rendszergazdától kérheted.',{exact:true})).toHaveCount(1);
  await expect(page.locator('#profile-management-title')).toHaveCount(0);await expect(info.locator('a,button,form')).toHaveCount(0);
  const geometry=await page.locator('.profile-personal-columns').evaluate(grid=>{
   const cards=[...grid.children].map(card=>{const box=card.getBoundingClientRect();return{top:box.top,bottom:box.bottom,height:box.height,left:box.left};});
   return{cards,overflow:document.documentElement.scrollWidth>innerWidth,columns:getComputedStyle(grid).gridTemplateColumns.split(' ').length,alignment:getComputedStyle(grid).alignItems};
  });expect(geometry.overflow).toBe(false);expect(geometry.cards.length).toBe(2);
  const [form,account]=geometry.cards;
  if(geometry.columns===2){expect(Math.abs(form.top-account.top)).toBeLessThan(2);expect(Math.abs(form.bottom-account.bottom)).toBeLessThan(2);}
  else{expect(account.top).toBeGreaterThanOrEqual(form.bottom);expect(geometry.alignment).toBe('start');}
  rows.push({state,width:page.viewportSize().width,...geometry});
 };
 for(const state of ['normal','validation','pending','long']){
  if(state==='validation'){
   await page.goto('/profile');await page.locator('#name').fill('');await page.locator('form[action$="/profile"]').evaluate(form=>HTMLFormElement.prototype.submit.call(form));await expect(page.locator('#name')).toHaveAttribute('aria-invalid','true');
  }else if(state!=='normal'){raw('profile-state',user.id,state);await page.goto('/profile');}
  for(const width of [1920,1440,1280,1024,768,375,320]){
   await page.setViewportSize({width,height:1000});
   for(const collapsed of [false,true]){
    if(width>=1280){
     const hide=page.getByRole('button',{name:'Oldalsáv elrejtése',exact:true});
     if(collapsed&&await hide.isVisible()) await hide.click();
     else if(!collapsed&&!await hide.isVisible()) await page.locator('[data-navigation-toggle]').click();
    }
    await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
    await inspect(state);
   }
  }
  if(process.env.INVENTORY_PROFILE_PERSONAL_VISUAL==='1'){
   for(const width of [1920,375]){
    await page.setViewportSize({width,height:1000});await inspect(state);
    const output=resolve('storage/framework/testing/9e32-final/visual');mkdirSync(output,{recursive:true});
    await page.screenshot({path:resolve(output,state+'-'+width+'.png'),fullPage:true,mask:[page.locator('[data-password-field] input,[data-mfa-code],[data-mfa-recovery],[data-mfa-secret],[data-mfa-qr],[data-recovery-code]')],maskColor:'#e5e7eb'});
   }
  }
 }
 // Editing name alone preserves the saved summary until the existing form is submitted.
 await page.goto('/profile');await page.locator('#name').fill('Mentett próbafelhasználó');await expect(page.locator('[data-profile-saved-name]')).not.toHaveText('Mentett próbafelhasználó');
 await page.getByRole('button',{name:'Profil mentése',exact:true}).click();await expect(page.locator('[data-profile-saved-name]')).toHaveText('Mentett próbafelhasználó');
 await page.locator('#name').focus();await page.keyboard.press('Tab');await expect(page.locator('#email')).toBeFocused();await page.keyboard.press('Tab');await expect(page.getByRole('button',{name:'Profil mentése',exact:true})).toBeFocused();
 const output=resolve('storage/framework/testing/9e32-final');mkdirSync(output,{recursive:true});writeFileSync(resolve(output,'personal-geometry.json'),JSON.stringify(rows));
});
