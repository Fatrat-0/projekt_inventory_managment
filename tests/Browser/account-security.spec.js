import { createServer } from 'node:net';
import { request as httpRequest } from 'node:http';
import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';

const fixture = (...args) => {
    const result = execFileSync('php', ['tests/Browser/account-security-fixture.php', ...args.map(String)], {encoding:'utf8'});
    return result ? JSON.parse(result) : null;
};
const decode = value => value.replace(/=\r?\n/g, '').replace(/(?:=[0-9A-F]{2})+/gi, bytes => Buffer.from(bytes.replaceAll('=',''), 'hex').toString('utf8'));
let sink;
let smtpDelay = 0;
const messages = [];
test.beforeAll(async () => {
    sink = createServer(socket => {
        let pending = '', data = false, lines = [];
        socket.write('220 isolated.test ESMTP\r\n');
        socket.on('data', chunk => {
            pending += chunk.toString();
            while (pending.includes('\r\n')) {
                const end = pending.indexOf('\r\n'), line = pending.slice(0,end); pending = pending.slice(end+2);
                if (data) {
                    if (line === '.') { messages.push(decode(lines.join('\r\n'))); lines=[]; data=false; setTimeout(()=>socket.write('250 accepted\r\n'),smtpDelay); }
                    else lines.push(line.replace(/^\.\./,'.'));
                } else if (/^(EHLO|HELO)/i.test(line)) socket.write('250 isolated.test\r\n');
                else if (/^DATA/i.test(line)) { data=true; socket.write('354 send data\r\n'); }
                else if (/^QUIT/i.test(line)) { socket.end('221 bye\r\n'); }
                else socket.write('250 ok\r\n');
            }
        });
    });
    await new Promise(resolve => sink.listen(0,'127.0.0.1',resolve));
    fixture('smtp', sink.address().port);
});
test.afterAll(async () => { fixture('smtp-off'); if(sink) await new Promise(resolve => sink.close(resolve)); });
async function login(page,email='warehouse-admin@example.test',remember=false) {
    await page.goto('/login'); await page.getByLabel('E-mail-cím',{exact:true}).fill(email);
    await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');
    if(remember){await expect(page.locator('[name=remember]')).toHaveCount(0);await page.locator('form').evaluate(form=>{const input=document.createElement('input');input.type='hidden';input.name='remember';input.value='1';form.append(input);});}
    await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();
    await expect(page).toHaveURL(/\/dashboard$/);
}
for(const state of ['ready','pending']) test(`inline force-reset sends real isolated SMTP mail for ${state} account`,async({page,browser})=>{
    const target=fixture('create',state), before=fixture('inspect',target.id), mailBefore=messages.length;
    const worker=await browser.newContext();
    try {
        let remembered;
        if(state==='ready') {
            await login(await worker.newPage(),target.email,true);
            remembered=(await worker.storageState()).cookies;
            expect(remembered.some(cookie=>cookie.name.startsWith('remember_web_'))).toBe(false);
        }
        await login(page); await page.goto('/users/'+target.id);
        await page.getByRole('button',{name:'Jelszóváltoztatás kikényszerítése',exact:true}).click();
        const dialog=page.getByRole('dialog',{name:'Biztonsági jelszócsere megerősítése',exact:true});
        await expect(dialog).toContainText(target.email);
        await dialog.getByLabel('Indok',{exact:true}).selectOption('administrator_request');
        await dialog.getByLabel('Saját adminisztrátori jelszó',{exact:true}).fill('browser-test-password');
        await dialog.getByRole('button',{name:'Mégse',exact:true}).click();
        expect(fixture('inspect',target.id).force_events).toBe(0); expect(messages.length).toBe(mailBefore);
        await page.getByRole('button',{name:'Jelszóváltoztatás kikényszerítése',exact:true}).click();
        await expect(dialog.getByLabel('Saját adminisztrátori jelszó',{exact:true})).toHaveValue('');
        await dialog.getByLabel('Indok',{exact:true}).selectOption('administrator_request');
        await dialog.getByLabel('Saját adminisztrátori jelszó',{exact:true}).fill('incorrect-admin-password');
        await dialog.getByRole('button',{name:'Jelszócsere kikényszerítése',exact:true}).click();
        await expect(page.getByText('A saját adminisztrátori jelszavad hibás.',{exact:true})).toBeVisible();
        expect(fixture('inspect',target.id).force_events).toBe(0); expect(messages.length).toBe(mailBefore);
        await dialog.getByLabel('Saját adminisztrátori jelszó',{exact:true}).fill('browser-test-password');
        await dialog.getByRole('button',{name:'Jelszócsere kikényszerítése',exact:true}).click();
        await expect(page).toHaveURL(new RegExp('/users/'+target.id+'$'));
        await expect(page.getByText('Biztonsági jelszóbeállítás szükséges',{exact:true})).toBeVisible();
        expect(messages.length).toBe(mailBefore+1);
        const after=fixture('inspect',target.id);
        expect(after).toMatchObject({forced:true,version:before.version+1,actions:2,force_events:1,purpose:'forced_password',delivery:'accepted',old_token_valid:false});
        const mail=messages.at(-1);
        expect(mail.includes('text/plain')).toBe(true); expect(mail.includes('text/html')).toBe(true);
        expect(mail.includes('Új jelszó beállítása')).toBe(true);
        expect(mail.includes('Laravel')).toBe(false); expect(mail.includes('<img')).toBe(false);
        if(state==='ready') {
            expect((await worker.request.get('/dashboard',{maxRedirects:0})).headers().location.endsWith('/login')).toBe(true);
            const stale=await browser.newContext({storageState:{cookies:remembered,origins:[]}});
            try { expect((await stale.request.get('/dashboard',{maxRedirects:0})).headers().location.endsWith('/login')).toBe(true); } finally {await stale.close();}
        }
        const path=mail.match(/\/fiokmuvelet\/[A-Za-z0-9]{64}/)?.[0];
        expect(Boolean(path)).toBe(true);
        const guest=await browser.newContext();
        try {
            const action=await guest.newPage(); await action.goto(path);
            await expect(action.getByRole('heading',{name:'Biztonsági jelszó beállítása',exact:true})).toBeVisible();
            await action.getByLabel('Új jelszó',{exact:true}).fill('new-browser-security-password');
            await action.getByLabel('Új jelszó megerősítése',{exact:true}).fill('new-browser-security-password');
            await action.getByRole('button',{name:'Új jelszó beállítása',exact:true}).click();
            await expect(action).toHaveURL(/\/login$/);
        } finally {await guest.close();}
    } finally {await worker.close();}
});
test('mobile inline confirmation fits and verified profile shows positive feedback',async({page})=>{
    const target=fixture('create','pending');
    await page.setViewportSize({width:375,height:812}); await login(page);
    await page.goto('/users/'+target.id); await page.getByRole('button',{name:'Jelszóváltoztatás kikényszerítése',exact:true}).click();
    const dialog=page.getByRole('dialog'); await expect(dialog).toBeVisible();
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await page.keyboard.press('Escape'); await expect(dialog).not.toBeVisible();
    await page.goto('/profile'); await expect(page.getByText('E-mail-cím hitelesítve.',{exact:true})).toBeVisible();
});


test('expired forced link is recovered independently and old sessions remain revoked',async({page,browser})=>{
    const target=fixture('create','ready');
    const worker=await browser.newContext(), guest=await browser.newContext();
    try {
        await login(await worker.newPage(),target.email,true);
        const remembered=(await worker.storageState()).cookies;
        expect(remembered.some(cookie=>cookie.name.startsWith('remember_web_'))).toBe(false);
        await login(page); await page.goto('/users/'+target.id);
        await page.getByRole('button',{name:'Jelszóváltoztatás kikényszerítése',exact:true}).click();
        const dialog=page.getByRole('dialog',{name:'Biztonsági jelszócsere megerősítése',exact:true});
        await dialog.getByLabel('Indok',{exact:true}).selectOption('compromised');
        await dialog.getByLabel('Saját adminisztrátori jelszó',{exact:true}).fill('browser-test-password');
        const mailBefore=messages.length;
        await dialog.getByRole('button',{name:'Jelszócsere kikényszerítése',exact:true}).click();
        await expect(page.getByText('Biztonsági jelszóbeállítás szükséges',{exact:true})).toBeVisible();
        expect(messages.length).toBe(mailBefore+1);
        const oldPath=messages.at(-1).match(/\/fiokmuvelet\/[A-Za-z0-9]{64}/)?.[0];
        expect(Boolean(oldPath)).toBe(true);
        const future=new Date(Date.now()+61*60000).toISOString().replace(/\.\d{3}Z$/,'Z');
        await guest.addCookies([{name:'inventory_browser_test_time',value:future,url:test.info().project.use.baseURL}]);
        const recovery=await guest.newPage(); await recovery.goto(oldPath);
        await expect(recovery.getByRole('heading',{name:'A hivatkozás lejárt vagy érvénytelen',exact:true})).toBeVisible();
        expect((await recovery.locator('main, body').first().innerText()).includes(target.email)).toBe(false);
        await recovery.getByRole('link',{name:'Új hivatkozás igénylése',exact:true}).click();
        await expect(recovery).toHaveURL(/\/forgot-password$/);
        await recovery.getByLabel('E-mail-cím',{exact:true}).fill(target.email);
        const beforeRecovery=messages.length;
        await recovery.getByRole('button',{name:'Helyreállítási hivatkozás kérése',exact:true}).click();
        await expect(recovery.getByText('Ha a megadott e-mail-címhez tartozó fiók jogosult a hozzáférés helyreállítására, elküldjük a szükséges hivatkozást.',{exact:true})).toBeVisible();
        await expect.poll(()=>messages.length).toBe(beforeRecovery+1);
        const mail=messages.at(-1);
        expect(mail.includes('Új jelszó beállítása')).toBe(true);
        const newPath=mail.match(/\/fiokmuvelet\/[A-Za-z0-9]{64}/)?.[0];
        expect(Boolean(newPath && newPath!==oldPath)).toBe(true);
        expect(fixture('inspect',target.id).forced).toBe(true);
        expect((await worker.request.get('/dashboard',{maxRedirects:0})).headers().location.endsWith('/login')).toBe(true);
        await recovery.goto(newPath);
        await recovery.getByLabel('Új jelszó',{exact:true}).fill('independent-recovery-password');
        await recovery.getByLabel('Új jelszó megerősítése',{exact:true}).fill('independent-recovery-password');
        await recovery.getByRole('button',{name:'Új jelszó beállítása',exact:true}).click();
        await expect(recovery).toHaveURL(/\/login$/);
        await recovery.getByLabel('E-mail-cím',{exact:true}).fill(target.email);
        await recovery.getByLabel('Jelszó',{exact:true}).fill('independent-recovery-password');
        await recovery.getByRole('button',{name:'Bejelentkezés',exact:true}).click();
        await expect(recovery).toHaveURL(/\/dashboard$/);
        const stale=await browser.newContext({storageState:{cookies:remembered,origins:[]}});
        try {expect((await stale.request.get('/dashboard',{maxRedirects:0})).headers().location.endsWith('/login')).toBe(true);} finally{await stale.close();}
        const another=await guest.newPage(); await another.goto(oldPath);
        await expect(another.getByRole('heading',{name:'A hivatkozás lejárt vagy érvénytelen',exact:true})).toBeVisible();
        await another.goto(newPath);
        await expect(another.getByRole('heading',{name:'A hivatkozás lejárt vagy érvénytelen',exact:true})).toBeVisible();
    } finally {await worker.close();await guest.close();}
});

test('root logout and browser history keep the protected page inaccessible on mobile',async({page})=>{
    await page.setViewportSize({width:375,height:812});
    await page.goto('/'); await expect(page).toHaveURL(/\/login$/);
    await expect(page.getByRole('link',{name:'Hozzáférés helyreállítása',exact:true})).toBeVisible();
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await login(page); await page.goto('/'); await expect(page).toHaveURL(/\/dashboard$/);
    const csrf=await page.locator('meta[name=csrf-token]').getAttribute('content');
    const logout=await page.request.post('/logout',{headers:{'X-CSRF-TOKEN':csrf},maxRedirects:0});
    expect(new URL(logout.headers().location).pathname).toBe('/login');
    await page.goto('/login'); await expect(page.getByText('Sikeresen kijelentkeztél.',{exact:true})).toBeVisible();
    await page.goBack(); await page.reload(); await expect(page).toHaveURL(/\/login$/);
    await page.goForward(); await page.goto('/dashboard'); await expect(page).toHaveURL(/\/login$/);
});


test('public recovery has identical responses and measures delayed SMTP timing without exposing secrets',async({page,context})=>{
    const target=fixture('create','ready');
    await page.goto('/forgot-password');
    const csrf=await page.locator('[name=_token]').getAttribute('value');
    const cookie=(await context.cookies()).map(c=>c.name+'='+c.value).join('; ');
    async function probe(email) {
        const body=new URLSearchParams({_token:csrf,email}).toString();
        const started=performance.now();
        return await new Promise((resolve,reject)=>{
            const req=httpRequest(new URL('/forgot-password',test.info().project.use.baseURL),{method:'POST',headers:{Cookie:cookie,'Content-Type':'application/x-www-form-urlencoded','Content-Length':Buffer.byteLength(body)}},res=>{
                const headers=Math.round(performance.now()-started); let text='';
                res.on('data',chunk=>text+=chunk.toString());
                res.on('end',()=>resolve({status:res.statusCode,location:new URL(res.headers.location).pathname,length:res.headers['content-length'],headers,complete:Math.round(performance.now()-started),text}));
            }); req.on('error',reject);req.end(body);
        });
    }
    smtpDelay=1000;
    try {
        const known=await probe(target.email);
        // Drain the single-worker test server before the next independent sample; queue occupancy is a documented residual channel.
        await page.request.get('/login');
        const unknown=await probe('unknown-recovery@example.test');
        expect(known.status).toBe(302);expect(unknown.status).toBe(302);
        expect(known.location).toBe('/forgot-password');expect(unknown.location).toBe('/forgot-password');
        expect(known.text===unknown.text).toBe(true);
        expect(Number(known.length)).toBe(Buffer.byteLength(known.text));
        expect(known.length).toBe(unknown.length);
        console.log(JSON.stringify({recoveryTimingMs:{smtpDelay:1000,knownHeaders:known.headers,knownComplete:known.complete,unknownHeaders:unknown.headers,unknownComplete:unknown.complete}}));
    } finally {smtpDelay=0;}
});


test('original invitation and self-service continuation use different mail copy and weak secrets keep the token',async({page,browser})=>{
 await login(page);await page.goto('/users/create');
 const email='invite-policy-'+Date.now()+'@example.test';
 await page.locator('[name=name]').fill('Meghívásos policy próba');await page.locator('[name=email]').fill(email);
 await expect(page.getByRole('radio',{name:'E-mailes aktiválás – ajánlott',exact:true})).toBeChecked();
 const before=messages.length;
 await page.getByRole('button',{name:'Felhasználó létrehozása',exact:true}).click();await page.getByRole('dialog').getByRole('button',{name:'Mentés megerősítése',exact:true}).click();await expect(page).toHaveURL(/\/users$/);
 expect(messages.length).toBe(before+1);expect(messages.at(-1).includes('Új fiók aktiválása')).toBe(true);
 const original=messages.at(-1).match(/\/fiokmuvelet\/[A-Za-z0-9]{64}/)?.[0];expect(Boolean(original)).toBe(true);
 const context=await browser.newContext();
 try {
  const future=new Date(Date.now()+61*60000).toISOString().replace(/\.\d{3}Z$/,'Z');await context.addCookies([{name:'inventory_browser_test_time',value:future,url:test.info().project.use.baseURL}]);
  const user=await context.newPage();await user.goto(original);await user.getByRole('link',{name:'Új hivatkozás igénylése',exact:true}).click();
  await user.getByLabel('E-mail-cím',{exact:true}).fill(email);await user.getByRole('button',{name:'Helyreállítási hivatkozás kérése',exact:true}).click();
  await expect.poll(()=>messages.length).toBe(before+2);
  const mail=messages.at(-1);expect(mail.includes('Fiókaktiválás folytatása')).toBe(true);expect(mail.includes('Új fiókot hoztak létre')).toBe(false);
  const path=mail.match(/\/fiokmuvelet\/[A-Za-z0-9]{64}/)?.[0];await user.goto(path);
  await user.getByLabel('Új jelszó',{exact:true}).fill('aaaaaaaaaaaaaaaa');await user.getByLabel('Új jelszó megerősítése',{exact:true}).fill('aaaaaaaaaaaaaaaa');await user.getByRole('button',{name:'Fiók aktiválása',exact:true}).click();
  await expect(user.getByText(/Ez a jelszó túl gyakori/)).toBeVisible();
  expect(await user.getByLabel('Új jelszó',{exact:true}).evaluate(el=>el.value!=='' && !el.validity.valid)).toBe(true);
  await user.getByLabel('Új jelszó',{exact:true}).evaluate(el=>HTMLFormElement.prototype.submit.call(el.form));
  await expect(user.getByLabel('Új jelszó',{exact:true})).toHaveValue('');
  await expect(user.getByText(/Ez a jelszó túl gyakori/)).toBeVisible();
  await user.getByLabel('Új jelszó',{exact:true}).fill('egy saját egyedi kerti jelmondat');await user.getByLabel('Új jelszó megerősítése',{exact:true}).fill('egy saját egyedi kerti jelmondat');await user.getByRole('button',{name:'Fiók aktiválása',exact:true}).click();
  await expect(user.getByText('A fiókod aktiválása sikerült. Jelentkezz be.',{exact:true})).toBeVisible();
  await user.getByLabel('E-mail-cím',{exact:true}).fill(email);await user.getByLabel('Jelszó',{exact:true}).fill('egy saját egyedi kerti jelmondat');await user.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(user).toHaveURL(/\/dashboard$/);
 } finally {await context.close();}
});

test('generated temporary account changes its own password and verifies mail before business access',async({page,browser})=>{
 await login(page);await page.goto('/users/create');const email='temporary-policy-'+Date.now()+'@example.test';
 await page.locator('[name=name]').fill('Ideiglenes policy próba');await page.locator('[name=email]').fill(email);await page.getByRole('radio',{name:'Ideiglenes jelszó',exact:true}).check();await page.getByRole('button',{name:'Jelszó generálása',exact:true}).click();
 const temporary=await page.locator('#temporary-password').inputValue();expect(temporary.length).toBe(24);
 await page.getByRole('button',{name:'Felhasználó létrehozása',exact:true}).click();await page.getByRole('dialog').getByRole('button',{name:'Mentés megerősítése',exact:true}).click();await expect(page).toHaveURL(/\/users$/);
 const context=await browser.newContext();try {
  const user=await context.newPage();await user.goto('/login');await user.getByLabel('E-mail-cím',{exact:true}).fill(email);await user.getByLabel('Jelszó',{exact:true}).fill(temporary);await user.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(user).toHaveURL(/\/elso-bejelentkezes$/);
  expect((await context.request.get('/read-access',{headers:{Accept:'application/json'}})).status()).toBe(403);
  await user.getByLabel('Ideiglenes jelszó',{exact:true}).fill(temporary);await user.getByLabel('Saját jelszó',{exact:true}).fill('egy másik önálló kerti jelmondat');await user.getByLabel('Jelszó megerősítése',{exact:true}).fill('egy másik önálló kerti jelmondat');await user.getByRole('button',{name:'Jelszó mentése',exact:true}).click();await expect(user).toHaveURL(/\/verify-email$/);
  expect((await context.request.get('/read-access',{headers:{Accept:'application/json'}})).status()).toBe(403);
  const before=messages.length;await user.getByRole('button',{name:'Hitelesítő hivatkozás kérése',exact:true}).click();await expect.poll(()=>messages.length).toBe(before+1);
  const path=messages.at(-1).match(/\/fiokmuvelet\/[A-Za-z0-9]{64}/)?.[0];await user.goto(path);await user.getByRole('button',{name:'E-mail-cím igazolása',exact:true}).click();await expect(user).toHaveURL(/\/login$/);
  await user.getByLabel('E-mail-cím',{exact:true}).fill(email);await user.getByLabel('Jelszó',{exact:true}).fill('egy másik önálló kerti jelmondat');await user.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(user).toHaveURL(/\/dashboard$/);
 } finally {await context.close();}
});

test('profile rejects weak changes and a successful change revokes the other device',async({page,browser})=>{
 const target=fixture('create','ready'),other=await browser.newContext();try {
  await login(page,target.email);await login(await other.newPage(),target.email);await page.goto('/profile/jelszo');
  await page.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await page.getByLabel('Új jelszó',{exact:true}).fill('aaaaaaaaaaaaaaaa');await page.getByLabel('Új jelszó megerősítése',{exact:true}).fill('aaaaaaaaaaaaaaaa');await page.getByRole('button',{name:'Jelszó módosítása',exact:true}).click();await expect(page.getByText(/Ez a jelszó túl gyakori/)).toBeVisible();
  // The local policy prevents submission and preserves editable input. Bypass it explicitly to prove final server rejection too.
  expect(await page.getByLabel('Új jelszó',{exact:true}).evaluate(el=>el.value!=='' && !el.validity.valid)).toBe(true);
  await page.getByLabel('Új jelszó',{exact:true}).evaluate(el=>HTMLFormElement.prototype.submit.call(el.form));
  await expect(page.getByLabel('Új jelszó',{exact:true})).toHaveValue('');
  await expect(page.getByText(/Ez a jelszó túl gyakori/)).toBeVisible();
  await page.getByLabel('Jelenlegi jelszó',{exact:true}).fill('browser-test-password');await page.getByLabel('Új jelszó',{exact:true}).fill('egy saját profilbeli hosszú jelmondat');await page.getByLabel('Új jelszó megerősítése',{exact:true}).fill('egy saját profilbeli hosszú jelmondat');await page.getByRole('button',{name:'Jelszó módosítása',exact:true}).click();await expect(page.getByText('A jelszavad sikeresen megváltozott.',{exact:true})).toBeVisible();
  expect((await other.request.get('/read-access',{headers:{Accept:'application/json'}})).status()).toBe(401);
 } finally {await other.close();}
});
