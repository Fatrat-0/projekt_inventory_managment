import {test,expect} from '@playwright/test';
import {openModuleLink} from './module-navigation-helpers.js';
import {execFileSync} from 'node:child_process';
let f;
test.beforeAll(()=>{f=JSON.parse(execFileSync('php',['tests/Browser/access-overview-fixture.php'],{encoding:'utf8'}));});
async function login(page,email=f.admin) {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím',{exact:true}).fill(email);
    await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');
    await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();
    await expect(page).toHaveURL(/dashboard/);
}

test('a három felhasználói fül és a szerepkörkártyák pontos listákhoz vezetnek',async({page})=>{
    await login(page);await page.goto('/users?search=access&per_page=25&sort_by=name&sort_dir=asc');
    const nav=page.getByRole('navigation',{name:'Felhasználómodul nézetei'});
    await expect(nav.getByRole('link')).toHaveCount(3);
    await nav.getByRole('link',{name:'Szerepkörök',exact:true}).click();
    await expect(nav.getByRole('link',{name:'Szerepkörök',exact:true})).toHaveAttribute('aria-current','page');
    await expect(page.locator('[data-role-card]')).toHaveCount(3);
    expect(await page.locator('[data-role-overview]').innerText()).not.toContain(f.secretEmail);
    await nav.getByRole('link',{name:'Hozzáférések',exact:true}).click();
    await nav.getByRole('link',{name:'Felhasználólista',exact:true}).click();
    await expect(page).toHaveURL(/search=access/);await expect(page).toHaveURL(/per_page=25/);
    await nav.getByRole('link',{name:'Szerepkörök',exact:true}).click();
    await page.locator('[data-role-card="worker"]').click();
    const details=page.locator('[data-global-role-details="worker"]');
    const count=(await details.locator('[data-role-count="inactive"]').innerText()).match(/\((\d+)\)/)[1];
    await details.locator('[data-role-count="inactive"]').click();
    await expect(page).toHaveURL(/role=worker/);await expect(page).toHaveURL(/state=inactive/);
    await expect(page.locator('[data-listing-total]')).toHaveText(count+' találat');
});

test('a mátrix keresése, csoportszűrése és kibontása visszaállítható',async({page})=>{
    const errors=[];page.on('pageerror',e=>errors.push(e.message));
    await login(page);await page.goto('/users/roles');
    await page.locator('[data-role-compare]').click();
    const group=page.locator('[data-role-group="transport"]');const button=group.getByRole('button',{name:'Átmozgatások és fuvarok',exact:true});
    await expect(button).toHaveAttribute('aria-expanded','false');
    await page.locator('#role-search').fill('kitárolás');
    await expect(button).toHaveAttribute('aria-expanded','true');
    const picking=page.locator('[data-role-rule="tasks.pick"]');
    await expect(picking.locator('[data-role="manager"]')).toContainText('Feltételes jogosultság');
    await expect(picking).toContainText('forrásraktár');
    await page.locator('#role-group').selectOption('transport');
    await expect(page.locator('[data-role-group]:visible')).toHaveCount(1);
    await page.locator('#role-search').fill('biztosan nincs ilyen művelet');
    await expect(page.getByText('Nincs a keresésnek megfelelő jogosultsági szabály.',{exact:true})).toBeVisible();
    await page.locator('#role-search').fill('');await page.locator('#role-group').selectOption('');
    await expect(button).toHaveAttribute('aria-expanded','false');
    await page.getByRole('button',{name:'Összes kibontása',exact:true}).click();
    await expect(button).toHaveAttribute('aria-expanded','true');
    await page.getByRole('button',{name:'Összes összecsukása',exact:true}).click();
    await expect(button).toHaveAttribute('aria-expanded','false');
    await button.focus();await page.keyboard.press('Enter');await expect(button).toHaveAttribute('aria-expanded','true');
    await expect(page.locator('[data-local-capability]')).toHaveCount(5);
    const help=page.getByRole('button',{name:'Jogosultsági jelölések értelmezése',exact:true});
    await help.focus();await expect(page.locator('[data-context-help-panel]:popover-open')).toBeVisible();
    await page.keyboard.press('Escape');await expect(page.locator('[data-context-help-panel]:popover-open')).toHaveCount(0);
    expect(errors).toEqual([]);
});

for(const path of ['/users/create',()=>'/users/'+f.multi+'/edit']) {
test('a szerepkör-súgó új lapon megőrzi a mentetlen űrlapot '+String(path),async({page,context})=>{
    await login(page);await page.goto(typeof path==='function'?path():path);
    await page.locator('#account-name').fill('Mentetlen magyar név (Admin)');
    await page.locator('#account-email').fill('mentetlen@example.test');
    await page.locator('#account-role').selectOption('manager');
    await expect(page.locator('#account-role-help')).toContainText('felügyelői tagság');
    const opened=context.waitForEvent('page');await page.locator('[data-user-role-help-link]').click();
    const rolePage=await opened;await expect(rolePage).toHaveURL(/users\/roles/);await expect(rolePage.locator('h1')).toHaveText('Szerepkörök');await rolePage.close();
    await expect(page.locator('#account-name')).toHaveValue('Mentetlen magyar név (Admin)');
    await expect(page.locator('#account-email')).toHaveValue('mentetlen@example.test');
    await expect(page.locator('#account-role')).toHaveValue('manager');
});
}

test('az alapnézet és az egyedi mezőpreferenciák biztonságosan visszaállíthatók',async({page})=>{
    await login(page);await page.setViewportSize({width:1440,height:900});await page.goto('/users/access-overview?search='+f.token);
    await page.getByRole('button',{name:'Táblázatos nézet',exact:true}).click();
    const row=page.locator(`[data-access-warehouse="${f.one}"]`);
    await expect(row.locator('[data-listing-column="active_members"]')).toHaveText('2');
    await expect(row.locator('[data-listing-column="supervise"]')).toHaveText('0');
    await expect(row.locator('[data-listing-column="permissions"]')).toBeHidden();
    await page.evaluate(()=>localStorage.setItem(`inventory.user.${document.body.dataset.listingUser}.access-overview.columns`,JSON.stringify({members:true,permissions:true})));
    await page.reload();
    await expect(row.locator('[data-listing-column="members"]')).toBeVisible();
    await expect(row.locator('[data-listing-column="active_members"]')).toBeHidden();
    await expect(row.locator('[data-listing-column="permissions"]')).toBeVisible();
    await expect(row.locator('[data-listing-column="supervise"]')).toBeHidden();
    await page.evaluate(()=>localStorage.setItem(`inventory.user.${document.body.dataset.listingUser}.access-overview.columns`,JSON.stringify({active_members:false,inactive_members:true,request:true,supervise:false,members:true,permissions:true})));
    await page.reload();
    await expect(row.locator('[data-listing-column="members"]')).toBeHidden();
    await expect(row.locator('[data-listing-column="permissions"]')).toBeHidden();
    await expect(row.locator('[data-listing-column="inactive_members"]')).toBeVisible();
    await expect(row.locator('[data-listing-column="active_members"]')).toBeHidden();
    await expect(row.locator('[data-listing-column="request"]')).toBeVisible();
    await page.getByRole('button',{name:'Táblázat oszlopai',exact:true}).click();
    const panel=page.getByRole('dialog',{name:'Táblázat oszlopai',exact:true});
    await panel.locator('[data-column-key="permissions"]').check();
    await expect(panel.locator('[data-column-key="request"]')).not.toBeChecked();
    await panel.locator('[data-column-key="supervise"]').check();
    await expect(panel.locator('[data-column-key="permissions"]')).not.toBeChecked();
    await panel.getByRole('button',{name:'Alapbeállítások visszaállítása'}).click();await page.keyboard.press('Escape');
    await expect(row.locator('[data-listing-column="active_members"]')).toBeVisible();
    await expect(row.locator('[data-listing-column="permissions"]')).toBeHidden();
    await row.locator('[data-listing-column="supervise"] a').click();
    await expect(page).toHaveURL(/capability=supervise/);await expect(page).toHaveURL(new RegExp('warehouse='+f.one));
    await expect(page.locator('[data-listing-total]')).toHaveText('0 találat');
});

test('a szerepkörök és hozzáférések reszponzívak és alacsony ablakban is kezelhetők',async({page,browser})=>{
    await login(page);await page.goto('/users/roles');
    await page.locator('[data-role-compare]').click();
    await page.getByRole('button',{name:'Összes kibontása',exact:true}).click();
    for(const width of [320,375,768,1024,1440,2048]) {
        await page.setViewportSize({width,height:800});
        const overflow=await page.evaluate(()=>[...document.querySelectorAll('body *')].filter(el=>!el.closest('[role=region]')&&el.getBoundingClientRect().right>innerWidth+1&&el.getBoundingClientRect().width>0).slice(0,8).map(el=>({tag:el.tagName,id:el.id,cls:el.className,right:el.getBoundingClientRect().right})));
        expect(await page.evaluate(()=>document.documentElement.scrollWidth),JSON.stringify(overflow)).toBeLessThanOrEqual(width);
        const bounds=await page.locator('[data-role-card="worker"]').boundingBox();expect(bounds.width).toBeGreaterThan(0);
    }
    await page.setViewportSize({width:320,height:256});await page.evaluate(()=>document.documentElement.style.fontSize='24px');
    await page.locator('#role-search').fill('betárolás');
    await expect(page.locator('[data-role-rule="tasks.putaway"]')).toBeVisible();
    expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
    await (await openModuleLink(page.getByRole('navigation',{name:'Felhasználómodul nézetei'}),'Hozzáférések')).click();
    await page.evaluate(()=>document.documentElement.style.fontSize='24px');
    await page.getByRole('button',{name:'Kártyás nézet',exact:true}).click();await page.getByRole('button',{name:'Mezők',exact:true}).click();
    await expect(page.getByRole('dialog',{name:'Kártyák mezői',exact:true})).toBeVisible();
    await page.keyboard.press('Escape');
    const touchContext=await browser.newContext({hasTouch:true,viewport:{width:375,height:812}});const touch=await touchContext.newPage();
    try {await login(touch);await touch.goto('/users/roles');await touch.locator('[data-role-compare]').tap();await touch.getByRole('button',{name:'Összes kibontása',exact:true}).tap();await expect(touch.locator('[data-role-rule="tasks.pick"]')).toBeVisible();} finally {await touchContext.close();}
});

test('a nem adminisztrátor közvetlenül sem nyithatja meg a szerepköröket',async({page})=>{
    await login(page,f.worker);expect((await page.request.get('/users/roles')).status()).toBe(403);
    await expect(page.getByRole('link',{name:'Szerepkörök',exact:true})).toHaveCount(0);
});
