import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
const raw=(file,...args)=>execFileSync('php',['tests/Browser/'+file+'.php',...args.map(String)],{encoding:'utf8'}).trim();
const time=Date.parse('2026-12-17T12:00:00Z')/1000;
const create=()=>JSON.parse(raw('mfa-fixture','create','admin',''));
const state=(user,action='state',seconds=90,t=time)=>JSON.parse(raw('session-timeout-fixture',action,user.id,t,seconds));
async function clock(page,t=time){await page.context().addCookies([{name:'inventory_browser_test_time',value:new Date(t*1000).toISOString().replace('.000Z','Z'),url:test.info().project.use.baseURL}]);}
async function login(page,user){await clock(page);await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(user.email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);await page.goto('/profile');}
async function sync(page){await page.waitForFunction(()=>{const c=Alpine.$data(document.querySelector('[data-session-timeout]'));return !c.busy&&!c.leaving;});const response=page.waitForResponse(r=>r.url().endsWith('/munkamenet/allapot'));await page.evaluate(()=>window.dispatchEvent(new Event('online')));return response;}
const warning=page=>page.getByRole('dialog',{name:'Munkamenet-biztonság',exact:true});
test.use({trace:'off',screenshot:'off',video:'off'});

test('idle warning retains the form, cannot be dismissed with Escape and extends only after explicit server confirmation',async({page})=>{
 const user=create();await login(page,user);await page.getByLabel('Név',{exact:true}).fill('Nem mentett név');
 await expect.poll(()=>state(user).timing.idle).toBeGreaterThan(time);
 state(user,'idle',90);await sync(page);await expect(warning(page)).toBeVisible();await expect(warning(page).locator('[data-timeout-title]')).toHaveText('Hamarosan lejár a munkameneted');
 await expect(warning(page).getByRole('button',{name:'Munkamenet folytatása',exact:true})).toBeFocused();
 await page.keyboard.press('Escape');await expect(warning(page)).toBeVisible();
 const before=state(user);await warning(page).getByRole('button',{name:'Munkamenet folytatása',exact:true}).click();await expect(warning(page)).not.toBeVisible();
 await expect(page.getByLabel('Név',{exact:true})).toHaveValue('Nem mentett név');const after=state(user);expect(after.timing.idle).toBe(time+900);expect(after.timing.absolute).toBe(before.timing.absolute);expect(after.count).toBe(1);
});

test('absolute warning acknowledges without extension and exact expiry blocks further form submission',async({page})=>{
 const user=create();await login(page,user);state(user,'absolute',180);await sync(page);await expect(warning(page)).toBeVisible();const before=state(user);
 await expect(warning(page).locator('[data-timeout-content]')).toHaveAttribute('data-timeout-mode','absolute');
 await expect(warning(page).getByRole('button',{name:'Inaktivitási idő megújítása',exact:true})).not.toBeVisible();
 await expect(warning(page).getByRole('button',{name:'Vissza a munkához',exact:true})).toBeFocused();
 await warning(page).getByRole('button',{name:'Vissza a munkához',exact:true}).click();await expect(warning(page)).not.toBeVisible();await expect(page.locator('[data-timeout-absolute]')).toContainText('Kötelező újrabejelentkezés:');expect(state(user).timing.absolute).toBe(before.timing.absolute);
 await clock(page,time+180);const result=await sync(page);expect(result.status()).toBe(401);await expect(page).toHaveURL(/login$/);await expect(page.locator('[data-feedback-type=info]')).toContainText('maximális élettartamát');
});

test('lost continuation response is uncertain, is not replayed and can be resolved by a read-only status check',async({page})=>{
 const user=create();await login(page,user);state(user,'idle',90);await sync(page);await expect(warning(page)).toBeVisible();let posts=0;
 await page.route('**/munkamenet/aktivitas',async route=>{posts++;await route.fetch();await route.abort('failed');},{times:1});
 await warning(page).getByRole('button',{name:'Munkamenet folytatása',exact:true}).click();await expect(warning(page)).toContainText('nem ellenőrizhető');expect(posts).toBe(1);
 await warning(page).getByRole('button',{name:'Állapot ellenőrzése'}).click();await expect(warning(page)).not.toBeVisible();expect(posts).toBe(1);
});

test('the same browser session synchronizes continuation across tabs and retains both drafts',async({page,context})=>{
 const user=create();await login(page,user);const second=await context.newPage();await second.goto('/profile');
 await page.getByLabel('Név',{exact:true}).fill('Első piszkozat');await second.getByLabel('Név',{exact:true}).fill('Második piszkozat');
 await page.waitForFunction(()=>!Alpine.$data(document.querySelector('[data-session-timeout]')).busy);await second.waitForFunction(()=>!Alpine.$data(document.querySelector('[data-session-timeout]')).busy);
 state(user,'idle',90);await page.bringToFront();await sync(page);await expect(warning(page)).toBeVisible();await second.bringToFront();await sync(second);await expect(warning(second)).toBeVisible();
 await page.bringToFront();await warning(page).getByRole('button',{name:'Munkamenet folytatása',exact:true}).click();await expect(warning(second)).not.toBeVisible();await expect(second.getByLabel('Név',{exact:true})).toHaveValue('Második piszkozat');await expect(page.getByLabel('Név',{exact:true})).toHaveValue('Első piszkozat');
});

test('an old tab cannot adopt a new full login or extend it with its old page scope',async({page,context})=>{
 const user=create();await login(page,user);const second=await context.newPage();await second.goto('/profile');
 const token=await second.locator('meta[name=csrf-token]').getAttribute('content');await second.request.post('/logout',{form:{_token:token}});await login(second,user);
 const before=state(user);const result=await sync(page);expect(result.status()).toBe(409);await expect(page.locator('[data-timeout-banner]')).toContainText('korábbi munkamenet');await expect(page.getByRole('link',{name:'Oldal frissítése',exact:true})).toBeVisible();expect(state(user).timing.idle).toBe(before.timing.idle);
});

test('another open security modal keeps its values and receives a banner instead of a competing focus trap',async({page})=>{
 const user=create();await login(page,user);raw('profile-sessions-fixture','others',user.id,1);await page.goto('/profile/munkamenetek');
 const openingActivity=page.waitForResponse(r=>r.url().endsWith('/munkamenet/aktivitas'));
 await page.locator('[data-other-session]').getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();await openingActivity;const other=page.getByRole('dialog',{name:'Munkamenet megszüntetése',exact:true});await other.getByLabel('Jelenlegi jelszó',{exact:true}).fill('megőrzött');
 await page.waitForFunction(()=>!Alpine.$data(document.querySelector('[data-session-timeout]')).busy);
 state(user,'idle',90);const checked=await sync(page);expect((await checked.json()).idle).toBe(time+90);await expect(warning(page)).not.toBeVisible();await expect(other).toBeVisible();await expect(other.getByLabel('Jelenlegi jelszó',{exact:true})).toHaveValue('megőrzött');await expect(page.locator('[data-timeout-banner]')).toContainText('Hamarosan lejár');
 await other.getByRole('button',{name:'Mégse',exact:true}).click();await expect(warning(page)).toBeVisible();
});

test('security card and warning fit seven viewport widths without horizontal overflow',async({page})=>{
 const user=create();await login(page,user);await page.goto('/profile/munkamenetek');
 for(const width of [320,375,768,1024,1280,1440,1920]){await page.setViewportSize({width,height:720});await expect(page.locator('[data-session-security]')).toBeVisible();expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);}
 state(user,'idle',90);await sync(page);await expect(warning(page)).toBeVisible();
 for(const width of [320,375,768,1024,1280,1440,1920]){await page.setViewportSize({width,height:480});const box=await warning(page).boundingBox();expect(box.x).toBeGreaterThanOrEqual(0);expect(box.x+box.width).toBeLessThanOrEqual(width+1);await expect(warning(page).getByRole('button',{name:'Munkamenet folytatása',exact:true})).toBeEnabled();}
});

test('storage-event fallback coordinates tabs when BroadcastChannel is unavailable',async({page,context})=>{
 await context.addInitScript(()=>{window.BroadcastChannel=undefined;Object.defineProperty(navigator,'locks',{value:undefined});Object.defineProperty(crypto,'randomUUID',{value:undefined});});const user=create();await login(page,user);const second=await context.newPage();await second.goto('/profile');state(user,'idle',90);await sync(page);await sync(second);await expect(warning(second)).toBeVisible();
 await warning(page).getByRole('button',{name:'Munkamenet folytatása',exact:true}).click();await expect(warning(second)).not.toBeVisible();
});

test('a late status response cannot overwrite a newer accepted activity',async({page})=>{
 const user=create();await login(page,user);let release,started;const ready=new Promise(r=>started=r),hold=new Promise(r=>release=r);
 await page.route('**/munkamenet/allapot',async route=>{const response=await route.fetch();const body=await response.body();started();await hold;await route.fulfill({response,body}).catch(()=>{});},{times:1});
 await page.evaluate(()=>window.dispatchEvent(new Event('online')));await ready;await clock(page,time+61);
 const accepted=page.waitForResponse(r=>r.url().endsWith('/munkamenet/aktivitas'));await page.getByLabel('Név',{exact:true}).fill('Újabb aktivitás');expect((await accepted).status()).toBe(200);
 const idle=()=>page.evaluate(()=>Alpine.$data(document.querySelector('[data-session-timeout]')).state.idle);await expect.poll(idle).toBe(time+961);release();await expect.poll(idle).toBe(time+961);
});

test('client clock changes do not grant time and a subsequent exact server expiry blocks writes',async({page})=>{
 const user=create();await login(page,user);const before=state(user);await page.evaluate(()=>{const original=Date.now.bind(Date);Date.now=()=>original()+365*86400000;});await sync(page);expect(state(user).timing.idle).toBe(before.timing.idle);await expect(page.locator('[data-timeout-banner]')).not.toBeVisible();
 await clock(page,time+900);expect((await sync(page)).status()).toBe(401);let submitted=0;page.on('request',r=>{if(r.method()==='POST'&&new URL(r.url()).pathname==='/profile')submitted++;});
 await expect(page).toHaveURL(/login$/);expect(submitted).toBe(0);
});

test('pagehide and restored navigation release a pending activity and do not leave the UI busy',async({page})=>{
 const user=create();await login(page,user);let release,started;const ready=new Promise(r=>started=r),hold=new Promise(r=>release=r);
 await page.route('**/munkamenet/aktivitas',async route=>{await route.fetch();started();await hold;await route.abort().catch(()=>{});},{times:1});
 await page.getByLabel('Név',{exact:true}).fill('Folyamatban');await ready;
 await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pagehide',{persisted:true})));release();await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
 await page.waitForFunction(()=>{const c=Alpine.$data(document.querySelector('[data-session-timeout]'));return !c.busy&&!c.checking;});
 await page.goto('/products');await page.goBack();await expect(page).toHaveURL(/\/profile$/);await expect(page.getByLabel('Név',{exact:true})).toBeEnabled();await sync(page);
});

test('quiet tabs elect one status reader without generating activity traffic',async({page,context})=>{
 const user=create();await login(page,user);const second=await context.newPage();await second.goto('/profile');
 for(const p of [page,second])await p.waitForFunction(()=>{const c=Alpine.$data(document.querySelector('[data-session-timeout]'));return !c.checking&&!c.busy;});
 const owners=async()=>Number(await page.evaluate(()=>Boolean(Alpine.$data(document.querySelector('[data-session-timeout]')).holding)))+Number(await second.evaluate(()=>Boolean(Alpine.$data(document.querySelector('[data-session-timeout]')).holding)));
 await expect.poll(owners).toBe(1);const before=state(user);let reads=0,writes=0;context.on('request',r=>{if(r.url().endsWith('/munkamenet/allapot'))reads++;if(r.url().endsWith('/munkamenet/aktivitas'))writes++;});
 for(const p of [page,second])await p.evaluate(()=>{const c=Alpine.$data(document.querySelector('[data-session-timeout]'));c.lastStatus=performance.now()-61000;c.tick();});
 await expect.poll(()=>reads).toBe(1);expect(writes).toBe(0);expect(state(user).timing.idle).toBe(before.timing.idle);
 console.log(JSON.stringify({timeoutTraffic:{tabs:2,elapsedStatusInterval:1,statusRequests:reads,activityRequests:writes}}));
});

test('a late authentication-error body cannot lock a page after a newer accepted activity',async({page})=>{
 const user=create();await login(page,user);
 await page.evaluate(()=>{
  const original=window.fetch.bind(window);let first=true;
  window.fetch=(url,options)=>{
   if(String(url).endsWith('/munkamenet/allapot')&&first){first=false;return Promise.resolve({status:419,ok:false,json:()=>new Promise(resolve=>{window.releaseOldTimeoutError=()=>resolve({message:'Régi elutasítás'});})});}
   return original(url,options);
  };
  window.dispatchEvent(new Event('online'));
 });
 await page.waitForFunction(()=>Boolean(window.releaseOldTimeoutError));await clock(page,time+61);
 const accepted=page.waitForResponse(r=>r.url().endsWith('/munkamenet/aktivitas'));await page.getByLabel('Név',{exact:true}).fill('Friss sikeres állapot');expect((await accepted).status()).toBe(200);
 await page.waitForFunction(()=>Alpine.$data(document.querySelector('[data-session-timeout]')).state.idle===Date.parse('2026-12-17T12:16:01Z')/1000);
 await page.evaluate(()=>window.releaseOldTimeoutError());
 await expect(page.locator('main')).not.toHaveAttribute('inert','');await expect(page.locator('[data-timeout-banner]')).not.toContainText('Régi elutasítás');
 expect(await page.evaluate(()=>Alpine.$data(document.querySelector('[data-session-timeout]')).stale)).toBe(false);
});

test('a sibling continuation is rechecked after an in-flight continuation loses its response',async({page,context})=>{
 const user=create();await login(page,user);const sibling=await context.newPage();await sibling.goto('/profile');state(user,'idle',90);
 await page.bringToFront();await sync(page);await expect(warning(page)).toBeVisible();await sibling.bringToFront();await sync(sibling);await expect(warning(sibling)).toBeVisible();
 let release,started;const ready=new Promise(r=>started=r),hold=new Promise(r=>release=r);let posts=0;
 await page.route('**/munkamenet/aktivitas',async route=>{posts++;await route.fetch();started();await hold;await route.abort('failed').catch(()=>{});},{times:1});
 await page.bringToFront();await warning(page).getByRole('button',{name:'Munkamenet folytatása',exact:true}).click();await ready;
 await clock(sibling,time+61);await sibling.bringToFront();await warning(sibling).getByRole('button',{name:'Munkamenet folytatása',exact:true}).click();await expect(warning(sibling)).not.toBeVisible();
 await page.waitForFunction(()=>Alpine.$data(document.querySelector('[data-session-timeout]')).pendingVerification);
 release();await page.waitForFunction(()=>{const c=Alpine.$data(document.querySelector('[data-session-timeout]'));return !c.busy&&!c.checking&&c.state.idle===Date.parse('2026-12-17T12:16:01Z')/1000;});
 await expect(warning(page)).not.toBeVisible();expect(posts).toBe(1);
});
