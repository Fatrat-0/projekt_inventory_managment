import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
let f;
test.beforeAll(()=>{f=JSON.parse(execFileSync('php',['tests/Browser/business-read-fixture.php'],{encoding:'utf8'}));});
async function login(page,key){await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(f.users[key].email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);}

test('sikertelen hozzáférés-újraellenőrzés elrejti az adatokat, az újrapróbálás a jogos piszkozatot megőrzi',async({page})=>{
 await login(page,'manager');await page.goto('/products?search='+f.sku);
 let fail=true;await page.route('**/read-access',route=>fail?route.abort('failed'):route.continue());
 await page.evaluate(()=>{window.readDraft='változatlan próba';window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true}));});
 const alert=page.locator('#read-access-retry');await expect(alert).toContainText('A hozzáférés nem ellenőrizhető.');
 await expect(page.locator('main')).toBeHidden();await expect(page.locator('[data-app-topbar]')).toBeHidden();
 fail=false;await alert.getByRole('button',{name:'Ellenőrzés újra',exact:true}).click();
 await expect(alert).toHaveCount(0);await expect(page.locator('main')).toBeVisible();await expect(page.locator('main')).toContainText(f.sku);
 expect(await page.evaluate(()=>window.readDraft)).toBe('változatlan próba');
});
test('helyi raktáros HTML-, JSON- és mezőválasztó-adatokból sem kap árat vagy idegen készletet',async({page})=>{
 await login(page,'worker');await page.goto('/products?search='+f.sku);
 await expect(page.locator('main')).toContainText(f.sku);await expect(page.locator('main')).not.toContainText('Egységár');await expect(page.locator('main')).not.toContainText('531 927');
 expect(await page.content()).not.toContain(f.foreignName);
 await page.getByRole('button',{name:'Az összkészlet értelmezése',exact:true}).focus();
 await expect(page.getByRole('tooltip')).toContainText('jogosult raktárakra összesített mennyiség');
 await expect(page.getByRole('tooltip')).toContainText('e raktárak helyi minimumát');
 await expect(page.getByRole('tooltip')).not.toContainText('minden raktárból');await page.keyboard.press('Escape');
 const response=await page.request.get('/products?search='+f.sku+'&suggestions=1');expect(response.status()).toBe(200);expect(await response.text()).not.toContain('531927');
 expect((await page.request.get('/products?sort_by=price')).status()).toBe(403);
 expect((await page.request.get('/products/abc')).status()).toBe(403);
 await page.goto('/products/statistics');await expect(page.locator('main')).not.toContainText('Ft');
 await page.setViewportSize({width:375,height:812});await page.goto('/products?search='+f.sku);await expect(page.locator('main')).toContainText(f.sku);
 expect(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth)).toBe(true);
});
test('a hálózati manager összesítést lát, idegen raktári lefúrást nem',async({page})=>{
 await login(page,'managerNoLocal');await page.goto('/stock/statistics');await expect(page.locator('[data-business-scope]')).toContainText('Teljes raktárhálózat');
 expect(await page.content()).not.toContain(f.foreignName);expect((await page.request.get('/warehouses/'+f.foreign+'/floor-plan')).status()).toBe(404);
 expect((await page.request.get('/stock/statistics?scope=network&warehouse_id='+f.foreign)).status()).toBe(403);
});
test('tagság nélküli raktáros katalógusa nem mutat hamis készletet vagy használhatatlan hivatkozást',async({page})=>{
 await login(page,'noLocal');await page.goto('/products/'+f.product);await expect(page.locator('main')).toContainText('készletadat nélkül');await expect(page.getByRole('link',{name:'Raktári készlet',exact:true})).toHaveCount(0);
 expect((await page.request.get('/stock')).status()).toBe(403);
});
test('cache-visszatérés megtartja a jogos piszkozatot, visszavonás után friss jogosultságra vált',async({page})=>{
 await login(page,'manager');await page.goto('/products?search='+f.sku);const initial=await page.locator('meta[name="read-access"]').getAttribute('content');
 await page.evaluate(()=>{window.readDraft='megőrzött';window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true}));});
 await expect(page.locator('html')).not.toHaveClass(/read-access-checking/);expect(await page.evaluate(()=>window.readDraft)).toBe('megőrzött');
 let release;let intercepted;let calls=0;const held=new Promise(r=>release=r);const ready=new Promise(r=>intercepted=r);
 await page.route('**/read-access',async route=>{if(++calls>1){await route.continue();return;}const response=await route.fetch();intercepted();await held;try{await route.fulfill({response});}catch(error){if(!/already handled|closed|aborted/i.test(error.message))throw error;}});
 await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));await ready;
 await expect(page.locator('[data-app-topbar]')).toBeHidden();await expect(page.locator('main')).toBeHidden();
 execFileSync('php',['tests/Browser/business-read-fixture.php','revoke',String(f.users.manager.id)],{encoding:'utf8'});
 await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));release();
 await expect(page.locator('meta[name="read-access"]')).not.toHaveAttribute('content',initial);
 await expect(page.locator('main')).not.toContainText('Egységár');await expect(page.locator('main')).not.toContainText('531 927');
 expect((await page.request.get('/products/abc')).status()).toBe(403);
});

test('valódi Vissza és Előre navigálás sem adja vissza a visszavont értékadatot',async({page})=>{
 const g=JSON.parse(execFileSync('php',['tests/Browser/business-read-fixture.php'],{encoding:'utf8'}));
 await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(g.users.manager.email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);
 await page.goto('/products/'+g.product);await expect(page.locator('main')).toContainText('Egységár');await expect(page.locator('main')).toContainText('531 927');
 await page.goto('/profile');execFileSync('php',['tests/Browser/business-read-fixture.php','revoke',String(g.users.manager.id)],{encoding:'utf8'});
 await page.goBack();await expect(page).toHaveURL(new RegExp('/products/'+g.product+'$'));await expect(page.locator('main')).not.toContainText('Egységár');await expect(page.locator('main')).not.toContainText('531 927');await expect(page.locator('main')).toContainText('készletadat nélkül');
 await page.goForward();await expect(page).toHaveURL(/profile/);expect((await page.request.get('/products/abc')).status()).toBe(403);
});
