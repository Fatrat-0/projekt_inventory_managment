import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';
async function capture(locator, name) {
    if (process.env.INVENTORY_UX_CAPTURE !== '1') return;
    mkdirSync('tests/Browser/.runtime', { recursive: true });
    await locator.page().mouse.move(0, 0);
    await locator.page().keyboard.press('Escape');
    await locator.screenshot({path:`tests/Browser/.runtime/timezone-ux-${name}.png`});
}

test.use({ trace: 'off', screenshot: 'off', video: 'off', locale: 'en-US' });
const fixtures = (mode = '') => JSON.parse(execFileSync('php', ['tests/Browser/prepare-timezone-ux.php', mode], { encoding: 'utf8' }));
async function login(page, email = 'warehouse-admin@example.test') {
    await page.context().addCookies([{ name: 'inventory_browser_test_time', value: '2026-12-27T12:00:00Z', url: test.info().project.use.baseURL }]);
    await page.goto('/login');
    await page.getByLabel('E-mail-cím', { exact: true }).fill(email);
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/dashboard/);
}
async function editNativeDate(input, direction) {
    const before = await input.inputValue();
    await input.focus();
    for (let i = 0; i < 4; i++) await input.press('ArrowLeft');
    await input.press(direction);
    const after = await input.inputValue();
    expect(after).not.toBe(before);
    expect(after).toMatch(/^2026-\d{2}-\d{2}$/);
    return after;
}
test.beforeEach(() => fixtures());

for (const fields of [['date_from'], ['date_to'], ['date_from', 'date_to']]) {
    test(`native date editing then Enter applies ${fields.join(' and ')} exactly once`, async ({ page, browserName }) => {
        test.skip(browserName === 'webkit', 'A Windows WebKit natív date mezője nem szerkeszthető megbízhatóan a szegmensenkénti billentyűteszttel; kézi ellenőrzés szükséges.');
        await login(page);
        await page.goto('/movements?search=TZ-UX-DEMO&type=in&date_from=2026-10-01&date_to=2026-12-27&per_page=25&sort_by=created_at&sort_dir=asc');
        await page.locator('[data-listing-filter-trigger]').click();
        const values = { date_from: '2026-10-01', date_to: '2026-12-27' };
        for (const field of fields) values[field] = await editNativeDate(page.locator(`[name="${field}"]`), field === 'date_from' ? 'ArrowUp' : 'ArrowDown');
        let submissions = 0;
        page.on('request', request => { if (request.isNavigationRequest() && new URL(request.url()).pathname === '/movements') submissions++; });
        await page.locator(`[name="${fields.at(-1)}"]`).press('Enter');
        await expect(page).toHaveURL(url => fields.every(field => url.searchParams.get(field) === values[field]));
        const entered = new URL(page.url()).searchParams;
        for (const [key, value] of Object.entries({ ...values, search: 'TZ-UX-DEMO', type: 'in', per_page: '25', sort_by: 'created_at', sort_dir: 'asc' })) expect(entered.get(key)).toBe(value);
        expect(submissions).toBe(1);
        const rows = await page.locator('[data-listing-table] tbody').textContent();
        await page.locator('[data-listing-filter-trigger]').click();
        await page.getByRole('button', { name: 'Szűrés', exact: true }).click();
        await expect(page).toHaveURL(url => fields.every(field => url.searchParams.get(field) === values[field]));
        await expect(page.locator('[data-listing-table] tbody')).toHaveText(rows);
    });
}


test('partial native date blocks submission and cancelling keeps applied filters', async ({ page, browserName }) => {
    test.skip(browserName === 'webkit', 'A Windows WebKit nem teszi elérhetővé a részleges natív dátumszegmens-állapotot e billentyűpróbában.');
    await login(page);
    await page.goto('/movements?search=TZ-UX-DEMO&date_from=2026-10-01');
    await page.locator('[data-listing-filter-trigger]').click();
    const date=page.locator('[name="date_from"]');
    await date.focus();
    for(let i=0;i<4;i++) await date.press('ArrowLeft');
    await date.press('Backspace');
    const url=page.url();
    expect(await date.evaluate(field=>field.validity.badInput)).toBe(true);
    await date.press('Enter');
    expect(page.url()).toBe(url);
    await page.locator('[data-listing-filter-options]').getByRole('button',{name:'Mégse',exact:true}).click();
    await page.locator('[data-listing-filter-trigger]').click();
    await expect(date).toHaveValue('2026-10-01');
});

test('empty periods change to ninety days and back without losing chart state', async ({ page }) => {
    await login(page,'timezone-ux@example.test');
    await page.goto('/dashboard?days=7&scope=local');
    await expect(page.locator('[data-activity-empty]')).toBeVisible();
    await expect(page.locator('[data-activity-chart]')).toHaveCount(0);
    await expect(page.locator('[data-activity-total]')).toHaveText('0');
    await capture(page.locator('section[aria-labelledby="activity-title"]'),'empty-dashboard');
    await page.getByRole('link',{name:'Utolsó 90 nap megtekintése',exact:true}).click();
    await expect(page).toHaveURL(/days=90/);
    await expect(page.locator('[data-activity-empty]')).toBeVisible();
    await expect(page.getByRole('link',{name:'Utolsó 90 nap megtekintése',exact:true})).toHaveCount(0);
    fixtures('history');
    await page.locator('#dashboard-days').selectOption('30');
    await expect(page).toHaveURL(/days=30/);
    await expect(page.locator('[data-activity-empty]')).toBeVisible();
    await page.getByRole('link',{name:'Utolsó 90 nap megtekintése',exact:true}).click();
    await expect(page.locator('[data-activity-total]')).toHaveText('1');
    await expect(page.locator('[data-activity-day]')).toHaveCount(90);
    await expect(page.locator('[data-activity-chart="bar"] > div')).toHaveCount(90);
    await capture(page.locator('section[aria-labelledby="activity-title"]'),'90-days');
    await page.getByLabel('Vonaldiagram',{exact:true}).check();
    await expect(page.locator('[data-activity-chart="line"]')).toBeVisible();
    expect((await page.locator('[data-activity-chart="line"] polyline').first().getAttribute('points')).trim().split(/\s+/)).toHaveLength(90);
    await page.locator('[data-daily-details] summary').click();
    await expect(page.locator('[data-daily-details] tbody tr')).toHaveCount(90);
    await page.setViewportSize({width:390,height:844});
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await page.locator('[data-activity-day="2026-10-25"]').click();
    await expect(page).toHaveURL(/date_from=2026-10-25.*date_to=2026-10-25/);
});

test('departure delay agrees in table and cards on narrow screens', async ({page})=>{
    await login(page,'timezone-ux@example.test');
    await page.goto('/shipments');
    for (const selector of ['[data-listing-table]','[data-listing-cards]']) {
        const root=page.locator(selector);
        await expect(root.locator('[data-listing-alert]').filter({hasText:'Késedelmes indulás'})).toContainText('25 perc késés');
        await expect(root.locator('[data-listing-alert]').filter({hasText:'Késéssel indult'})).toContainText('3 óra 15 perc késés');
    }
    await capture(page.locator('[data-listing-table] tbody tr').filter({hasText:'Aktuális késés'}),'current-delay');
    await capture(page.locator('[data-listing-table] tbody tr').filter({hasText:'Korábbi késés'}),'past-delay');
    await page.setViewportSize({width:390,height:844});
    await expect(page.locator('[data-listing-cards]')).toBeVisible();
    await capture(page.locator('[data-listing-cards]'),'delay-cards');
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
});


test('no-submitter submission keeps current panel dates in all engines', async ({page})=>{
    await login(page);
    await page.goto('/movements?search=TZ-UX-DEMO&date_from=2026-10-01&per_page=25');
    await page.locator('[data-listing-filter-trigger]').click();
    await page.locator('[name="date_from"]').fill('2026-11-21');
    await page.evaluate(()=>document.querySelector('#movement-filters').requestSubmit());
    await expect(page).toHaveURL(/date_from=2026-11-21/);
    await expect(page.locator('[data-listing-table] tbody tr')).toHaveCount(2);
});


test('the shared transfer date filter also applies the edited panel value', async ({page,browserName})=>{
    await login(page);
    await page.goto('/transfers?date_from=2026-10-01&per_page=25');
    await page.locator('[data-listing-filter-trigger]').click();
    const field=page.locator('[name="date_from"]');
    if(browserName==='webkit') {
        await field.fill('2026-11-01');
        await page.evaluate(()=>document.querySelector('#transfer-filters').requestSubmit());
    } else {
        await editNativeDate(field,'ArrowUp');
        await field.press('Enter');
    }
    await expect(page).toHaveURL(/date_from=2026-11-01/);
    expect(new URL(page.url()).searchParams.get('per_page')).toBe('25');
});


test('changing chart keeps the ninety-day shortcut destination', async ({page})=>{
    await login(page,'timezone-ux@example.test');
    await page.goto('/dashboard?days=7&scope=local');
    await page.getByLabel('Vonaldiagram',{exact:true}).check();
    const link=page.getByRole('link',{name:'Utolsó 90 nap megtekintése',exact:true});
    const target=new URL(await link.getAttribute('href'));
    expect(target.searchParams.get('days')).toBe('90');
    expect(target.searchParams.get('chart')).toBe('line');
});

test('keyboard period shortcut retains focus when its body is replaced', async ({page})=>{
    await login(page,'timezone-ux@example.test');
    await page.goto('/dashboard?days=7&scope=local');
    const link=page.getByRole('link',{name:'Utolsó 90 nap megtekintése',exact:true});
    await link.focus();
    await link.press('Enter');
    await expect(page).toHaveURL(/days=90/);
    await expect(page.locator('#dashboard-days')).toBeFocused();
});

test('explicit search discards panel draft even when the browser does not focus buttons', async ({page})=>{
    await login(page);
    await page.goto('/movements?search=TZ-UX-DEMO&date_from=2026-10-01&per_page=25');
    await page.locator('[data-listing-filter-trigger]').click();
    await page.locator('[name="date_from"]').fill('2026-11-21');
    await page.locator('#movement-filters').getByRole('button',{name:'Keresés',exact:true}).click();
    await expect(page).toHaveURL(/date_from=2026-10-01/);
});


test('a delayed period response does not take deliberately moved focus', async ({page})=>{
    await login(page,'timezone-ux@example.test');
    await page.goto('/dashboard?days=7&scope=local');
    let release, entered;
    const held=new Promise(resolve=>{release=resolve;});
    const ready=new Promise(resolve=>{entered=resolve;});
    await page.route('**/dashboard?**',async route=>{
        const response=await route.fetch();
        entered(); await held; await route.fulfill({response});
    });
    const link=page.getByRole('link',{name:'Utolsó 90 nap megtekintése',exact:true});
    await link.focus();await link.press('Enter');
    await ready;
    await page.getByLabel('Vonaldiagram',{exact:true}).focus();
    release();
    await expect(page).toHaveURL(/days=90/);
    await expect(page.getByLabel('Vonaldiagram',{exact:true})).toBeFocused();
});
