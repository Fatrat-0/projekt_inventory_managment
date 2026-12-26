import {test, expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
const raw=(file,...args)=>execFileSync('php',[`tests/Browser/${file}.php`,...args.map(String)],{encoding:'utf8'}).trim();
test.use({trace:'off',screenshot:'off',video:'off'});

for(const [count,length] of [['single','short'],['single','long'],['multiple','long']]){
 test(`session headers keep readable device names and separate actions: ${count}, ${length}`,async({page})=>{
  test.setTimeout(120000);
  const user=JSON.parse(raw('mfa-fixture','create','worker',''));
  await page.context().addCookies([{name:'inventory_browser_test_time',value:'2026-12-17T12:00:00Z',url:test.info().project.use.baseURL}]);
  await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(user.email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);
  raw('profile-sessions-fixture','layout',user.id,count,length);
  for(const width of [320,360,375,390,414,768,1024,1440]){
   await page.setViewportSize({width,height:930});await page.goto('/profile/munkamenetek');
   await expect(page.locator('[data-other-session]')).toHaveCount(count==='multiple'?2:0);
   const headers=page.locator('[data-session-header]');
   const geometry=await headers.evaluateAll(items=>items.map(header=>{
    const rect=el=>{const r=el.getBoundingClientRect();return {x:r.x,y:r.y,right:r.right,bottom:r.bottom,width:r.width,height:r.height};};
    const device=header.querySelector('[data-session-device]'),icon=header.querySelector('[data-session-device-icon]'),action=header.querySelector('[data-session-badge], [data-session-action]');
    const lines=[...device.children].map(el=>{
     const style=getComputedStyle(el),canvas=document.createElement('canvas'),ctx=canvas.getContext('2d');ctx.font=style.font;
     const node=el.firstChild,words=[...el.textContent.matchAll(/\S+/g)];
     return words.filter(word=>ctx.measureText(word[0]).width<=el.clientWidth).every(word=>{
      const first=document.createRange(),last=document.createRange();first.setStart(node,word.index);first.setEnd(node,word.index+1);last.setStart(node,word.index+word[0].length-1);last.setEnd(node,word.index+word[0].length);
      return Math.abs(first.getBoundingClientRect().y-last.getBoundingClientRect().y)<2;
     });
    });
    return {header:rect(header),device:rect(device),icon:rect(icon),action:rect(action),lines};
   }));
   for(const g of geometry){
    expect(g.icon.width).toBeGreaterThanOrEqual(39);expect(g.device.width).toBeGreaterThanOrEqual(120);expect(g.lines).not.toContain(false);
    expect(g.action.right).toBeLessThanOrEqual(g.header.right+1);expect(g.device.right).toBeLessThanOrEqual(g.header.right+1);
    expect(g.icon.right).toBeLessThanOrEqual(g.device.x+1);
    if(width<640)expect(g.action.y).toBeGreaterThanOrEqual(g.device.bottom-1);
    else {expect(Math.abs(g.action.y-g.device.y)).toBeLessThan(2);expect(g.action.x).toBeGreaterThanOrEqual(g.device.right-1);}
   }
   expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBe(true);
   for(const date of await page.locator('[data-session-security] [data-security-idle], [data-security-absolute], [data-security-effective]').allTextContents())expect(date).toMatch(/^\d{4}\.\d{2}\.\d{2}\. \d{2}:\d{2}$/);
  }
  for(const scale of [1.25,1.5,2]){
   await page.setViewportSize({width:375,height:1100});await page.goto('/profile/munkamenetek');
   await page.evaluate(value=>document.documentElement.style.fontSize=16*value+'px',scale);
   const overflow=await page.evaluate(()=>({width:innerWidth,scroll:document.documentElement.scrollWidth,elements:[...document.querySelectorAll('body *')].filter(el=>el.getClientRects().length&&el.getBoundingClientRect().right>innerWidth+1).map(el=>({tag:el.tagName,classes:el.className,text:el.textContent.slice(0,80),right:el.getBoundingClientRect().right})).slice(0,12)}));
   expect(overflow.scroll,JSON.stringify({scale,...overflow})).toBeLessThanOrEqual(overflow.width);
  }
  if(count==='multiple'){
   await expect(page.locator('[data-other-session]').nth(0)).toContainText('hitelesít');
   await page.locator('[data-other-session]').first().getByRole('button',{name:'Munkamenet megszüntetése',exact:true}).click();
   const dialog=page.getByRole('dialog',{name:'Munkamenet megszüntetése',exact:true});await expect(dialog).toBeVisible();await page.keyboard.press('Escape');await expect(dialog).toBeHidden();
  }
 });
}
