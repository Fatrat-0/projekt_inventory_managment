import {test, expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
async function login(page,email='warehouse-admin@example.test') {
    await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(email);
    await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();
}
async function temporary(page) {await login(page);await page.goto('/users/create');await page.getByRole('radio',{name:'Ideiglenes jelszó',exact:true}).check();return page.locator('#temporary-password');}
async function first(page) {
    const account=JSON.parse(execFileSync('php',['tests/Browser/password-layout-fixture.php','first'],{encoding:'utf8'}));
    await login(page,account.email);await expect(page).toHaveURL(/elso-bejelentkezes/);return page.locator('[name=password]');
}
test('late clipboard rejection cannot copy replacement text or restore a notice after mode change',async({page})=>{
    const input=await temporary(page);await page.getByRole('button',{name:'Jelszó generálása',exact:true}).click();
    await page.evaluate(()=>{
        window.clipboardOperations=[];window.fallbackCopies=0;
        Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:()=>new Promise((resolve,reject)=>window.clipboardOperations.push({resolve,reject}))}});
        document.execCommand=()=>{window.fallbackCopies++;return false;};
    });
    await page.getByRole('button',{name:'Másolás',exact:true}).click();await input.fill('egy másik önálló kerti jelmondat');
    await page.evaluate(()=>window.clipboardOperations[0].reject(new Error('Test permission denied')));
    await expect(page.locator('[data-password-notice] [role=status]')).toBeEmpty();expect(await page.evaluate(()=>window.fallbackCopies)).toBe(0);
    await page.getByRole('button',{name:'Másolás',exact:true}).click();await page.getByRole('radio',{name:'E-mailes aktiválás – ajánlott',exact:true}).check();
    await page.evaluate(()=>window.clipboardOperations[1].reject(new Error('Test permission denied')));
    await page.getByRole('radio',{name:'Ideiglenes jelszó',exact:true}).check();await expect(input).toHaveValue('');
    await expect(page.locator('[data-password-notice] [role=status]')).toBeEmpty();expect(await page.evaluate(()=>window.fallbackCopies)).toBe(0);
});
test('two overlapping copy operations keep only the latest operation status',async({page})=>{
    await temporary(page);await page.getByRole('button',{name:'Jelszó generálása',exact:true}).click();
    await page.evaluate(()=>{window.clipboardOperations=[];window.fallbackCopies=0;Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:()=>new Promise((resolve,reject)=>window.clipboardOperations.push({resolve,reject}))}});document.execCommand=()=>{window.fallbackCopies++;return false;};});
    const copy=page.getByRole('button',{name:'Másolás',exact:true});await copy.click();await copy.click();
    await page.evaluate(()=>window.clipboardOperations[1].resolve());
    await expect(page.getByText('A jelszót a vágólapra másoltuk.',{exact:true})).toBeVisible();
    await page.evaluate(()=>window.clipboardOperations[0].reject(new Error('Test permission denied')));
    await expect(page.getByText('A jelszót a vágólapra másoltuk.',{exact:true})).toBeVisible();expect(await page.evaluate(()=>window.fallbackCopies)).toBe(0);
});
test('late error from a terminated worker leaves the replacement worker and mobile layout intact',async({page})=>{
    await page.setViewportSize({width:390,height:844});
    const input=await first(page),meter=page.locator('[data-password-strength]');
    await input.fill('egy saját egyedi kerti jelmondat');await expect(meter.locator('strong')).toHaveText('Erős');
    await input.evaluate(el=>{window.retiredWorkerError=Alpine.$data(el.closest('[data-password-field]')).worker.onerror;});
    await input.fill('');await input.fill('egy másik önálló kerti jelmondat');await expect(meter.locator('strong')).toHaveText('Erős');
    const before=await meter.boundingBox();await page.evaluate(()=>window.retiredWorkerError(new Event('error')));
    await expect(meter.locator('strong')).toHaveText('Erős');const after=await meter.boundingBox();
    expect(Math.abs(after.y-before.y)).toBeLessThanOrEqual(2);expect(Math.abs(after.height-before.height)).toBeLessThanOrEqual(2);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
});
test('silent password-manager edit while a result is pending never displays the old result',async({page})=>{
    await page.addInitScript(()=>{
        const Native=window.Worker;window.edgeWorkerRequests=0;
        window.Worker=class extends Native {
            set onmessage(handler){super.onmessage=event=>setTimeout(()=>handler(event),600);}
            postMessage(data,...args){window.edgeWorkerRequests++;super.postMessage(data,...args);}
        };
    });
    const input=await first(page),meter=page.locator('[data-password-strength]');
    await input.fill('egy saját egyedi kerti jelmondat');await expect.poll(()=>page.evaluate(()=>window.edgeWorkerRequests)).toBe(1);
    await input.evaluate(el=>el.value='123456789012345');
    await expect.poll(()=>page.evaluate(()=>window.edgeWorkerRequests)).toBe(2);
    await expect(meter).toHaveAttribute('aria-busy','true');await expect(meter.locator('strong')).toHaveText('Számítás folyamatban…');
    await expect(page.locator('[data-password-policy-error]')).toContainText('túl gyakori');
    await expect(meter.locator('strong')).toHaveText('Nagyon gyenge');expect(await input.evaluate(el=>el.validity.customError)).toBe(true);
});
test('required feedback survives editing another field and BFCache restoration resets its presentation',async({page})=>{
    const input=await first(page),current=page.locator('[name=current_password]');
    await current.fill('browser-test-password');await page.getByRole('button',{name:'Jelszó mentése',exact:true}).click();
    const error=page.locator('[data-password-policy-error]');await expect(error).toHaveText('Add meg az új jelszót.');
    await current.fill('másik fiktív jelenlegi jelszó');await expect(error).toHaveText('Add meg az új jelszót.');
    await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));
    await expect(error).toBeEmpty();await expect(input).toHaveValue('');await expect(current).toHaveValue('');
    await expect(page.locator('[data-password-strength] strong')).toHaveText('Még nincs jelszó');
    expect(await input.evaluate(el=>el.validity.customError)).toBe(false);await expect(input).toHaveAttribute('aria-invalid','false');
});
