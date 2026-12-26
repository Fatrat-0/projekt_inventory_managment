import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
let users;
test.beforeAll(()=>{users=JSON.parse(execFileSync('php',['tests/Browser/topbar-geometry-fixture.php'],{encoding:'utf8'}));});

async function login(page,email='warehouse-admin@example.test') {
 await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);
}

async function geometry(page) {
 return page.evaluate(()=>{
  const search=document.querySelector('[data-quick-search-trigger]');const tasks=document.querySelector('[data-topbar-tasks]');const account=document.querySelector('[data-account-menu]>summary');
  const box=el=>{const r=el.getBoundingClientRect();return {x:r.x,y:r.y,right:r.right,bottom:r.bottom,width:r.width,height:r.height};};
  const visible=el=>getComputedStyle(el).display!=='none'&&el.getBoundingClientRect().width>0;
  return {viewport:innerWidth,scroll:document.documentElement.scrollWidth,search:box(search),icon:box(search.querySelector('svg')),tasks:tasks?box(tasks):null,badge:tasks?.querySelector('span')?box(tasks.querySelector('span')):null,account:box(account),labels:[...search.querySelectorAll('[data-quick-search-label]')].map(el=>({visible:visible(el),box:box(el)})),style:{width:getComputedStyle(search).width,flexShrink:getComputedStyle(search).flexShrink},expanded:document.querySelector('.app-topbar-row').clientWidth-parseFloat(getComputedStyle(document.querySelector('.app-topbar-row')).paddingLeft)-parseFloat(getComputedStyle(document.querySelector('.app-topbar-row')).paddingRight)>=62*parseFloat(getComputedStyle(document.documentElement).fontSize)};
 });
}

function assertGeometry(g) {
 expect(g.scroll,JSON.stringify(g)).toBeLessThanOrEqual(g.viewport);
 const controls=[g.search,g.tasks,g.account].filter(Boolean);
 for(let i=0;i<controls.length;i++){
  const r=controls[i];expect(r.width).toBeGreaterThanOrEqual(44);expect(r.right).toBeLessThanOrEqual(g.viewport+0.5);
  if(i)expect(controls[i-1].right,JSON.stringify(g)).toBeLessThanOrEqual(r.x+0.5);
 }
 for(const label of g.labels){expect(label.visible,JSON.stringify(g)).toBe(g.expanded);if(label.visible){expect(label.box.x).toBeGreaterThanOrEqual(g.search.x);expect(label.box.right,JSON.stringify(g)).toBeLessThanOrEqual(g.search.right+0.5);}else expect(label.box.width).toBe(0);}
 if(g.expanded){expect(g.icon.right).toBeLessThanOrEqual(g.labels[0].box.x);expect(g.labels[0].box.right).toBeLessThanOrEqual(g.labels[1].box.x);}
 expect(g.icon.x).toBeGreaterThanOrEqual(g.search.x);expect(g.icon.right).toBeLessThanOrEqual(g.search.right);
 if(g.badge){expect(g.badge.x).toBeGreaterThanOrEqual(g.tasks.x);expect(g.badge.right).toBeLessThanOrEqual(g.tasks.right+0.5);}
 if(g.expanded)expect(g.search.width,JSON.stringify(g)).toBeGreaterThan(200);else expect(g.search.width).toBe(44);
}

test('a teljes gyorskereső felirata és billentyűjelzése a saját gombján belül marad',async({page})=>{
 await page.setViewportSize({width:1920,height:900});await login(page);await page.goto('/warehouses');assertGeometry(await geometry(page));
});

test('a feladatszám egy, két és három karakterrel is saját kattintható területén marad',async({page})=>{
 await login(page);await page.goto('/warehouses/1');const badge=page.locator('[data-topbar-tasks] span');await expect(badge).toHaveCount(1);
 for(const width of [320,1024,1920])for(const value of ['1','99','99+']){await page.setViewportSize({width,height:900});await badge.evaluate((el,text)=>el.textContent=text,value);assertGeometry(await geometry(page));}
});

for(const role of ['admin','manager','worker'])for(const length of ['short','long'])test(`a felső vezérlők nem fedik egymást: ${role}, ${length} név, rövid és hosszú modulmenü`,async({page})=>{
 test.setTimeout(90000);await login(page,users[role][length]);
 for(const path of ['/warehouses','/warehouses/1']){
  await page.goto(path);
  for(const font of ['16px','24px']){
   await page.evaluate(font=>document.documentElement.style.fontSize=font,font);
   for(const width of [320,375,768,1024,1280,1440,1920,2560]){
    await page.setViewportSize({width,height:900});assertGeometry(await geometry(page));
   }
  }
  await page.setViewportSize({width:320,height:256});assertGeometry(await geometry(page));
  await page.evaluate(()=>document.documentElement.style.fontSize='16px');await page.setViewportSize({width:1440,height:900});
  await page.getByRole('button',{name:'Oldalsáv elrejtése',exact:true}).click();assertGeometry(await geometry(page));
  await page.evaluate(()=>{const badge=document.querySelector('[data-topbar-tasks] span');if(badge)badge.textContent='99+';});assertGeometry(await geometry(page));
  await page.getByRole('button',{name:'Oldalsáv megjelenítése',exact:true}).click();assertGeometry(await geometry(page));
  await page.reload();assertGeometry(await geometry(page));
 }
 await page.goBack();assertGeometry(await geometry(page));await page.goForward();assertGeometry(await geometry(page));
});

test('a teljes és kompakt kereső első festése, frissítése és átméretezése sem fed át más vezérlőt',async({page})=>{
 await page.addInitScript(()=>{
  window.topbarPaint={samples:0,errors:[]};
  function sample(){
   const search=document.querySelector('[data-quick-search-trigger]');const account=document.querySelector('[data-account-menu]>summary');
   if(search&&account&&search.getBoundingClientRect().width>0){
    const r=search.getBoundingClientRect();const labels=[...search.querySelectorAll('[data-quick-search-label]')];const task=document.querySelector('[data-topbar-tasks]');const next=task??account;
    const bad=labels.some(el=>{const b=el.getBoundingClientRect();return b.width>0&&(b.x<r.x-0.5||b.right>r.right+0.5);})||r.right>next.getBoundingClientRect().left+0.5||(task&&task.getBoundingClientRect().right>account.getBoundingClientRect().left+0.5);
    window.topbarPaint.samples++;if(bad&&window.topbarPaint.errors.length<10)window.topbarPaint.errors.push({width:innerWidth,button:r.width});
   }
   requestAnimationFrame(sample);
  }requestAnimationFrame(sample);
 });
 await login(page);await page.setViewportSize({width:1920,height:900});await page.goto('/warehouses/1');
 for(const width of [320,2560,375,1920,768,1440,1024,1280]){await page.setViewportSize({width,height:900});assertGeometry(await geometry(page));}
 await expect.poll(()=>page.evaluate(()=>window.topbarPaint.samples)).toBeGreaterThan(2);expect(await page.evaluate(()=>window.topbarPaint.errors)).toEqual([]);
 await page.reload();await expect.poll(()=>page.evaluate(()=>window.topbarPaint.samples)).toBeGreaterThan(2);expect(await page.evaluate(()=>window.topbarPaint.errors)).toEqual([]);
});
