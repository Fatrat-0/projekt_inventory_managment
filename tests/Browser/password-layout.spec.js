import {test, expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {writeFileSync} from 'node:fs';
const fixture = kind => JSON.parse(execFileSync('php',['tests/Browser/password-layout-fixture.php',kind],{encoding:'utf8'}));
async function login(page,email='warehouse-admin@example.test') {
    await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(email);
    await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();
}
async function first(page) { const account=fixture('first');await login(page,account.email);await expect(page).toHaveURL(/elso-bejelentkezes/);return page.locator('[name=password]'); }
async function admin(page) { await login(page);await page.goto('/users/create');await page.getByRole('radio',{name:'Ideiglenes jelszó',exact:true}).check();return page.locator('#temporary-password'); }
async function geometry(input) {
    return input.evaluate(el=>{
        const form=el.form, rect=node=>{const r=node?.getBoundingClientRect();return r?{top:r.top,height:r.height}:null;};
        return {input:rect(el),confirmation:rect(form.elements.password_confirmation),meter:rect(form.querySelector('[data-password-strength]')),button:rect(form.querySelector('button[type=submit]')),card:rect(document.querySelector('[data-auth-card]')),logo:rect(document.querySelector('[data-auth-logo]')),scrollY};
    });
}
function stable(before,after) {
    for(const key of ['input','confirmation','meter','button','card','logo']) if(before[key]) for(const dimension of ['top','height']) expect(Math.abs(after[key][dimension]-before[key][dimension]),key+' '+dimension).toBeLessThanOrEqual(2);
    expect(Math.abs(after.scrollY-before.scrollY)).toBeLessThanOrEqual(2);
}
async function instrument(page,{delay=0,error=false}={}) {
    await page.addInitScript(({delay,error})=>{
        const Native=window.Worker;window.layoutWorkerRequests=0;
        window.Worker=class extends Native {
            set onmessage(handler){super.onmessage=event=>setTimeout(()=>handler(event),delay);}
            postMessage(data,...args){window.layoutWorkerRequests++;if(error){setTimeout(()=>this.onerror?.(new Event('error')),300);return;}return super.postMessage(data,...args);}
        };
    },{delay,error});
}
test('first password geometry stays fixed through debounce, focus, visibility, typing and confirmation',async({page})=>{
    await page.setViewportSize({width:1024,height:900});await instrument(page,{delay:400});
    const input=await first(page), meter=page.locator('[data-password-strength]'), confirmation=page.locator('[name=password_confirmation]');
    const initial=await geometry(input);await expect(meter.locator('strong')).toHaveText('Még nincs jelszó');
    await input.fill('e');await expect(meter).toHaveAttribute('aria-busy','true');stable(initial,await geometry(input));
    await input.fill('egy saját egyedi kerti jelmondat');stable(initial,await geometry(input));
    await expect(meter.locator('strong')).toHaveText('Erős');stable(initial,await geometry(input));
    const sent=await page.evaluate(()=>window.layoutWorkerRequests);
    await confirmation.focus();await input.focus();await input.blur();await input.focus();
    await page.getByRole('button',{name:'Jelszó megjelenítése · Saját jelszó',exact:true}).click();
    await page.getByRole('button',{name:'Jelszó elrejtése · Saját jelszó',exact:true}).click();
    await expect(meter.locator('strong')).toHaveText('Erős');expect(await page.evaluate(()=>window.layoutWorkerRequests)).toBe(sent);stable(initial,await geometry(input));
    await input.pressSequentially(' újabb',{delay:200});await expect(meter).toHaveAttribute('aria-busy','true');stable(initial,await geometry(input));
    await confirmation.fill('eltérő');stable(initial,await geometry(input));
    await confirmation.evaluate(el=>{el.value=el.form.elements.password.value;el.dispatchEvent(new Event('input',{bubbles:true}));});
    await expect(page.locator('[data-password-confirmation]')).toContainText('A két jelszó megegyezik.');stable(initial,await geometry(input));
    // Same-length password-manager replacement without an input event is detected on focus.
    const beforeAutofill=await page.evaluate(()=>window.layoutWorkerRequests);
    await input.evaluate(el=>{el.value='m'+el.value.slice(1);el.dispatchEvent(new FocusEvent('focusin',{bubbles:true}));});
    await expect.poll(()=>page.evaluate(()=>window.layoutWorkerRequests)).toBeGreaterThan(beforeAutofill);
    await input.fill('');await expect(meter.locator('strong')).toHaveText('Még nincs jelszó');stable(initial,await geometry(input));
    await page.waitForTimeout(600);await expect(meter.locator('strong')).toHaveText('Még nincs jelszó');
});
test('slow dictionary load and worker failure keep the reserved geometry',async({page})=>{
    await page.setViewportSize({width:768,height:1024});await instrument(page,{error:true});
    await page.route(/password-strength\.worker.*\.js$/,async route=>{await new Promise(r=>setTimeout(r,350));await route.continue();});
    const input=await first(page),before=await geometry(input);await input.fill('egy saját egyedi kerti jelmondat');
    await expect(page.locator('[data-password-strength]')).toHaveAttribute('aria-busy','true');stable(before,await geometry(input));
    await expect(page.locator('[data-password-strength] strong')).toHaveText('Nem érhető el');stable(before,await geometry(input));
    await input.fill('');await expect(page.locator('[data-password-strength] strong')).toHaveText('Még nincs jelszó');stable(before,await geometry(input));
});
test('generation, copy status and issue mode changes preserve account fields and geometry',async({page})=>{
    await page.setViewportSize({width:1536,height:864});const input=await admin(page);
    await page.locator('#account-name').fill('Elrendezési próba');await page.locator('#account-email').fill('layout@example.test');
    const before=await geometry(input);await page.getByRole('button',{name:'Jelszó generálása',exact:true}).click();
    await expect(page.locator('[data-password-strength] strong')).toHaveText('Erős');stable(before,await geometry(input));
    await page.evaluate(()=>{Object.defineProperty(navigator,'clipboard',{value:{writeText:async()=>{}},configurable:true});});
    await page.getByRole('button',{name:'Másolás',exact:true}).click();await expect(page.getByText('A jelszót a vágólapra másoltuk.',{exact:true})).toBeVisible();stable(before,await geometry(input));
    await expect(page.getByText('A jelszót a vágólapra másoltuk.',{exact:true})).not.toBeVisible({timeout:8000});stable(before,await geometry(input));
    const accountBefore=await page.locator('[data-account-details]').boundingBox();const scroll=await page.evaluate(()=>scrollY);
    await page.getByRole('radio',{name:'E-mailes aktiválás – ajánlott',exact:true}).check();
    await expect(input).toHaveValue('');await expect(page.locator('#account-name')).toHaveValue('Elrendezési próba');
    const accountAfter=await page.locator('[data-account-details]').boundingBox();expect(Math.abs(accountBefore.y-accountAfter.y)).toBeLessThanOrEqual(2);expect(await page.evaluate(()=>scrollY)).toBe(scroll);
    await page.getByRole('radio',{name:'Ideiglenes jelszó',exact:true}).check();await expect(input).toHaveValue('');
});
test('custom password feedback suppresses its native bubble and keeps other required checks and modal validation',async({page})=>{
    const input=await admin(page);await page.locator('#account-name').fill('Érvényességi próba');await page.locator('#account-email').fill('validity-layout@example.test');
    await input.fill('123456789012345');await page.locator('#temporary-confirmation').fill('123456789012345');
    await input.evaluate(el=>{window.layoutInvalidPrevented=false;el.addEventListener('invalid',e=>{window.layoutInvalidPrevented=e.defaultPrevented;});});
    await page.getByRole('button',{name:'Felhasználó létrehozása',exact:true}).click();await expect(input).toBeFocused();
    expect(await page.evaluate(()=>window.layoutInvalidPrevented)).toBe(true);await expect(page.getByRole('dialog')).not.toBeVisible();
    await page.getByRole('button',{name:'Jelszó generálása',exact:true}).click();await page.locator('#account-name').fill('');
    await page.getByRole('button',{name:'Felhasználó létrehozása',exact:true}).click();await expect(page.locator('#account-name')).toBeFocused();await expect(page.getByRole('dialog')).not.toBeVisible();
    await page.locator('#account-name').fill('Érvényességi próba');await page.locator('#account-email').press('Enter');await expect(page.getByRole('dialog')).toBeVisible();
    await input.evaluate(el=>{el.value='123456789012345';el.dispatchEvent(new Event('input',{bubbles:true}));});
    await page.getByRole('dialog').getByRole('button',{name:'Mentés megerősítése',exact:true}).click();await expect(page.getByRole('dialog')).not.toBeVisible();await expect(input).toBeFocused();
});
test('activation, forced setting and normal reset reuse stable cards without duplicate hints',async({browser})=>{
    for(const kind of ['invite','forced','reset']) {
        const f=fixture(kind),context=await browser.newContext({viewport:{width:1024,height:900}});
        try {const page=await context.newPage();await page.goto(f.path);const input=page.locator('[name=password]');
            const before=await geometry(input);await input.fill('egy saját egyedi kerti jelmondat');await expect(page.locator('[data-password-strength] strong')).toHaveText('Erős');stable(before,await geometry(input));
            await page.locator('[name=password_confirmation]').fill('eltérő');stable(before,await geometry(input));
            expect(await page.locator('[data-password-length] p').count()).toBe(1);
            await expect(page.locator('[data-auth-card]')).toBeVisible();
        }finally{await context.close();}
    }
});
test('profile confirmation owns match feedback and does not move after estimation',async({page})=>{
    const account=fixture('ready');await login(page,account.email);await page.goto('/profile/jelszo');
    const input=page.locator('#update_password_password');await input.scrollIntoViewIfNeeded();const before=await geometry(input);
    await input.fill('egy saját egyedi kerti jelmondat');await expect(page.locator('[data-password-strength] strong')).toHaveText('Erős');stable(before,await geometry(input));
    const confirmation=page.locator('#update_password_password_confirmation');await confirmation.fill('eltérő');
    await expect(page.locator('[data-password-confirmation]')).toContainText('még nem egyezik');
    expect(await page.locator('[data-password-confirmation]').evaluate(el=>el.getBoundingClientRect().top>=el.closest('[data-password-field]').querySelector('input').getBoundingClientRect().bottom)).toBe(true);
});
test('account layout adapts to actual content width with both sidebar states, long memberships and enlarged text',async({page})=>{
    const extra=fixture('warehouses');await login(page);const rows=[];
    for(const [width,height]of[[1920,1080],[1536,864],[1440,900],[1366,768],[1280,720],[1024,768],[768,1024],[390,844]]) {
        await page.setViewportSize({width,height});
        for(const collapsed of [false,true]) {
            await page.evaluate(value=>localStorage.setItem('inventory.sidebar.collapsed',String(value)),collapsed);await page.goto('/users/create');
            for(const mode of ['link','temporary']) {
                await page.getByRole('radio',{name:mode==='link'?'E-mailes aktiválás – ajánlott':'Ideiglenes jelszó',exact:true}).check();
                if(mode==='temporary') await expect(page.locator('#temporary-password')).toBeVisible();
                const measure=await page.locator('[data-account-form]').evaluate(form=>{const r=form.getBoundingClientRect(),left=form.querySelector('[data-account-details]').getBoundingClientRect(),right=form.querySelector('[data-account-delivery]').getBoundingClientRect();return{formHeight:r.height,scrollNeeded:Math.max(0,document.documentElement.scrollHeight-innerHeight),columns:Math.abs(left.top-right.top)<2&&right.left>left.right?2:1,overflow:document.documentElement.scrollWidth>innerWidth};});
                expect(measure.overflow).toBe(false);rows.push({width,height,collapsed,mode,...measure});writeFileSync('storage/framework/testing/9e23/layout-responsive.json',JSON.stringify(rows));
                if(width>=1440) expect(measure.scrollNeeded,JSON.stringify({width,height,collapsed,mode})).toBeLessThanOrEqual(2);
            }
        }
    }
    await page.setViewportSize({width:1440,height:900});await page.goto('/users/create');
    await page.locator('[data-account-form]').evaluate((form,ids)=>{const state=Alpine.$data(form);for(const id of ids){state.add(String(id));state.memberships.at(-1).roles=['requester','dispatch_operator','receiving_operator','supervisor'];}},extra.ids);
    await expect(page.locator('input[name*="warehouse_id"]')).toHaveCount(3);
    for(const percent of [125,200]) {
        await page.evaluate(value=>document.documentElement.style.fontSize=16*value/100+'px',percent);
        expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
        await page.getByRole('button',{name:'Felhasználó létrehozása',exact:true}).scrollIntoViewIfNeeded();
        await expect(page.getByRole('button',{name:'Felhasználó létrehozása',exact:true})).toBeInViewport();
        await expect(page.getByRole('button',{name:'Felhasználó létrehozása',exact:true})).toBeEnabled();
    }
    writeFileSync('storage/framework/testing/9e23/layout-responsive.json',JSON.stringify(rows));
});
