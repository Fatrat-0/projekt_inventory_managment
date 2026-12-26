import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
let f;
test.beforeAll(()=>{f=JSON.parse(execFileSync('php',['tests/Browser/access-overview-fixture.php'],{encoding:'utf8'}));});
async function login(page) {
    await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(f.admin);
    await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);
}
const defaults=['name','active_members','supervise','status','details'];
const row=(page,id,view)=>page.locator(`[data-access-${view==='table'?'warehouse':'card'}="${id}"]`);
async function fields(record) {return record.locator('[data-listing-column]:visible').evaluateAll(nodes=>nodes.map(el=>el.dataset.listingColumn));}

test('a friss alapnézet öt mezős, az egyéni és összesített régi választás nem vész el',async({page})=>{
    await login(page);await page.setViewportSize({width:1440,height:1000});await page.goto('/users/access-overview?search='+f.token);
    const cases=[
        {saved:null,expected:defaults},
        {saved:{active_members:true,supervise:true,request:true,pick:true,receive:true,operate:true},expected:[...defaults,'request','pick','receive','operate']},
        {saved:{members:true,permissions:true},expected:['name','status','details','members','permissions']},
        {saved:{members:true,permissions:true,inactive_members:true,request:true,supervise:false},expected:['name','active_members','status','details','inactive_members','request']},
    ];
    for(const entry of cases){
        await page.evaluate(saved=>{
            const key=`inventory.user.${document.body.dataset.listingUser}.access-overview.columns`;
            if(saved===null)localStorage.removeItem(key);else localStorage.setItem(key,JSON.stringify(saved));
        },entry.saved);await page.reload();
        for(const view of ['table','cards']){
            await page.getByRole('button',{name:view==='table'?'Táblázatos nézet':'Kártyás nézet',exact:true}).click();
            const record=row(page,f.empty,view);await expect(record).toBeVisible();await expect.poll(async()=>(await fields(record)).sort()).toEqual([...entry.expected].sort());
            await expect(page.locator('[data-access-preferences]')).toBeVisible({visible:entry.saved!==null});
            if(entry.saved===null && view==='cards')expect((await record.boundingBox()).height).toBeLessThan(280);
            if(entry.expected.includes('request'))await expect(record.locator('[data-listing-column="request"] a')).toHaveText('0');
            if(entry.expected.includes('permissions'))await expect(record.locator('[data-listing-column="permissions"] a')).toHaveCount(5);
        }
        if(entry.saved!==null){
            expect(await page.evaluate(()=>JSON.parse(localStorage.getItem(`inventory.user.${document.body.dataset.listingUser}.access-overview.columns`)))).toEqual(entry.saved);
            await page.getByRole('button',{name:'Kompakt alapnézet visszaállítása',exact:true}).click();
            await expect.poll(async()=>(await fields(row(page,f.empty,'cards'))).sort()).toEqual([...defaults].sort());await expect(page.locator('[data-access-preferences]')).toBeHidden();
            await page.reload();await expect.poll(async()=>(await fields(row(page,f.empty,'cards'))).sort()).toEqual([...defaults].sort());
        }
    }
    await row(page,f.empty,'cards').getByRole('button',{name:/Raktári részletek:/}).click();
    const detail=page.locator('#access-card-details-'+f.empty);await expect(detail).toContainText('Nincs helyi munkatárs hozzárendelve.');
    await expect(detail.locator('dl').first().locator('dd a')).toHaveCount(5);await expect(detail.locator('[data-start-assignment]')).toBeVisible();
    await expect(page.locator('[data-access-statistics]')).not.toHaveAttribute('open','');
});

test('a szerepkörök részletei váltáskor és visszanavigáláskor zártak, az összehasonlítás felül elérhető',async({page})=>{
    await login(page);await page.setViewportSize({width:1440,height:1000});await page.goto('/users/roles');
    const compare=page.locator('[data-role-compare]');await expect(compare).toHaveAttribute('aria-expanded','false');
    expect((await compare.boundingBox()).y).toBeLessThan((await page.locator('[data-role-card="admin"]').boundingBox()).y);
    for(const role of ['admin','manager','worker','admin']){
        await page.locator(`[data-role-card="${role}"]`).click();await expect(page.locator('[data-role-function-group][open]')).toHaveCount(0);
        const detail=page.locator(`[data-global-role-details="${role}"]`);await expect(detail.locator('[data-role-summary]')).toBeVisible();
        const first=detail.locator('[data-role-function-group]').first();await first.locator('summary').click();await expect(first).toHaveAttribute('open','');
        expect((await detail.locator('[data-role-count="total"]').boundingBox()).y).toBeLessThan((await first.boundingBox()).y);
    }
    await page.goto('/users');await page.goBack();await expect(page.locator('[data-role-card="admin"]')).toHaveAttribute('aria-pressed','true');await expect(page.locator('[data-role-function-group][open]')).toHaveCount(0);
    await compare.focus();await page.keyboard.press('Space');await expect(page.locator('#role-comparison')).toBeVisible();
    expect((await page.locator('#role-matrix-title').boundingBox()).y).toBeLessThan((await page.locator('[data-role-card="admin"]').boundingBox()).y);
    await page.locator('#role-search').fill('kitárolás');await expect(page.locator('[data-role-rule="tasks.pick"]')).toBeVisible();
    await page.getByRole('tab',{name:'Helyi szerepkörök',exact:true}).click();await expect(page.getByRole('region',{name:'Helyi jogosultsági mátrix',exact:true})).toBeVisible();
    await page.getByRole('tab',{name:'Globális szerepkörök',exact:true}).click();await expect(page.locator('#role-search')).toHaveValue('kitárolás');
    await compare.click();await expect(page.locator('#role-comparison')).toBeHidden();
});

test('a jelölések ikonok és akadálymentes szövegek, a feltételek és a helyi egyesülés megmarad',async({page})=>{
    await login(page);await page.goto('/users/roles?compare=1');
    await page.locator('#role-search').fill('kitárolási feladat');
    const cell=page.locator('[data-role-rule="tasks.pick"] [data-role="manager"]');
    await expect(cell.locator('[data-permission-mark="conditional"]')).toHaveAttribute('title','Feltételes jogosultság');
    await expect(cell.locator('.sr-only')).toHaveText('Feltételes jogosultság');await expect(cell.locator('.sr-only')).toHaveCSS('position','absolute');
    await expect(page.locator('[data-role-rule="tasks.pick"] th')).toContainText('forrásraktár');
    await page.getByRole('tab',{name:'Helyi szerepkörök',exact:true}).click();
    const matrix=page.getByRole('region',{name:'Helyi jogosultsági mátrix',exact:true});await expect(matrix.locator('td [data-permission-mark]')).toHaveCount(20);
    await expect(matrix.locator('[data-local-capability="pick"] [data-local-role="requester"] .sr-only')).toHaveText('Nem biztosítja');
    await expect(matrix.locator('[data-local-capability="pick"] [data-local-role="dispatch_operator"] .sr-only')).toHaveText('Engedélyezett');
    const help=page.getByRole('button',{name:'Felügyelet részletei',exact:true});await help.focus();await expect(page.locator('[data-context-help-panel]:popover-open')).toContainText('fuvartervezés');await page.keyboard.press('Escape');
    for(const width of [320,375,640,768,1024,1440,1920]){await page.setViewportSize({width,height:800});expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);}
    await page.setViewportSize({width:320,height:256});await page.evaluate(()=>document.documentElement.style.fontSize='24px');expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
    const detail=page.locator('[data-local-role-details="requester"]');await expect(detail.locator('[data-local-role-capability]')).toHaveCount(5);
    await expect(detail).toContainText('Más hozzárendelt szerepkör biztosíthatja');await expect(detail).not.toContainText('Biztosítja ezt a képességet');
});

test('az inaktiválás elkülönített, megerősítést kér, a saját utolsó admin védett marad',async({page})=>{
    await login(page);await page.goto('/users?search='+encodeURIComponent(f.worker));
    await page.getByRole('button',{name:/Műveletek:/}).click();const menu=page.getByRole('menu',{name:'Fiókműveletek',exact:true});
    const action=menu.getByRole('menuitem',{name:'Inaktiválás',exact:true});await expect(action).toHaveClass(/text-red-700/);
    expect(await action.evaluate(el=>el.previousElementSibling.getAttribute('role'))).toBe('separator');
    await action.click();const dialog=page.getByRole('dialog',{name:'Inaktiválás',exact:true});await expect(dialog).toContainText('a meglévő munkamenetek megszűnnek');
    await dialog.getByRole('button',{name:'Mégse',exact:true}).click();await expect(dialog).toBeHidden();
    await page.goto('/users?search='+encodeURIComponent(f.admin));await page.getByRole('button',{name:/Műveletek:/}).click();
    await expect(page.getByRole('menuitem',{name:'Inaktiválás',exact:true})).toHaveCount(0);await expect(page.getByRole('menu')).toContainText('Saját fiók');
});
