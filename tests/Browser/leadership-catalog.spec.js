import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
let f;
test.beforeAll(()=>{f=fixture();});
function fixture(){return JSON.parse(execFileSync('php',['tests/Browser/leadership-catalog-fixture.php'],{encoding:'utf8'}));}
async function login(page,key,data=f){await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(data.users[key].email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);}

for(const role of ['admin','manager','worker','noLocal']) test('közös súgó és összehasonlítás, adminadat nélkül: '+role,async({page})=>{
 const errors=[];page.on('pageerror',e=>errors.push(e.message));await login(page,role);
 await page.locator('[data-account-menu] summary').click();await page.getByRole('link',{name:'Szerepkörök és jogosultságok',exact:true}).click();
 await expect(page.getByRole('heading',{name:'Szerepkörök és jogosultságok',exact:true})).toBeVisible();
 await expect(page.locator('[data-role-count],[data-local-role-users]')).toHaveCount(0);
 await expect(page.locator('[data-own-access]')).toContainText(role==='admin'?'globális hozzáférésed':role==='worker'?f.homeName:'Nincs érvényes raktári hozzárendelésed');
 expect(await page.locator('[data-role-overview]').innerText()).not.toContain(f.foreignName);
 await page.locator('[data-role-compare]').click();await page.locator('#role-search').fill('Járműtörzs');
 await expect(page.locator('[data-role-rule="vehicles.write"]:visible [data-role="manager"]')).toHaveAttribute('data-permission','allowed');
 await page.getByRole('tab',{name:'Helyi szerepkörök',exact:true}).focus();await page.keyboard.press('Enter');
 await expect(page.locator('[data-local-role-card]')).toHaveCount(4);await page.locator('[data-local-role-card="supervisor"]').click();
 await expect(page.locator('[data-local-role-details="supervisor"]')).toContainText('Felügyelet');
 await page.goto('/profile');await page.goBack();await expect(page.getByRole('tab',{name:'Helyi szerepkörök',exact:true})).toHaveAttribute('aria-selected','true');await page.goForward();await expect(page).toHaveURL(/profile/);
 expect(errors).toEqual([]);
});

test('tagság nélküli raktárvezető létrehoz és szerkeszt, idegen fuvar nélkül',async({page})=>{
 await login(page,'manager');await page.goto('/atmozgatasok/jarmuvek');
 await expect(page.getByRole('navigation',{name:'Átmozgatások modul'}).getByRole('link',{name:'Fuvarok és szállítmányok'})).toHaveCount(0);
 await page.getByRole('button',{name:'Új jármű',exact:true}).click();const modal=page.getByRole('dialog',{name:'Új jármű',exact:true});
 const name='C teszt jármű '+Date.now();await modal.getByLabel('Megnevezés',{exact:true}).fill(name);await modal.getByRole('button',{name:'Jármű mentése',exact:true}).click();await expect(modal).not.toBeVisible();
 await page.getByRole('searchbox',{name:'Jármű keresése',exact:true}).fill(name);const row=page.locator('[data-vehicle-id]:visible').filter({hasText:name});await expect(row).toHaveCount(1);
 await row.getByRole('button',{name:/Műveletek:/}).click();await page.getByRole('menuitem',{name:'Szerkesztés',exact:true}).click();
 const editor=page.getByRole('dialog',{name:'Jármű szerkesztése',exact:true});await editor.getByLabel('Megnevezés',{exact:true}).fill(name+' módosítva');await editor.getByRole('button',{name:'Jármű mentése',exact:true}).click();await expect(editor).not.toBeVisible();await expect(row).toContainText('módosítva');
 const related=await page.request.get(`/shipment-plans/vehicles/${f.vehicle.id}/shipments`);expect(related.status()).toBe(200);expect((await related.json()).data).toEqual([]);
 expect((await page.request.get('/users')).status()).toBe(403);
});

test('helyi névsor csak raktárvezetői felügyelettel, adatszivárgás nélkül',async({page})=>{
 await login(page,'supervisor');await page.setViewportSize({width:2560,height:1000});await page.goto(`/warehouses/${f.home}`);await page.getByRole('link',{name:'Munkatársak',exact:true}).click();
 await expect(page.locator('[data-coworker]')).toHaveCount(4);await expect(page.locator('[data-coworker-total="usable"]')).toHaveText('3');
 expect(await page.content()).not.toContain(f.privateEmail);expect(await page.content()).not.toContain(f.foreignName);
 await expect(page.getByRole('link',{name:'Hozzárendelések kezelése az adminisztrációban'})).toHaveCount(0);
 await page.getByLabel('Név keresése',{exact:true}).fill(f.member);await page.getByLabel('Helyi szerepkör',{exact:true}).selectOption('receiving_operator');await page.getByRole('button',{name:'Szűrés',exact:true}).click();await expect(page.locator('[data-coworker]')).toHaveCount(1);
 const details=page.locator('[data-coworker] summary');await details.focus();await page.keyboard.press('Enter');await expect(page.locator('[data-coworker]')).toContainText('Belső áthelyezés');
 expect((await page.request.get(`/warehouses/${f.foreign}/munkatarsak`)).status()).toBe(404);
 await page.goto('/profile');await page.goBack();await expect(page.getByLabel('Név keresése',{exact:true})).toHaveValue(f.member);
});

test('raktáros felügyelő nem kap névsort és járműírást',async({page})=>{
 await login(page,'worker');await page.goto(`/warehouses/${f.home}`);await expect(page.getByRole('link',{name:'Munkatársak',exact:true})).toHaveCount(0);
 expect((await page.request.get(`/warehouses/${f.home}/munkatarsak`,{headers:{Accept:'application/json'}})).status()).toBe(403);
 await page.goto('/atmozgatasok/jarmuvek');await expect(page.getByRole('button',{name:'Új jármű',exact:true})).toHaveCount(0);
});

test('tagság nélküli kategóriakatalógus, mentett mezők és dinamikus keresés',async({page})=>{
 await login(page,'noLocal');await page.goto('/categories?search='+encodeURIComponent(f.category));
 await expect(page.locator('main')).toContainText(f.category);await expect(page.locator('main')).not.toContainText('Minimumok');await expect(page.getByRole('link',{name:'Statisztika',exact:true})).toHaveCount(0);
 await expect(page.getByRole('link',{name:'+ Új kategória',exact:true})).toHaveCount(0);expect(await page.content()).not.toContain('987654');
 await page.evaluate(()=>localStorage.setItem(`inventory.user.${document.body.dataset.listingUser}.categories.columns`,JSON.stringify({counts:false,minimums:true})));await page.reload();
 await expect(page.locator('[data-listing-table] [data-listing-column="counts"]').first()).toBeHidden();await expect(page.locator('[data-listing-column="minimums"]')).toHaveCount(0);
 const input=page.getByRole('combobox',{name:'Kategóriák keresése',exact:true});await input.fill('biztosan nincs ilyen');await input.fill(f.category);await expect(page.getByRole('option').filter({hasText:f.category})).toBeVisible();
 await page.getByRole('option').filter({hasText:f.category}).click();await expect(page).toHaveURL(new RegExp('category_id='+f.categoryId));
 await page.locator('[data-listing-table]:visible').getByRole('link',{name:f.category,exact:true}).click();await expect(page).toHaveURL(/products\?category_id=/);await page.goBack();await expect(page.locator('main')).toContainText(f.category);
});

test('súgó és névsor érintéses méretben sem lóg ki',async({page})=>{
 await login(page,'supervisor');await page.setViewportSize({width:320,height:256});
 for(const path of ['/szerepkor-sugo',`/warehouses/${f.home}/munkatarsak`,'/categories']) {
  await page.goto(path);expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
 }
 await page.goto('/szerepkor-sugo');await page.getByRole('tab',{name:'Helyi szerepkörök',exact:true}).click();await page.locator('[data-local-role-card="supervisor"]').click();await expect(page.locator('[data-local-role-details="supervisor"]')).toBeVisible();
 for(const path of ['/szerepkor-sugo',`/warehouses/${f.home}/munkatarsak`,'/categories']) {
  await page.goto(path);await page.addStyleTag({content:'html { font-size:24px; }'});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
 }
});

test('későn visszatérő olvasási válasz és visszavonás nem mutat régi saját tagságot',async({page})=>{
 const data=fixture();await login(page,'supervisor',data);await page.goto('/szerepkor-sugo');await expect(page.locator('[data-own-access]')).toContainText(data.homeName);
 let release,started;const gate=new Promise(r=>release=r),ready=new Promise(r=>started=r);
 await page.route('**/read-access',async route=>{const response=await route.fetch();started();await gate;try{await route.fulfill({response});}catch(error){if(!/already handled|closed|aborted/i.test(error.message))throw error;}});
 await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));await ready;await expect(page.locator('main')).toBeHidden();
 execFileSync('php',['tests/Browser/leadership-catalog-fixture.php','revoke',String(data.users.supervisor.id)],{encoding:'utf8'});
 await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));release();await expect(page.locator('main')).toBeVisible();await expect(page.locator('[data-own-access]')).not.toContainText(data.homeName);await expect(page.locator('[data-own-access]')).toContainText('Nincs érvényes');
 expect((await page.request.get(`/warehouses/${data.home}/munkatarsak`)).status()).toBe(404);
});

test.describe('Érintéses közös és helyi súgó',()=>{
 test.use({hasTouch:true,viewport:{width:375,height:740}});
 test('a súgó fülei és a helyi képességek érintéssel is kezelhetők',async({page})=>{
  await login(page,'supervisor');await page.locator('[data-account-menu] summary').tap();await page.getByRole('link',{name:'Szerepkörök és jogosultságok',exact:true}).tap();
  await page.getByRole('tab',{name:'Helyi szerepkörök',exact:true}).tap();await page.locator('[data-local-role-card="receiving_operator"]').tap();await expect(page.locator('[data-local-role-details="receiving_operator"]')).toBeVisible();
  await page.goto(`/warehouses/${f.home}/munkatarsak`);const member=page.locator('[data-coworker]').filter({hasText:f.member});await member.locator('summary').tap();await expect(member.locator('details')).toHaveAttribute('open','');await expect(member.locator('ul')).toContainText('Átvétel');
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
 });
});
