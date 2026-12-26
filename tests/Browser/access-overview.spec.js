import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
let f;
test.beforeAll(()=>{f=JSON.parse(execFileSync('php',['tests/Browser/access-overview-fixture.php'],{encoding:'utf8'}));});
async function login(page,email=f.admin){await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);}

test('a felhasználómodul három nézete megtartja a lista és létrehozás visszatérési állapotát',async({page})=>{
 await login(page);await page.goto('/users?search=access&sort_by=name&sort_dir=asc&then_by=role&then_dir=desc&per_page=25');
 const nav=page.getByRole('navigation',{name:'Felhasználómodul nézetei'});await expect(nav.getByRole('link')).toHaveCount(3);
 await nav.getByRole('link',{name:'Hozzáférések',exact:true}).click();await expect(nav.getByRole('link',{name:'Hozzáférések',exact:true})).toHaveAttribute('aria-current','page');await nav.getByRole('link',{name:'Felhasználólista',exact:true}).click();await expect(page).toHaveURL(/then_by=role/);await expect(page).toHaveURL(/per_page=25/);
 await page.getByRole('link',{name:'+ Új felhasználó',exact:true}).click();await expect(nav.getByRole('link',{name:'Felhasználólista',exact:true})).toHaveAttribute('aria-current','page');await nav.getByRole('link',{name:'Felhasználólista',exact:true}).click();await expect(page).toHaveURL(/search=access/);
});

test('a helyi számok kizárják az admin és inaktív vagy függő képességeket, a lefúrás pontos',async({page})=>{
 await login(page);await page.goto('/users/access-overview');await page.getByRole('button',{name:'Táblázatos nézet',exact:true}).click();const row=page.locator(`[data-access-warehouse="${f.one}"]`);
 await expect(row.locator('[data-listing-column="active_members"]')).toHaveText('2');await expect(row.locator('[data-listing-column="inactive_members"]')).toHaveText('1');await expect(row.locator('[data-listing-column="usable_members"]')).toHaveText('1');await expect(row.locator('[data-listing-column="supervise"]')).toHaveText('0');
 expect(await page.locator('body').innerText()).not.toContain(f.secretEmail);const total=await page.locator('[data-warehouse-summary="total"] strong').innerText();
 await page.locator('#access-warehouse-search').fill('NINCS TALÁLAT');await page.locator('#access-warehouse-search').press('Enter');await expect(page.getByText('Nincs a részletes szűrésnek megfelelő raktár.')).toBeVisible();await expect(page.locator('[data-warehouse-summary="total"] strong')).toHaveText(total);
 await page.goto('/users/access-overview');await page.locator(`[data-access-warehouse="${f.two}"] [data-listing-column="supervise"] a`).click();await expect(page).toHaveURL(/capability=supervise/);await expect(page).toHaveURL(new RegExp('warehouse='+f.two));await expect(page.locator('[data-listing-table] tbody')).toContainText('multi');await expect(page.locator('[data-listing-table] tbody')).not.toContainText('pending');
});

test('a hozzáférési lista hét szélességen, mezőválasztóval és nagy szöveggel kezelhető',async({page,browser})=>{
 await login(page);await page.goto('/users/access-overview');
 for(const width of [320,375,768,1024,1440,1920,2048]){await page.setViewportSize({width,height:800});expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);}
 await page.getByRole('button',{name:'Kártyás nézet',exact:true}).click();await page.getByRole('button',{name:'Mezők',exact:true}).click();const dialog=page.getByRole('dialog',{name:'Kártyák mezői',exact:true});await dialog.locator('[data-column-key="request"]').uncheck();await page.keyboard.press('Escape');await expect(page.locator('[data-listing-cards] [data-listing-column="request"]:visible')).toHaveCount(0);
 await page.setViewportSize({width:1024,height:400});await page.evaluate(()=>document.documentElement.style.fontSize='24px');expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(1024);await page.evaluate(()=>document.documentElement.style.fontSize='');
 const context=await browser.newContext({hasTouch:true,viewport:{width:375,height:812}});const touch=await context.newPage();try{await login(touch);await touch.goto('/users/access-overview');await touch.getByRole('button',{name:'Mezők',exact:true}).tap();await expect(touch.getByRole('dialog',{name:'Kártyák mezői',exact:true})).toBeVisible();}finally{await context.close();}
 expect(await page.locator('body').innerText()).not.toMatch(/@(break|case|endif|endforeach)\b/);
});

test('a visszaállított oldal újra ellenőriz és jogosulatlan fiók nem kérhet védett összesítést',async({page})=>{
 await login(page);await page.goto('/users/access-overview');await page.goto('/users');await page.goBack();await expect(page).toHaveURL(/access-overview/);await expect(page.locator('[data-warehouse-summary="total"] strong')).toBeVisible();
 await expect(page.getByRole('navigation',{name:'Felhasználómodul nézetei'})).toBeVisible();
});

test('raktárosnak közvetlen és keresési URL-en sem érhető el az admin áttekintés',async({page})=>{
 await login(page,f.worker);expect((await page.request.get('/users/access-overview')).status()).toBe(403);expect((await page.request.get('/users/access-overview?suggestions=1&search=raktár')).status()).toBe(403);
});


test('visszavonás után a böngészős Vissza sem állítja helyre a védett áttekintést',async({page,browser})=>{
 await login(page);await page.goto('/users/access-overview');await page.goto('/users');
 const context=await browser.newContext();const other=await context.newPage();
 try{
  await login(other,'warehouse-admin@example.test');const csrf=await other.locator('meta[name="csrf-token"]').getAttribute('content');
  const response=await other.request.patch('/users/'+f.adminId+'/access',{headers:{'X-CSRF-TOKEN':csrf},data:{active:false,lock_version:1},maxRedirects:0});expect(response.status()).toBe(302);
  await page.goBack();await expect(page).toHaveURL(/\/login$/);
 }finally{await context.close();}
});
