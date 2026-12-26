import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {writeFileSync} from 'node:fs';
let f;
const fixture=(...args)=>JSON.parse(execFileSync('php',['tests/Browser/membership-matrix-fixture.php',...args.map(String)],{encoding:'utf8'}));
test.beforeAll(()=>{f=fixture('seed');});
async function login(page,email='warehouse-admin@example.test') {await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(email);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();}
async function create(page) {await login(page);await page.goto('/users/create');}
const record=(page,w)=>page.locator(`[data-membership-warehouse="${w.id}"]`);
const box=(page,w,label)=>record(page,w).getByRole('checkbox',{name:w.name+' – '+label,exact:true});
async function add(page,w){const picker=page.getByRole('combobox',{name:'Raktár hozzáadása',exact:true});await picker.fill(w.name);await page.getByRole('option',{name:w.name,exact:true}).click();await expect(record(page,w)).toBeVisible();}

test('mouse toggles retain focus without duplicate rings; keyboard has one visible focus indicator',async({page})=>{
    await login(page);await page.goto('/users/'+f.target+'/edit');
    const stored=fixture('inspect',f.target),w=f.warehouses[0];
    const supervisor=box(page,w,'Felügyelő');
    const initial=await supervisor.isChecked();
    const focusStyle=control=>control.evaluate(el=>{const input=getComputedStyle(el),label=getComputedStyle(el.closest('label'));return{focused:document.activeElement===el,visible:el.matches(':focus-visible'),inputShadow:input.boxShadow,inputOutline:input.outlineStyle,labelOutline:label.outlineStyle,labelWidth:label.outlineWidth,labelShadow:label.boxShadow,labelHeight:el.closest('label').getBoundingClientRect().height};});
    for(let i=0;i<6;i++){
        await supervisor.click();await expect(supervisor).toBeChecked({checked:i%2===0?!initial:initial});
        expect(await focusStyle(supervisor)).toMatchObject({focused:true,visible:false,inputShadow:'none',inputOutline:'none',labelOutline:'none',labelShadow:'none'});
    }
    for(const name of ['Igénylő','Kitároló','Átvevő','Felügyelő']){
        const control=box(page,w,name),checked=await control.isChecked();
        await control.click();await expect(control).toBeChecked({checked:!checked});await expect(control).toBeFocused();
        await control.click();await expect(control).toBeChecked({checked});await expect(control).toBeFocused();
    }
    for(const width of [1536,390]){
        await page.setViewportSize({width,height:864});
        const first=box(page,w,'Igénylő'),second=box(page,w,'Kitároló');
        await first.click();await first.click();await first.press('Tab');await expect(second).toBeFocused();
        await page.keyboard.press('Shift+Tab');await expect(first).toBeFocused();
        expect(await focusStyle(first)).toMatchObject({focused:true,visible:true,inputShadow:'none',inputOutline:'none',labelOutline:'solid',labelWidth:'2px',labelShadow:'none'});
        expect((await focusStyle(first)).labelHeight).toBeGreaterThanOrEqual(44);
        const checked=await first.isChecked();await first.press('Space');await expect(first).toBeChecked({checked:!checked});await expect(first).toBeFocused();
        await first.press('Space');await expect(first).toBeChecked({checked});await expect(first).toBeFocused();
    }
    await page.getByLabel('Globális szerepkör',{exact:true}).selectOption('admin');
    for(const input of await record(page,w).getByRole('checkbox').all())await expect(input).toBeDisabled();
    await page.getByLabel('Globális szerepkör',{exact:true}).selectOption('worker');
    await expect(page.getByText('Mentetlen módosítások.',{exact:true})).toBeHidden();
    expect(fixture('inspect',f.target)).toEqual(stored);
});

test('details keep their label, action geometry and persisted roles unchanged when opened and closed',async({page})=>{
    await login(page);await page.goto('/users/'+f.target+'/edit');const stored=fixture('inspect',f.target);
    const row=record(page,f.warehouses[0]),details=row.getByRole('button',{name:/Tagság részletei/});
    const geometry=()=>row.evaluate(el=>{const r=el.querySelector('[role="row"]'),buttons=r.querySelectorAll('button'),a=buttons[0].getBoundingClientRect(),b=buttons[1].getBoundingClientRect();return{height:r.getBoundingClientRect().height,width:a.width,removeX:b.x,removeY:b.y};});
    for(const width of [1536,1440,1366,390]){
        await page.setViewportSize({width,height:900});await details.scrollIntoViewIfNeeded();
        const before=await geometry();
        for(let i=0;i<4;i++){
            await details.click();await expect(details).toHaveAttribute('aria-expanded',i%2===0?'true':'false');
            await expect(details).toHaveText('Részletek');
            await expect(details.locator('svg')).toHaveClass(i%2===0?/rotate-180/:/^(?!.*rotate-180)/);
            const after=await geometry();for(const key of ['height','width','removeX','removeY'])expect(Math.abs(after[key]-before[key])).toBeLessThanOrEqual(2);
            await expect(page.locator('#'+await details.getAttribute('aria-controls'))).toBeVisible({visible:i%2===0});
        }
    }
    await expect(page.getByText('Mentetlen módosítások.',{exact:true})).toBeHidden();expect(fixture('inspect',f.target)).toEqual(stored);
});
test('one matrix state edits independent roles, blocks duplicates and keeps details tied to warehouse identity',async({page})=>{
    await page.setViewportSize({width:1536,height:864});await create(page);
    await expect(page.getByRole('table',{name:'Raktári jogosultságok szerkesztése'})).not.toBeVisible();
    await add(page,f.warehouses[0]);await expect(page.locator('[data-membership-error-summary]')).toContainText('1 raktári');
    await expect(page.getByRole('button',{name:'Felhasználó létrehozása',exact:true})).toBeDisabled();
    expect(await page.getByRole('columnheader').evaluateAll(cells=>cells.every(el=>el.scrollWidth<=el.clientWidth+1))).toBe(true);
    await box(page,f.warehouses[0],'Felügyelő').check();await expect(box(page,f.warehouses[0],'Igénylő')).not.toBeChecked();
    await add(page,f.warehouses[1]);await box(page,f.warehouses[1],'Kitároló').check();await box(page,f.warehouses[1],'Átvevő').check();
    await expect(box(page,f.warehouses[0],'Felügyelő')).toBeChecked();
    await page.getByRole('combobox',{name:'Raktár hozzáadása',exact:true}).fill(f.warehouses[0].name);await expect(page.getByRole('option',{name:f.warehouses[0].name,exact:true})).toHaveCount(0);
    await page.getByRole('combobox',{name:'Raktár hozzáadása',exact:true}).fill('');await page.getByRole('combobox',{name:'Raktár hozzáadása',exact:true}).press('Escape');
    const details=record(page,f.warehouses[1]).getByRole('button',{name:'Tagság részletei · '+f.warehouses[1].name,exact:true});await details.click();await expect(details).toHaveAttribute('aria-expanded','true');
    await expect(record(page,f.warehouses[1]).getByRole('group')).toContainText('Több szerepkör is megadja');
    await record(page,f.warehouses[0]).getByRole('button',{name:'Tagság eltávolítása · '+f.warehouses[0].name,exact:true}).click();
    await expect(details).toHaveAttribute('aria-expanded','true');await expect(box(page,f.warehouses[1],'Átvevő')).toBeChecked();
    await page.setViewportSize({width:390,height:844});await expect(box(page,f.warehouses[1],'Kitároló')).toBeVisible();await expect(details).toHaveAttribute('aria-expanded','true');
    await page.setViewportSize({width:1536,height:864});
    const data=await page.locator('[data-account-form]').evaluate(form=>[...new FormData(form).entries()].filter(([name])=>name.startsWith('memberships[')));
    expect(data).toEqual([['memberships[0][warehouse_id]',String(f.warehouses[1].id)],['memberships[0][roles][]','dispatch_operator'],['memberships[0][roles][]','receiving_operator']]);
    expect(await page.evaluate(()=>{const ids=[...document.querySelectorAll('[id]')].map(e=>e.id);return ids.length===new Set(ids).size;})).toBe(true);
});
test('shared help and details are keyboard accessible and opening them is not a data change',async({page})=>{
    await login(page);await page.goto('/users/'+f.target+'/edit');const dirty=page.getByText('Mentetlen módosítások.',{exact:true});await expect(dirty).toBeHidden();
    const summary=page.locator('[data-membership-help] summary');await summary.focus();await summary.press('Enter');await expect(page.locator('[data-membership-help]')).toHaveAttribute('open','');
    await expect(page.locator('[data-membership-help]')).toContainText('jogosultságai összeadódnak');
    const details=record(page,f.warehouses[0]).getByRole('button',{name:'Tagság részletei · '+f.warehouses[0].name,exact:true});await details.focus();await details.press('Enter');await expect(details).toHaveAttribute('aria-expanded','true');await expect(dirty).toBeHidden();
    await box(page,f.warehouses[0],'Kitároló').check();await expect(dirty).toBeVisible();await box(page,f.warehouses[0],'Kitároló').uncheck();await expect(dirty).toBeHidden();
    await expect(page.getByRole('radio',{name:'Ideiglenes jelszó',exact:true})).toHaveCount(0);
});
test('existing and assignment edits persist exact selected roles and admin read-only roles submit only once',async({page})=>{
    await login(page);await page.goto('/users/'+f.target+'/edit#raktari-tagsagok');
    await box(page,f.warehouses[0],'Átvevő').check();
    await page.getByRole('button',{name:'Módosítások ellenőrzése',exact:true}).click();const modal=page.getByRole('dialog');
    await expect(modal).toContainText(f.warehouses[0].name);await expect(modal.locator('[data-membership-review]')).toContainText(f.warehouses[1].name);await expect(modal.locator('[data-membership-review]')).toContainText('Felügyelő');await expect(modal).toContainText('Átvevő');
    await modal.getByRole('button',{name:'Mentés megerősítése',exact:true}).click();await expect(page).toHaveURL(new RegExp('/users/'+f.target+'$'));
    const stored=fixture('inspect',f.target);expect(stored.memberships).toEqual([{id:f.warehouses[0].id,roles:['receiving_operator','requester']},{id:f.warehouses[1].id,roles:['supervisor']}]);
    await page.getByRole('link',{name:'Tagságok szerkesztése',exact:true}).click();await expect(box(page,f.warehouses[0],'Átvevő')).toBeChecked();
    await page.getByLabel('Globális szerepkör',{exact:true}).selectOption('admin');await expect(box(page,f.warehouses[0],'Átvevő')).toBeDisabled();
    const values=await page.locator('[data-account-form]').evaluate(form=>[...new FormData(form).entries()].filter(([key])=>key.startsWith('memberships[')));
    expect(values.filter(([key])=>key.endsWith('[roles][]'))).toHaveLength(3);
    await page.getByLabel('Globális szerepkör',{exact:true}).selectOption('worker');await expect(box(page,f.warehouses[0],'Átvevő')).toBeChecked();
});
test('multiple missing roles stay visible outside collapsed details and can be resolved without auto-selection',async({page})=>{
    await create(page);await add(page,f.warehouses[2]);await add(page,f.warehouses[3]);
    for(const w of f.warehouses.slice(2,4)){await expect(record(page,w).getByText('Válassz legalább egy helyi szerepkört, vagy távolítsd el a tagságot.',{exact:true})).toBeVisible();await expect(record(page,w).getByRole('checkbox',{checked:true})).toHaveCount(0);}
    await expect(page.locator('[data-membership-error-summary]')).toContainText('2 raktári');
    await box(page,f.warehouses[2],'Igénylő').check();await record(page,f.warehouses[3]).getByRole('button',{name:'Tagság eltávolítása · '+f.warehouses[3].name,exact:true}).click();
    await expect(page.locator('[data-membership-error-summary]')).not.toBeVisible();await expect(page.getByRole('button',{name:'Felhasználó létrehozása',exact:true})).toBeEnabled();
});
test('stretch cards and compact memberships support eight viewports, sidebars, 0 to 10 rows and enlarged text',async({page})=>{
    await login(page);const measurements=[];
    for(const [width,height]of[[1920,1080],[1536,864],[1440,900],[1366,768],[1280,720],[1024,768],[768,1024],[390,844]]){
        await page.setViewportSize({width,height});
        for(const collapsed of [false,true]){
            await page.evaluate(value=>localStorage.setItem('inventory.sidebar.collapsed',String(value)),collapsed);await page.goto('/users/create');
            for(const mode of ['link','temporary']){
                await page.getByRole('radio',{name:mode==='link'?'E-mailes aktiválás – ajánlott':'Ideiglenes jelszó',exact:true}).check();
                if(mode==='temporary')await expect(page.locator('#temporary-password')).toBeVisible();
                const g=await page.locator('[data-account-workspace]').evaluate(el=>{const a=el.querySelector('[data-account-details]').getBoundingClientRect(),b=el.querySelector('[data-account-delivery]').getBoundingClientRect();return{columns:Math.abs(a.top-b.top)<2&&b.left>a.right?2:1,top:Math.abs(a.top-b.top),height:Math.abs(a.height-b.height),width:Math.abs(a.width-b.width),overflow:document.documentElement.scrollWidth>innerWidth};});
                expect(g.overflow).toBe(false);if(g.columns===2){expect(g.top).toBeLessThanOrEqual(2);expect(g.height).toBeLessThanOrEqual(2);expect(g.width).toBeLessThanOrEqual(2);}
            }
        }
    }
    await page.setViewportSize({width:1536,height:864});await page.goto('/users/create');
    for(const count of [1,2,5,10]){
        await page.locator('[data-account-form]').evaluate((form,ids)=>{const s=Alpine.$data(form);s.memberships=[];for(const id of ids){s.add(String(id));s.memberships.at(-1).roles=['requester','dispatch_operator','receiving_operator','supervisor'];}},f.warehouses.slice(0,count).map(w=>w.id));
        await expect(page.locator('[data-membership-warehouse]')).toHaveCount(count);await page.waitForTimeout(100);
        measurements.push({count,...await page.locator('[data-membership-editor]').evaluate(el=>({membershipHeight:el.getBoundingClientRect().height,formHeight:el.closest('form').getBoundingClientRect().height}))});
    }
    writeFileSync('storage/framework/testing/9e23/matrix-measurements.json',JSON.stringify(measurements));
    await page.getByRole('radio',{name:'E-mailes aktiválás – ajánlott',exact:true}).check();
    await page.getByLabel('Teljes név',{exact:true}).fill('Soktagságos mátrix próba');await page.getByLabel('E-mail-cím',{exact:true}).fill('matrix-many-'+Date.now()+'@example.test');
    await page.getByRole('button',{name:'Felhasználó létrehozása',exact:true}).click();
    const modal=page.getByRole('dialog');await expect(modal).toBeVisible();for(const w of f.warehouses.slice(0,10))await expect(modal).toContainText(w.name);
    expect(await modal.evaluate(el=>el.scrollHeight>el.clientHeight)).toBe(true);await modal.press('Escape');await expect(modal).not.toBeVisible();
    for(const size of [125,200]){
        await page.evaluate(percent=>document.documentElement.style.fontSize=16*percent/100+'px',size);expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
        await page.getByRole('button',{name:'Felhasználó létrehozása',exact:true}).scrollIntoViewIfNeeded();await expect(page.getByRole('button',{name:'Felhasználó létrehozása',exact:true})).toBeInViewport();
    }
});

test('admin mode does not validate its hidden warehouse search and returning to worker restores selection validation',async({page})=>{
    await create(page);await page.getByLabel('Teljes név',{exact:true}).fill('Admin keresési próba');await page.getByLabel('E-mail-cím',{exact:true}).fill('matrix-admin-search@example.test');
    const picker=page.getByRole('combobox',{name:'Raktár hozzáadása',exact:true});await picker.fill('be nem választott raktár');
    await page.getByLabel('Globális szerepkör',{exact:true}).selectOption('admin');
    expect(await page.locator('[data-account-form]').evaluate(form=>form.checkValidity())).toBe(true);
    await page.getByRole('button',{name:'Felhasználó létrehozása',exact:true}).click();await expect(page.getByRole('dialog')).toBeVisible();await page.getByRole('dialog').press('Escape');
    await page.getByLabel('Globális szerepkör',{exact:true}).selectOption('worker');await expect(picker).toHaveValue('be nem választott raktár');
    expect(await picker.evaluate(el=>el.validity.customError)).toBe(true);await page.locator('[data-membership-editor] [data-autocomplete-clear]').click();
    expect(await page.locator('[data-account-form]').evaluate(form=>form.checkValidity())).toBe(true);
});
