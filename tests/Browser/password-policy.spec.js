import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
async function admin(page) {
 await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill('warehouse-admin@example.test');await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/\/dashboard$/);
}
test('shared field toggles with keyboard and never shows new-secret rules on login',async({page})=>{
 await page.goto('/login');const input=page.getByLabel('Jelszó',{exact:true});
 await input.fill('test-only-input');
 const eye=page.getByRole('button',{name:/^Jelszó megjelenítése/});await eye.focus();await page.keyboard.press('Enter');
 await expect(input).toHaveAttribute('type','text');await expect(input).toBeFocused();
 await page.getByRole('button',{name:/^Jelszó elrejtése/}).click();await expect(input).toHaveAttribute('type','password');
 await expect(page.locator('[data-password-requirements]')).toHaveCount(0);
 expect(new URL(page.url()).pathname).toBe('/login');
});
test('temporary generation mode changes unicode feedback and clipboard fallbacks preserve no secret',async({page})=>{
 await admin(page);await page.goto('/users/create');
 await expect(page.getByRole('radio',{name:'E-mailes aktiválás – ajánlott',exact:true})).toBeChecked();
 await expect(page.locator('#temporary-password')).toBeDisabled();
 await page.getByRole('radio',{name:'Ideiglenes jelszó',exact:true}).check();
 const input=page.locator('#temporary-password');const confirmation=page.locator('#temporary-confirmation');
 await input.fill('😀'.repeat(14)+'x');await confirmation.fill('😀'.repeat(14)+'x');
 await expect(page.locator('#temporary-password-requirements')).toContainText('Jelenleg: 15.');
 await expect(page.locator('#temporary-confirmation-requirements')).toContainText('A két jelszó megegyezik.');
 await confirmation.fill('different');await expect(page.locator('#temporary-confirmation-requirements')).toContainText('még nem egyezik');
 await page.getByRole('button',{name:'Jelszó generálása',exact:true}).click();
 expect(await input.evaluate(el=>Array.from(el.value).length===24 && el.value===el.form.elements.password_confirmation.value)).toBe(true);
 await page.evaluate(()=>{Object.defineProperty(navigator,'clipboard',{value:{writeText:async()=>{}},configurable:true});});
 await page.getByRole('button',{name:'Másolás',exact:true}).click();await expect(page.getByText('A jelszót a vágólapra másoltuk.',{exact:true})).toBeVisible();
 await page.evaluate(()=>{Object.defineProperty(navigator,'clipboard',{value:undefined,configurable:true});document.execCommand=()=>false;});
 await page.getByRole('button',{name:'Másolás',exact:true}).click();await expect(page.getByText(/A másolást a böngésző nem engedte/)).toBeVisible();
 expect(await page.evaluate(()=>document.querySelectorAll('textarea').length)).toBe(0);
 await page.getByRole('radio',{name:'E-mailes aktiválás – ajánlott',exact:true}).check();
 expect(await input.evaluate(el=>el.value==='' && el.form.elements.password_confirmation.value==='')).toBe(true);
 await page.getByRole('radio',{name:'Ideiglenes jelszó',exact:true}).check();
 await page.setViewportSize({width:360,height:800});
 expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
});
test('the actual HTTP vhost security origin supports CSPRNG and the manual copy alternative',async({browser})=>{
 const context=await browser.newContext();
 try {
  await context.route('http://inventory-app.test/**',r=>r.fulfill({contentType:'text/html; charset=utf-8',body:'<!doctype html><html lang="hu"><body><input id="secret"><button id="copy">Másolás</button><p id="status" role="status"></p></body></html>'}));
  const page=await context.newPage();await page.goto('http://inventory-app.test/password-policy-origin-test');
  const source=readFileSync('resources/js/components/password-field.js','utf8');
  await page.addScriptTag({type:'module',content:source+'\nwindow.policyTools = {generateTemporaryPassword, copyPassword};'});
  await page.waitForFunction(()=>window.policyTools);
  const capabilities=await page.evaluate(()=>({secure:isSecureContext,crypto:typeof crypto?.getRandomValues==='function',length:window.policyTools.generateTemporaryPassword().length}));
  expect(capabilities).toEqual({secure:false,crypto:true,length:24});
  await page.evaluate(()=>{document.querySelector('#secret').value=window.policyTools.generateTemporaryPassword();document.execCommand=()=>false;document.querySelector('#copy').onclick=async()=>document.querySelector('#status').textContent=await window.policyTools.copyPassword(document.querySelector('#secret'));});
  await page.getByRole('button',{name:'Másolás',exact:true}).click();await expect(page.locator('#status')).toContainText('másold kézzel');
 } finally {await context.close();}
});

async function temporary(page) {
 await admin(page); await page.goto('/users/create');
 await page.getByRole('radio',{name:'Ideiglenes jelszó',exact:true}).check();
 return page.locator('#temporary-password');
}
test('contextual requirements do not truncate unicode or a pasted overlong password',async({page})=>{
 const input=await temporary(page);const help=page.locator('#temporary-password-requirements');
 await expect(help.getByText(/hosszú jelmondatot/)).toBeVisible();
 await expect(help.getByText(/Legfeljebb/)).not.toBeVisible();
 await expect(help.getByText(/két jelszó/)).not.toBeVisible();
 await input.fill('😀'.repeat(14)+'x');await expect(help).toContainText('Jelenleg: 15.');
 await input.fill('x'.repeat(924));await expect(help.getByText('Közel a felső határ: 924 / 1024 karakter.',{exact:true})).toBeVisible();
 await input.fill('😀'.repeat(1024));await expect(help.getByText('Elérted az 1024 karakteres felső határt.',{exact:true})).toBeVisible();
 await input.fill('😀'.repeat(1025));
 expect(await input.evaluate(el=>Array.from(el.value).length===1025 && !el.validity.valid)).toBe(true);
 await expect(help.getByText(/Túl hosszú jelszó: 1025/)).toBeVisible();
});
test('local policy prevents the review modal but a low strength score alone does not',async({page})=>{
 const input=await temporary(page);const confirmation=page.locator('#temporary-confirmation');
 await page.locator('#account-name').fill('Helyi ellenőrzés');await page.locator('#account-email').fill('local-check@example.test');
 const external=[];page.on('request',r=>{if(new URL(r.url()).origin!==new URL(page.url()).origin)external.push(r.resourceType());});
 for(const value of ['123456789012345','abababababababab','passwordpassword']) {
  await input.fill(value);await confirmation.fill(value);
  await expect(page.locator('[data-password-policy-error]')).toBeVisible();
  await page.getByRole('button',{name:'Felhasználó létrehozása',exact:true}).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();await expect(input).toBeFocused();
 }
 // Weak per estimator, but not a whole-string server-policy rejection.
 await input.fill('winterautumn2026');await confirmation.fill('winterautumn2026');
 await expect(page.locator('[data-password-strength]')).toContainText('Nagyon gyenge');
 await page.getByRole('button',{name:'Felhasználó létrehozása',exact:true}).click();
 const modal=page.getByRole('dialog');await expect(modal).toBeVisible();
 await expect(modal).toContainText('Helyi ellenőrzés');await expect(modal).toContainText('local-check@example.test');
 await expect(modal.locator('[data-account-issuance-summary]')).toContainText('Ideiglenes jelszó');
 await expect(modal).toContainText('az első bejelentkezéskor saját jelszót kell beállítania');
 expect(await modal.evaluate(el=>!el.textContent.includes(el.closest('form').elements.password.value))).toBe(true);
 expect(external).toHaveLength(0);
});
test('four strength labels and generated password update without stale copy notices',async({page})=>{
 const input=await temporary(page);const meter=page.locator('[data-password-strength]');
 for(const [sample,label] of [['passwordpassword','Nagyon gyenge'],['coffee2026!','Gyenge'],['abCdefghijk123','Közepes'],['purple silver coconut meadow','Erős']]) {
  await input.fill(sample);await expect(meter.locator('strong')).toHaveText(label);
 }
 await page.getByRole('button',{name:'Jelszó generálása',exact:true}).click();await expect(meter.locator('strong')).toHaveText('Erős');
 await expect(page.getByText(/24 karakteres ideiglenes jelszót generáltuk/)).toBeVisible();
 await input.fill('egy másik egyedi hosszú jelmondat');await expect(page.getByText(/24 karakteres ideiglenes jelszót generáltuk/)).not.toBeVisible();
 await page.evaluate(()=>{Object.defineProperty(navigator,'clipboard',{value:{writeText:async()=>{}},configurable:true});});
 await page.getByRole('button',{name:'Másolás',exact:true}).click();await expect(page.getByText('A jelszót a vágólapra másoltuk.',{exact:true})).toBeVisible();
 await expect(page.getByText('A jelszót a vágólapra másoltuk.',{exact:true})).not.toBeVisible({timeout:8000});
});
test('server password errors clear on delivery change while unrelated errors and values remain',async({page})=>{
 const input=await temporary(page);
 await page.locator('#account-name').fill('Megőrzött név');await page.locator('#account-email').fill('warehouse-admin@example.test');
 await input.fill('123456789012345');await page.locator('#temporary-confirmation').fill('123456789012345');
 // Deliberately bypass browser validation; the authoritative server must reject.
 await page.locator('form[x-data^="userForm"]').evaluate(form=>HTMLFormElement.prototype.submit.call(form));
 await expect(page.locator('#account-name')).toHaveValue('Megőrzött név');await expect(input).toHaveValue('');
 await expect(page.locator('[data-password-server-errors]').first()).toContainText('túl gyakori');
 const otherError=page.getByText(/e-mail.*már|már.*e-mail/i).first();await expect(otherError).toBeVisible();
 await page.getByRole('radio',{name:'E-mailes aktiválás – ajánlott',exact:true}).check();
 await expect(page.locator('[data-password-server-errors]').first()).toBeEmpty();await expect(otherError).toBeVisible();
 await expect(input).toBeDisabled();
 await page.locator('#account-email').fill('delivery-review@example.test');
 await page.getByRole('button',{name:'Felhasználó létrehozása',exact:true}).click();
 await expect(page.getByRole('dialog')).toContainText('A felhasználó e-mailben aktiváló hivatkozást kap.');
 await page.getByRole('dialog').getByRole('button',{name:'Mégse',exact:true}).press('Enter');
 await expect(page.getByRole('dialog')).not.toBeVisible();
 await page.setViewportSize({width:360,height:800});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
});
