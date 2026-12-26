import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
let f,large;
test.beforeAll(()=>{
    f=JSON.parse(execFileSync('php',['tests/Browser/access-overview-fixture.php'],{encoding:'utf8'}));
    large=JSON.parse(execFileSync('php',['tests/Browser/user-module-fixture.php'],{encoding:'utf8'}));
});
async function login(page) {
    await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(f.admin);
    await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);
}
async function table(page) {await page.getByRole('button',{name:'Táblázatos nézet',exact:true}).click();}
const row=(page,id)=>page.locator(`[data-access-warehouse="${id}"]`);
const expanded=(page,id)=>page.locator('#access-table-details-'+id);

test('a raktári lista a zárt statisztikák előtt van, a részletek késleltetve töltődnek',async({page})=>{
    await login(page);await page.setViewportSize({width:1440,height:900});let requests=0;
    page.on('request',r=>{if(r.url().includes('/users/access-overview/warehouses/'))requests++;});
    await page.goto('/users/access-overview?search='+f.token);await table(page);
    await expect(page.locator('[data-warehouse-summary]')).toHaveCount(4);expect(requests).toBe(0);
    await expect(page.locator('[data-access-statistics]')).not.toHaveAttribute('open','');
    expect(await page.locator('#access-warehouse-list').evaluate(el=>Boolean(el.compareDocumentPosition(document.querySelector('[data-access-statistics]'))&Node.DOCUMENT_POSITION_FOLLOWING))).toBe(true);
    const button=row(page,f.one).getByRole('button',{name:/Raktári részletek:/});await expect(button).toHaveAttribute('aria-expanded','false');
    await button.click();const panel=expanded(page,f.one);
    await expect(panel.locator('[data-access-member]')).toHaveCount(3);expect(requests).toBe(1);
    await expect(panel.locator(`[data-access-member="${f.pending}"]`)).toContainText('Saját jelszó beállítására vár.');
    await expect(panel.locator(`[data-access-member="${f.inactive}"]`)).toContainText('nem használható hozzáférés');
    await expect(panel.locator(`[data-access-member="${f.adminId}"]`)).toHaveCount(0);
    await button.click();await expect(panel).toBeHidden();await expect(panel.locator('[data-access-member]')).toHaveCount(0);
    await button.click();await expect(panel.locator('[data-access-member]')).toHaveCount(3);expect(requests).toBe(2);
    const total=await page.locator('[data-warehouse-summary="total"] strong').innerText();
    await page.locator('[data-access-statistics] > summary').click();await page.locator('#access-chart-accounts').selectOption('inactive');
    await expect(page).toHaveURL(/accounts=inactive/);await expect(page.locator('[data-access-statistics]')).toHaveAttribute('open','');
    await expect(page.locator('[data-warehouse-summary="total"] strong')).toHaveText(total);
});

test('a hosszú raktári névsor lapozható és nem növeli korlátlanul a részleteket',async({page})=>{
    await login(page);await page.setViewportSize({width:1440,height:900});await page.goto('/users/access-overview?search='+encodeURIComponent(large.name));await table(page);
    await row(page,large.warehouse).getByRole('button',{name:/Raktári részletek:/}).click();const panel=expanded(page,large.warehouse);const url=page.url();
    await expect(panel.locator('[data-access-member]')).toHaveCount(10);await expect(panel.locator('[data-access-members-total]')).toHaveAttribute('data-access-members-total','23');
    expect((await panel.locator('ul').first().boundingBox()).height).toBeLessThanOrEqual(320);
    await panel.getByRole('link',{name:'További munkatársak',exact:true}).click();await expect(panel).toContainText('11–20 / 23 munkatárs');
    await panel.getByRole('link',{name:'További munkatársak',exact:true}).click();await expect(panel.locator('[data-access-member]')).toHaveCount(3);await expect(page).toHaveURL(url);
});

test('a bezárás és újranyitás után a régi válasz nem írja felül az aktuális névsort',async({page})=>{
    await login(page);await page.setViewportSize({width:1440,height:900});await page.goto('/users/access-overview?search='+f.token);await table(page);
    let first=true;
    await page.route('**/users/access-overview/warehouses/'+f.one,async route=>{
        if(first){first=false;await new Promise(r=>setTimeout(r,250));await route.fulfill({contentType:'text/html',body:'<p data-stale-roster>Elavult névsor</p>'}).catch(()=>{});}else await route.continue();
    });
    const button=row(page,f.one).getByRole('button',{name:/Raktári részletek:/});await button.click();await button.click();await button.click();
    await expect(expanded(page,f.one).locator('[data-access-member]')).toHaveCount(3);await page.waitForTimeout(300);
    await expect(expanded(page,f.one).locator('[data-stale-roster]')).toHaveCount(0);
    await button.click();await page.unroute('**/users/access-overview/warehouses/'+f.one);
    await page.route('**/users/access-overview/warehouses/'+f.one,r=>r.fulfill({status:403,body:'Tiltott'}));await button.click();
    await expect(expanded(page,f.one).getByRole('alert')).toContainText('ellenőrizd a hozzáférésedet');
    await expect(expanded(page,f.one).locator('[data-access-member]')).toHaveCount(0);
});

test('a katalógus kiválasztása, összehasonlítása és helyi szerepkörei megmaradnak frissítéskor',async({page})=>{
    const errors=[];page.on('pageerror',e=>errors.push(e.message));await login(page);await page.goto('/users/roles');
    await expect(page.locator('[data-role-card="admin"]')).toHaveAttribute('aria-pressed','true');await expect(page.locator('#role-comparison')).toBeHidden();
    await page.locator('[data-role-card="worker"]').click();await expect(page.locator('[data-global-role-details="worker"]')).toBeVisible();await expect(page.locator('[data-global-role-details="admin"]')).toBeHidden();
    await page.locator('[data-role-compare]').click();await expect(page.locator('#role-comparison')).toBeVisible();
    await expect(page.locator('[data-role-rule]')).toHaveCount(68);
    await page.locator('[data-role-compare]').click();await page.reload();await expect(page.locator('[data-role-card="worker"]')).toHaveAttribute('aria-pressed','true');await expect(page.locator('#role-comparison')).toBeHidden();
    await page.getByRole('tab',{name:'Globális szerepkörök',exact:true}).focus();await page.keyboard.press('ArrowRight');
    await expect(page.getByRole('tab',{name:'Helyi szerepkörök',exact:true})).toBeFocused();
    await page.locator('[data-local-role-card="receiving_operator"]').click();const local=page.locator('[data-local-role-details="receiving_operator"]');
    await expect(local.locator('[data-allowed="true"]')).toHaveCount(3);await expect(local.locator('[data-local-role-capability="pick"]')).toHaveAttribute('data-allowed','false');
    await page.locator('[data-role-compare]').click();await expect(page.getByRole('region',{name:'Helyi jogosultsági mátrix',exact:true})).toBeVisible();
    await page.reload();await expect(page.locator('[data-local-role-card="receiving_operator"]')).toHaveAttribute('aria-pressed','true');
    const selectedUrl=page.url();await page.goto('/users');await page.goBack();await expect(page).toHaveURL(selectedUrl);
    await expect(page.locator('[data-local-role-card="receiving_operator"]')).toHaveAttribute('aria-pressed','true');await expect(page.getByRole('region',{name:'Helyi jogosultsági mátrix',exact:true})).toBeVisible();
    expect(await page.locator('[data-role-overview]').innerText()).not.toMatch(/WarehouseMembership|RoleReference|(?:Controller|Policy)::|Szabály forrása|routes\/web\.php/);
    await page.locator('[data-local-role-details="receiving_operator"] [data-local-role-users]').click();await expect(page).toHaveURL(/local_role=receiving_operator/);expect(errors).toEqual([]);
});

test('a két oldal és a nyitott raktári részlet hét szélességen és nagy szöveggel kezelhető',async({page})=>{
    await login(page);
    for(const path of ['/users/roles','/users/access-overview']){
        await page.goto(path+(path.includes('access-overview')?'?search='+f.token:''));
        if(path.includes('access-overview')){await page.getByRole('button',{name:'Kártyás nézet',exact:true}).click();await page.locator(`[data-access-card="${f.one}"]`).getByRole('button',{name:/Raktári részletek:/}).click();await expect(page.locator('#access-card-details-'+f.one).locator('[data-access-member]')).toHaveCount(3);}
        for(const width of [320,375,640,768,1024,1440,1920]){await page.setViewportSize({width,height:800});expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);}
    }
    await page.setViewportSize({width:320,height:256});await page.evaluate(()=>document.documentElement.style.fontSize='24px');await page.getByRole('button',{name:'Mezők',exact:true}).click();await expect(page.getByRole('dialog',{name:'Kártyák mezői',exact:true})).toBeVisible();await page.keyboard.press('Escape');
});

test('üres raktárból is előkészíthető és a meglévő mentéssel rögzíthető a hozzárendelés',async({page})=>{
    await login(page);await page.setViewportSize({width:1440,height:900});await page.goto('/users/access-overview?search='+f.token);await table(page);
    await row(page,f.empty).getByRole('button',{name:/Raktári részletek:/}).click();const panel=expanded(page,f.empty);
    await expect(panel).toContainText('Nincs helyi munkatárs hozzárendelve.');await panel.locator('[data-start-assignment]').click();await expect(page).toHaveURL(new RegExp('assign_warehouse='+f.empty));
    await page.getByRole('button',{name:'Táblázatos nézet',exact:true}).click();await page.locator('#user-search').fill(f.worker);await page.locator('#user-search').press('Enter');await page.locator(`[data-listing-table] [data-assign-user="${f.bare}"]`).click();
    await expect(page.locator('[data-assignment-target]')).toBeVisible();const input=page.locator(`input[type="hidden"][name$="[warehouse_id]"][value="${f.empty}"]`);await expect(input).toHaveCount(1);
    const membership=page.locator(`[data-membership-warehouse="${f.empty}"]`);await membership.getByRole('checkbox',{name:/ – Igénylő$/}).check();
    await page.getByRole('button',{name:'Módosítások ellenőrzése',exact:true}).click();const dialog=page.getByRole('dialog',{name:'Fiók mentésének megerősítése',exact:true});await expect(dialog).toContainText('Új tagság');await expect(dialog).toContainText('Igénylő');
    await dialog.getByRole('button',{name:'Mentés megerősítése',exact:true}).click();await expect(page.getByText('Raktári hozzáférések',{exact:true})).toBeVisible();
    await page.goto('/users/access-overview?condition=with_active&search='+f.token);await table(page);await expect(row(page,f.empty).locator('[data-listing-column="active_members"]')).toHaveText('1');
});
