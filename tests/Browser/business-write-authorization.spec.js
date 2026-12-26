import {test,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {randomUUID} from 'node:crypto';
let f;
test.beforeAll(()=>{f=JSON.parse(execFileSync('php',['tests/Browser/business-write-fixture.php'],{encoding:'utf8'}));});
async function login(page,account){await page.goto('/login');await page.getByLabel('E-mail-cím',{exact:true}).fill(f.users[account]);await page.getByLabel('Jelszó',{exact:true}).fill('browser-test-password');await page.getByRole('button',{name:'Bejelentkezés',exact:true}).click();await expect(page).toHaveURL(/dashboard/);}
const csrf=page=>page.locator('meta[name="csrf-token"]').getAttribute('content');

test('a worker felülete olvasható, a globális törzsadat és a helyi konfiguráció külön védett',async({page})=>{
    await login(page,'workerS');await page.goto('/products');await expect(page.getByRole('link',{name:'+ Új termék',exact:true})).toHaveCount(0);
    await expect(page.getByText('Hiányzó termék, csomagolás vagy partner létrehozásához és módosításához raktárvezetői jogosultság szükséges.',{exact:true})).toBeVisible();
    expect((await page.request.get('/products/create')).status()).toBe(403);
    await page.goto('/partners?search='+encodeURIComponent(f.partnerName));
    await expect(page.locator('tr[data-partner-id="'+f.partner+'"] [data-listing-column="name"] > span')).toHaveText(f.partnerName);
    await expect(page.locator('a[href*="/partners/'+f.partner+'/edit"]')).toHaveCount(0);
    await page.setViewportSize({width:375,height:800});
    await expect(page.locator('article[data-partner-id="'+f.partner+'"] h3')).toHaveText(f.partnerName);
    await page.goto('/movements/'+f.original);
    await expect(page.locator('dt').filter({hasText:'Partner a rögzítéskor'}).locator('..').locator('dd > span')).toHaveText(f.partnerName);
    await page.setViewportSize({width:1440,height:900});
    await page.goto('/warehouses/'+f.home+'/floor-plan');await expect(page.getByRole('button',{name:'Polcos állvány hozzáadása',exact:true})).toHaveCount(0);
    const response=await page.request.post('/warehouses/'+f.home+'/floor-plan/systems',{headers:{'X-CSRF-TOKEN':await csrf(page),Accept:'application/json'},data:{}});expect(response.status()).toBe(403);
    await page.goto('/movements/'+f.return);await expect(page.locator('#quality-action')).toBeVisible();
});

test('a manager törzsadatot kezelhet, raktári konfigurációt csak helyi felügyelőként',async({page,browser})=>{
    await login(page,'manager');expect((await page.request.get('/products/create')).status()).toBe(200);
    await page.goto('/warehouses/'+f.home+'/floor-plan');await expect(page.getByRole('button',{name:'Polcos állvány hozzáadása',exact:true})).toHaveCount(0);
    expect((await page.request.get('/warehouses/'+f.home+'/edit')).status()).toBe(403);
    const context=await browser.newContext();const second=await context.newPage();
    try {await login(second,'managerS');await second.goto('/warehouses/'+f.home+'/floor-plan');await expect(second.getByRole('button',{name:'Polcos állvány hozzáadása',exact:true})).toBeVisible();expect((await second.request.get('/warehouses/'+f.foreign+'/edit')).status()).toBe(403);}finally{await context.close();}
});

test('a receive kiválasztó csak a saját célraktárt kínálja és a foglalható receipt nem duplázódik',async({page})=>{
    await login(page,'receiver');await page.goto('/movements/create');const picker=page.getByRole('combobox',{name:'Raktár',exact:true});await picker.fill('Írási');
    await expect(page.getByRole('option',{name:f.homeName,exact:true})).toBeVisible();await expect(page.getByRole('option',{name:f.foreignName,exact:true})).toHaveCount(0);
    const payload={product_id:f.product,warehouse_id:f.home,type:'in',quantity:1,confirmed:true,request_key:randomUUID()};const headers={'X-CSRF-TOKEN':await csrf(page),Accept:'application/json'};
    const created=await page.request.post('/movements',{headers,data:payload});expect(created.status()).toBe(201);const data=await created.json();expect(data.movement.stock_after).toBe(11);
    const replay=await page.request.post('/movements',{headers,data:payload});expect(replay.status()).toBe(201);expect((await replay.json()).movement.id).toBe(data.movement.id);
    expect((await page.request.post('/movements',{headers,data:{...payload,warehouse_id:f.foreign,request_key:randomUUID()}})).status()).toBe(403);
    await page.goto('/movements/'+f.return);await expect(page.locator('#quality-action')).toHaveCount(0);
    expect((await page.request.post('/movements/'+f.return+'/quality',{headers:{'X-CSRF-TOKEN':await csrf(page),Accept:'application/json'},data:{action:'release',quantity:1,reason:'Tiltott',request_key:randomUUID()}})).status()).toBe(403);
});
