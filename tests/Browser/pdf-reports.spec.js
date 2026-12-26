import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { writeFileSync, unlinkSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { randomUUID } from 'node:crypto';

let categories, shipment;
test.beforeAll(() => {
    categories = JSON.parse(execFileSync('php', ['tests/Browser/category-statistics-fixture.php'], { encoding: 'utf8' }));
    shipment = JSON.parse(execFileSync('php', ['tests/Browser/prepare-shipment-receiving.php', '--open-picking'], { encoding: 'utf8' }));
});
test.beforeEach(async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím', { exact: true }).fill('warehouse-admin@example.test');
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/dashboard/);
});
async function documentText(page, dialog) {
    const url = await dialog.getByRole('link', { name: 'PDF letöltése', exact: true }).getAttribute('href');
    const response = await page.request.get(url);
    expect(response.ok()).toBe(true);
    expect(response.headers()['content-type']).toContain('application/pdf');
    expect(response.headers()['cache-control']).toContain('no-store');
    const bytes = await response.body();
    expect(bytes.subarray(0,5).toString()).toBe('%PDF-');
    const file = join(tmpdir(), 'inventory-report-test-' + randomUUID() + '.pdf');
    try { writeFileSync(file, bytes); return execFileSync('pdftotext', ['-enc', 'UTF-8', file, '-'], { encoding: 'utf8' }); }
    finally { unlinkSync(file); }
}
async function openPdf(page, label, title) {
    await page.getByRole('button', { name: label, exact: true }).click();
    const dialog = page.getByRole('dialog', { name: title, exact: true });
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('iframe')).toHaveAttribute('src', /preview=1/);
    return dialog;
}

test('a szűrt készletkimutatás konfigurálható, nyomtatható és nem ír listapreferenciát', async ({ page }) => {
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    await page.goto('/stock?search=ALPHA-001&sort_by=quantity&sort_dir=desc&per_page=10');
    const storageBefore = await page.evaluate(() => JSON.stringify(localStorage));
    const dialog = await openPdf(page, 'Készletkimutatás PDF', 'Készletkimutatás előnézete');
    await dialog.getByLabel('Dokumentum címe', { exact: true }).fill('Saját őrségi készletkimutatás');
    await dialog.getByRole('button', { name: 'Álló (A4)', exact: true }).click();
    await dialog.getByLabel('Fizikai készletérték', { exact: true }).uncheck();
    await expect(dialog.locator('iframe')).toHaveAttribute('src', /show_value=0/);
    const text = await documentText(page, dialog);
    expect(text).toContain('Saját őrségi készletkimutatás');
    expect(text).toContain('ALPHA-001'); expect(text).not.toContain('ZETA-002');
    expect(text).not.toContain('Fizikai készletérték:');
    await dialog.getByRole('button', { name: 'Előnézet bezárása', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Készletkimutatás PDF', exact: true })).toBeFocused();
    expect(await page.evaluate(() => JSON.stringify(localStorage))).toBe(storageBefore);
    expect(errors).toEqual([]);
});

test('a kategóriaexport a kiválasztott mutatót és bontást követi, külön kezeli a részletes szűrést', async ({ page }) => {
    await page.goto('/categories/statistics?category_id=' + categories.root + '&search=nincstalalat');
    await page.locator('[data-distribution-metric]').selectOption('stock_value');
    await page.locator('[data-distribution-group]').selectOption('warehouse');
    const dialog = await openPdf(page, 'Statisztika PDF', 'Kategóriastatisztika előnézete');
    await expect(dialog.getByLabel('Készletmegoszlás mutatója', { exact: true })).toHaveValue('stock_value');
    await expect(dialog.getByLabel('Készletmegoszlás csoportosítása', { exact: true })).toHaveValue('warehouse');
    const text = await documentText(page, dialog);
    expect(text).toContain('135 db'); expect(text).toContain('Nincs részletes találat.');
    expect(text).toContain('Készletmegoszlás · Fizikai készletérték');
    await dialog.getByRole('button', { name: 'Előnézet bezárása', exact: true }).click();
    await page.keyboard.press('Tab'); // focus remains in the normal document after closing
    expect(await page.evaluate(() => document.querySelectorAll('dialog[open]').length)).toBe(0);
});

test('az előnézet érthetően jelzi a hibás választ, újrapróbálható és ismételt megnyitáskor egyetlen ablak marad', async ({ page }) => {
    await page.goto('/stock?search=ALPHA-001');
    await page.route('**/riportok/keszlet.pdf?**', route => route.fulfill({ status: 503, contentType: 'text/html', body: '<html><body></body></html>' }));
    const dialog = await openPdf(page, 'Készletkimutatás PDF', 'Készletkimutatás előnézete');
    await expect(dialog.getByRole('alert')).toContainText('Az előnézet nem tölthető be');
    await page.unroute('**/riportok/keszlet.pdf?**');
    await dialog.getByRole('button', { name: 'Újrapróbálás', exact: true }).click();
    await expect(dialog.getByRole('alert')).toBeHidden();
    await expect(dialog.getByRole('status')).toBeHidden();
    expect(await documentText(page, dialog)).toContain('ALPHA-001');
    await page.keyboard.press('Escape');
    await expect(dialog).not.toBeVisible();
    await page.getByRole('button', { name: 'Készletkimutatás PDF', exact: true }).dblclick();
    await expect(page.locator('dialog[open]')).toHaveCount(1);
});

test('a PDF-beállítások mobilon elérhetők, összecsukáskor az előnézet kapja a helyet', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 780 });
    await page.goto('/stock?search=ALPHA-001');
    const dialog = await openPdf(page, 'Készletkimutatás PDF', 'Készletkimutatás előnézete');
    const frame = dialog.locator('iframe');
    const before = await frame.boundingBox();
    await dialog.getByRole('button', { name: 'Beállítások elrejtése', exact: true }).click();
    await expect(dialog.locator('aside')).toBeHidden();
    expect((await frame.boundingBox()).height).toBeGreaterThan(before.height + 100);
    expect(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true);
    await dialog.getByRole('button', { name: 'PDF testreszabása', exact: true }).click();
    await expect(dialog.getByRole('button', { name: 'Beállítások elrejtése', exact: true })).toBeFocused();
    await dialog.getByRole('button', { name: 'Fekvő (A4)', exact: true }).click();
    expect(await documentText(page, dialog)).toContain('Készletkimutatás');
});

test('a konkrét kitárolás, átvétel és fuvar munkalapja a saját adatlapjáról nyílik', async ({ page }) => {
    for (const [url, label, title, content] of [
        ['/raktari-feladatok/kitarolas/' + shipment.pickingIntent, 'Munkalap PDF', 'Kitárolási munkalap előnézete', 'Még nincs végrehajtott forrásbontás.'],
        ['/raktari-feladatok/atvetel/' + shipment.id + '/' + shipment.pecs.id, 'Munkalap PDF', 'Átvételi munkalap előnézete', shipment.number],
        ['/shipments/' + shipment.id, 'Szállítmányjegyzék PDF', 'Szállítmányjegyzék előnézete', 'Feladva – úton lévő áru'],
    ]) {
        await page.goto(url);
        const dialog = await openPdf(page,label,title);
        expect(await documentText(page,dialog)).toContain(content);
        await dialog.getByRole('button',{name:'Előnézet bezárása',exact:true}).click();
    }
});

test('a szűrt igénykimutatás és a minősítési riport a lista fejlécéből nyílik', async ({ page }) => {
    const product = Object.values(shipment.products)[0];
    await page.goto('/atmozgatasok?search=' + encodeURIComponent(product.intentReference) + '&per_page=1');
    let dialog = await openPdf(page,'Igénykimutatás PDF','Átmozgatási igénykimutatás előnézete');
    const text = await documentText(page,dialog);
    expect(text).toContain(product.intentReference); expect(text).toContain('Igények száma: 1');
    await dialog.getByRole('button',{name:'Előnézet bezárása',exact:true}).click();
    await page.goto('/quality-returns');
    dialog = await openPdf(page,'Minősítési PDF','Minősítési kimutatás előnézete');
    expect(await documentText(page,dialog)).toContain('Minősítési kimutatás');
});

test('a kézi és fuvaros betárolás munkalapja a még betárolandó mennyiséget mutatja', async ({ page }) => {
    await page.goto('/raktari-feladatok/atvetel/' + shipment.id + '/' + shipment.pecs.id);
    const headers = { 'X-CSRF-TOKEN': await page.locator('meta[name="csrf-token"]').getAttribute('content'), Accept: 'application/json' };
    const api = '/shipment-plans/' + shipment.id + '/stops/' + shipment.pecs.id;
    const snapshot = await (await page.request.get(api + '/receiving')).json();
    const transit = snapshot.items[0];
    const received = await page.request.post(api + '/receipts', { headers, data: { operation_key: randomUUID(), version: snapshot.stop.version, confirmed: true, items: [{ transit_item_id: transit.id, quantity: 1 }] } });
    expect(received.status()).toBe(201);
    const item = (await received.json()).items[0].id;
    const manual = await page.request.post('/movements', { headers, data: { type: 'in', product_id: transit.product_id, warehouse_id: shipment.pecs.warehouseId, quantity: 12, confirmed: true, request_key: randomUUID() } });
    expect(manual.status()).toBe(201);
    const batch = (await manual.json()).batch.id;
    for (const [url,quantity] of [['/raktari-feladatok/betarolas/'+item,'1 db'], ['/raktari-feladatok/betarolas/kezi/'+batch,'12 db']]) {
        await page.goto(url);
        const dialog = await openPdf(page,'Munkalap PDF','Betárolási munkalap előnézete');
        const text = await documentText(page,dialog);
        expect(text).toContain(quantity); expect(text).toContain('Még nincs végrehajtott betárolás.');
        await dialog.getByRole('button',{name:'Előnézet bezárása',exact:true}).click();
    }
});

test('a termékleltárív minden opciója a közös előnézetben működik, vakleltárban nincs mennyiség vagy ár', async ({ page }) => {
    await page.goto('/products?search=ALPHA-001');
    const dialog = await openPdf(page,'PDF-leltárív','Leltárív PDF-előnézete');
    await dialog.getByLabel('Árak és készletérték (Ft)', { exact:true }).check();
    await dialog.getByLabel('Vakleltár (Mennyiségek elrejtése)', { exact:true }).check();
    await expect(dialog.getByLabel('„Számolt mennyiség” üres oszlop',{exact:true})).toBeChecked();
    await expect(dialog.getByLabel('„Számolt mennyiség” üres oszlop',{exact:true})).toBeDisabled();
    await expect(dialog.getByLabel('Árak és készletérték (Ft)',{exact:true})).toBeDisabled();
    const text=await documentText(page,dialog);
    expect(text).toContain('VAKLELTÁR'); expect(text).toContain('ALPHA-001');
    expect(text).not.toContain('Mindösszesen'); expect(text).not.toContain('Egységár');
    await page.keyboard.press('Escape');
    await expect(page.getByRole('button',{name:'PDF-leltárív',exact:true})).toBeFocused();
});

test('a statisztikai blokkok külön kapcsolhatók, a függő opciók megmaradnak és az üres riport tiltott', async ({ page }) => {
    await page.goto('/categories/statistics?category_id='+categories.root);
    const dialog=await openPdf(page,'Statisztika PDF','Kategóriastatisztika előnézete');
    await expect(dialog.getByLabel('Minimumteljesülés minden kategóriánál',{exact:true})).not.toBeChecked();
    await dialog.getByLabel('Készletmegoszlás mutatója',{exact:true}).selectOption('physical');
    await dialog.getByLabel('Készletmegoszlás',{exact:true}).uncheck();
    await expect(dialog.getByLabel('Készletmegoszlás mutatója',{exact:true})).toBeHidden();
    await expect(dialog.getByLabel('Fizikai készlet összetétele',{exact:true})).toBeChecked();
    await dialog.getByLabel('Részletes kategóriaelemzés',{exact:true}).uncheck();
    await expect(dialog.getByLabel('Úton lévő készlet a részletes listában',{exact:true})).toBeHidden();
    for (const label of ['Fő mutatók','Fizikai készlet összetétele','Figyelmet igénylő kategóriák']) await dialog.getByLabel(label,{exact:true}).uncheck();
    await expect(dialog.getByRole('alert')).toHaveText('Legalább egy tartalmi blokkot kapcsolj be.');
    await expect(dialog.getByRole('link',{name:'PDF letöltése',exact:true})).toHaveAttribute('aria-disabled','true');
    await expect(dialog.locator('iframe')).toHaveCount(0);
    await dialog.getByLabel('Készletmegoszlás',{exact:true}).check();
    await expect(dialog.getByLabel('Készletmegoszlás mutatója',{exact:true})).toHaveValue('physical');
    const text=await documentText(page,dialog);
    expect(text).toContain('Készletmegoszlás · Fizikai készlet');
    expect(text).not.toContain('Fizikai készlet összetétele'); expect(text).not.toContain('Részletes kategóriaelemzés');
    await dialog.getByRole('button',{name:'Alapbeállítások visszaállítása',exact:true}).click();
    await expect(dialog.getByLabel('Fő mutatók',{exact:true})).toBeChecked();
    await expect(dialog.getByLabel('Minimumteljesülés minden kategóriánál',{exact:true})).not.toBeChecked();
});

test('a raktárszűrt termékleltár hatóköre egyértelmű és külön helyi leltárhoz vezet', async ({ page }) => {
    await page.goto('/products?warehouse_id=1');
    const dialog=await openPdf(page,'PDF-leltárív','Leltárív PDF-előnézete');
    await expect(dialog.getByText('Leltár hatóköre: jogosult raktárak.',{exact:true})).toBeVisible();
    await dialog.getByRole('link',{name:'Csak ennek a raktárnak a leltáríve',exact:true}).click();
    await expect(page).toHaveURL(/\/warehouses\/1\/inventory-preview/);
    await expect(page.locator('iframe')).toHaveAttribute('src',/\/warehouses\/1\/inventory.pdf/);
});
