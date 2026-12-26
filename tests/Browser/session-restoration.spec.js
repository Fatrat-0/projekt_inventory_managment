import {test,expect} from '@playwright/test';
import {execFileSync,spawn} from 'node:child_process';
const change=op=>execFileSync('php',['tests/Browser/session-restoration-fixture.php',op],{encoding:'utf8'});
async function login(page,remember=false){await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill('warehouse-admin@example.test');await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');if(remember){await expect(page.locator('[name=remember]')).toHaveCount(0);await page.locator('form').evaluate(form=>{const input=document.createElement('input');input.type='hidden';input.name='remember';input.value='1';form.append(input);});}await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);}
for(const [op,remember,target] of [['expire',false,'login'],['missing',false,'login'],['expire',true,'login'],['version',false,'login'],['inactive',true,'login'],['pending',false,'elso-bejelentkezes'],['token',true,'login']]){
 test(`${op}, remember=${remember}: véges HTTP-átirányítás és biztonságos cél`,async({page})=>{
  change('reset');await login(page,remember);await page.goto('/stock/statistics?metric=physical');change(op);if(op==='token')change('expire');
  const chain=[];page.on('response',r=>{if(r.request().isNavigationRequest() && r.request().frame()===page.mainFrame())chain.push({status:r.status(),path:new URL(r.url()).pathname,location:r.headers().location?.replace(/^https?:\/\/[^/]+/,'')});});
  await page.reload();await expect(page).toHaveURL(new RegExp('/'+target.replaceAll('/','\\/')+'(?:\\?|$)'));expect(chain.length).toBeLessThan(8);
  if(target==='login' && op!=='inactive'){await page.getByLabel('E-mail-cím',{exact:true}).fill('warehouse-admin@example.test');await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/stock\/statistics\?metric=physical$/);}
  console.log(JSON.stringify({scenario:op,remember,chain}));
 });
}
test('érvénytelen session süti, párhuzamos lapok és lejárt PDF nem okoz újratöltési hurkot',async({page,context})=>{
 change('reset');await login(page);const second=await context.newPage();await second.goto('/stock/statistics');await page.goto('/products/statistics');await page.getByRole('button',{name:'Statisztika PDF',exact:true}).click();
 const d=page.getByRole('dialog',{name:'Termékstatisztika előnézete',exact:true});await expect(d.locator('iframe')).toBeVisible();await page.waitForLoadState('networkidle');await second.waitForLoadState('networkidle');change('expire');
 const r=await page.request.get('/read-access',{headers:{Accept:'application/json'}});expect(r.status()).toBe(401);expect(r.headers()['content-type']).toContain('application/json');
 await d.getByRole('button',{name:'Fekvő (A4)',exact:true}).click();await expect(d.getByText('Az előnézet nem tölthető be.',{exact:false})).toBeVisible();
 await Promise.all([page.reload(),second.reload()]);await expect(page).toHaveURL(/\/login$/);await expect(second).toHaveURL(/\/login$/);
 const cookie=(await context.cookies()).find(c=>c.name==='inventory_browser_tests');await context.addCookies([{...cookie,value:'invalid-encrypted-test-cookie'}]);await page.goto('/stock/statistics');await expect(page).toHaveURL(/\/login$/);
});
test('a webszerver újraindítása és a megőrzött böngészőállapot nem érvényteleníti az élő sessiont',async({browser})=>{
 change('reset');const port=Number(process.env.INVENTORY_BROWSER_PORT)+100,base='http://127.0.0.1:'+port;let server,ctx;
 async function start(){server=spawn('php',['-S','127.0.0.1:'+port,'-t','public','tests/Browser/router.php'],{env:{...process.env,INVENTORY_BROWSER_PORT:String(port)},stdio:'ignore',windowsHide:true});for(let i=0;i<60;i++){try{if((await fetch(base+'/login')).ok)return;}catch{}await new Promise(r=>setTimeout(r,50));}throw new Error('Isolated restart server unavailable');}
 async function stop(){if(server && server.exitCode===null){const exited=new Promise(r=>server.once('exit',r));server.kill();await exited;}}
 try{await start();ctx=await browser.newContext();let page=await ctx.newPage();await page.goto(base+'/login');await page.getByLabel('E-mail-cím',{exact:true}).fill('warehouse-admin@example.test');await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);await page.goto(base+'/stock/statistics?metric=physical');const state=await ctx.storageState();await ctx.close();await stop();await start();ctx=await browser.newContext({storageState:state});page=await ctx.newPage();const response=await page.goto(base+'/stock/statistics?metric=physical');expect(response.status()).toBe(200);expect(response.request().redirectedFrom()).toBeNull();
 await page.goto(base+'/profile');await page.bringToFront();await page.waitForFunction(()=>Boolean(window.Alpine));await page.route('**/read-access',route=>route.abort('connectionfailed'));await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));await expect(page.locator('#read-access-retry')).toBeVisible();await page.unroute('**/read-access');await page.getByRole('button',{name:'Ellenőrzés újra',exact:true}).click();await expect(page.locator('#read-access-retry')).toHaveCount(0);await expect(page.locator('html')).not.toHaveClass(/read-access-checking/);
 }finally{if(ctx)await ctx.close();await stop();}
});
