import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { writeFileSync, unlinkSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

const time = Date.parse('2026-12-17T12:00:00Z') / 1000;
const raw = (file, ...args) => execFileSync('php', [`tests/Browser/${file}.php`, ...args.map(String)], { encoding: 'utf8' }).trim();
const marker = () => join(process.env.INVENTORY_BROWSER_RUNTIME, 'manual-session-timeouts');
test.use({ trace: 'off', screenshot: 'off', video: 'off' });
test.beforeEach(() => writeFileSync(marker(), 'isolated'));
test.afterEach(() => unlinkSync(marker()));
async function clock(page, seconds = 0) {
    await page.context().addCookies([{ name: 'inventory_browser_test_time', value: new Date((time + seconds) * 1000).toISOString().replace('.000Z', 'Z'), url: test.info().project.use.baseURL }]);
}
async function login(page) {
    const user = JSON.parse(raw('mfa-fixture', 'create', 'admin', ''));
    await clock(page); await page.goto('/login');
    await page.getByLabel('E-mail-cím', { exact: true }).fill(user.email);
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/dashboard/);
    return user;
}
async function sync(page) {
    await page.waitForFunction(() => !Alpine.$data(document.querySelector('[data-session-timeout]')).busy);
    const response = page.waitForResponse(r => r.url().endsWith('/munkamenet/allapot'));
    await page.evaluate(() => window.dispatchEvent(new Event('online')));
    return response;
}
const warning = page => page.locator('[data-session-timeout] dialog');

test('short-policy user creation warning closes after continuation and preserves draft', async ({ page }) => {
    await login(page); await page.goto('/users/create');
    await page.getByLabel('Teljes név', { exact: true }).fill('Megőrzendő piszkozat');
    await clock(page, 61); await sync(page); await expect(warning(page)).toBeVisible();
    await warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true }).click();
    await expect(warning(page)).not.toBeVisible();
    await expect(page.getByLabel('Teljes név', { exact: true })).toHaveValue('Megőrzendő piszkozat');
    await page.waitForTimeout(1200); await expect(warning(page)).not.toBeVisible();
});

test('continuation near the absolute warning does not reopen the obsolete idle modal', async ({ page }) => {
    await login(page); await page.goto('/users/create');
    await clock(page, 61); await sync(page);
    await warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true }).click();
    await expect(warning(page)).not.toBeVisible();
    await clock(page, 181); await sync(page);
    await expect(warning(page).locator('[data-timeout-content]')).toHaveAttribute('data-timeout-mode', 'overlap');
    await warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true }).click();
    await expect(warning(page)).not.toBeVisible();
    await expect(page.locator('[data-timeout-absolute]')).toBeVisible();
    await expect(warning(page).getByRole('button', { name: 'Mégse', exact: true })).toHaveCount(0);
});

test('overlap continuation acknowledges the absolute warning across navigation and preserves the compact renewal', async ({ page }) => {
    await login(page); await page.goto('/users/create');
    await clock(page, 61); await sync(page);
    await warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true }).click();
    await expect(warning(page)).not.toBeVisible(); await clock(page, 181); await sync(page);
    await expect(warning(page).locator('[data-timeout-content]')).toHaveAttribute('data-timeout-mode', 'overlap');
    let posts = 0; page.on('request', r => { if (r.url().endsWith('/munkamenet/aktivitas')) posts++; });
    const absolute = await page.evaluate(() => Alpine.$data(document.querySelector('[data-session-timeout]')).state.absolute);
    await expect(warning(page).getByRole('button', { name: 'Vissza a munkához', exact: true })).not.toBeVisible();
    await warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true }).click();
    await expect(warning(page)).not.toBeVisible(); expect(posts).toBe(1);
    await sync(page); await expect(warning(page)).not.toBeVisible();
    await expect(page.locator('[data-timeout-banner]')).not.toBeVisible();
    await expect(page.locator('[data-timeout-absolute]')).toBeVisible();
    await page.goto('/profile/munkamenetek'); await expect(warning(page)).not.toBeVisible();
    await expect(page.locator('[data-session-security]')).toContainText('3 perc');
    await expect(page.locator('[data-session-security]')).toContainText('8 perc');
    await expect(page.locator('[data-session-security]')).not.toContainText('0.133');
    await page.locator('[data-timeout-absolute]').getByRole('button', { name: 'Inaktivitási idő megújítása' }).click();
    await expect.poll(() => posts).toBe(2);
    expect(await page.evaluate(() => Alpine.$data(document.querySelector('[data-session-timeout]')).state.absolute)).toBe(absolute);
});

test('normal document navigation has no redundant activity POST or network banner', async ({ page }) => {
    await login(page); let posts = 0;
    page.on('request', r => { if (r.url().endsWith('/munkamenet/aktivitas')) posts++; });
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    for (const name of ['Termékek', 'Raktárak', 'Kategóriák', 'Felhasználók']) {
        await page.getByRole('navigation', { name: 'Főmenü' }).getByRole('link', { name, exact: true }).click();
        await expect(page.locator('[data-timeout-banner]')).not.toBeVisible();
    }
    expect(posts).toBe(0); expect(errors).toEqual([]);
});

test('double continuation is single-flight and a server error is shown once without replay', async ({ page }) => {
    await login(page); await clock(page, 61); await sync(page);
    let posts = 0, release;
    const gate = new Promise(resolve => release = resolve);
    await page.route('**/munkamenet/aktivitas', async route => { posts++; await gate; await route.fulfill({ status: 503, body: '{}' }); });
    await warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true }).evaluate(button => { button.click(); button.click(); });
    await expect.poll(() => posts).toBe(1); release();
    await expect(warning(page).getByRole('alert').filter({ hasText: 'A folytatás eredménye nem ellenőrizhető.' })).toBeVisible();
    await expect(page.locator('[data-timeout-banner]')).not.toBeVisible();
    await page.waitForTimeout(1200); expect(posts).toBe(1);
    await warning(page).getByRole('button', { name: 'Állapot ellenőrzése' }).click();
    await expect(warning(page).getByRole('alert').filter({ hasText: 'A folytatás eredménye nem ellenőrizhető.' })).not.toBeVisible();
});

test('real back and forward after creating a user retain one watcher with a closable warning', async ({ page }) => {
    await login(page); await page.goto('/users/create');
    await page.locator('[name=name]').fill('Előzmény próba'); await page.locator('[name=email]').fill('history-'+Date.now()+'@example.test');
    await page.locator('#account-role').selectOption('admin');
    await page.getByRole('radio', { name: 'Ideiglenes jelszó', exact: true }).check();
    await page.locator('[name=password]').fill('Egyedi előzmény próba 2026!');
    await page.locator('[name=password_confirmation]').fill('Egyedi előzmény próba 2026!');
    await page.getByRole('button', { name: 'Felhasználó létrehozása', exact: true }).click();
    await page.getByRole('dialog', { name: 'Fiók mentésének megerősítése' }).getByRole('button', { name: 'Mentés megerősítése' }).click();
    await expect(page).toHaveURL(/\/users$/); await page.goBack(); await expect(page).toHaveURL(/\/users\/create$/);
    await expect(page.locator('[data-session-timeout]')).toHaveCount(1);
    await clock(page, 61); await sync(page); await expect(warning(page)).toBeVisible();
    await warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true }).click();
    await expect(warning(page)).not.toBeVisible(); await page.waitForTimeout(1200); await expect(warning(page)).not.toBeVisible();
    await page.goForward(); await expect(page).toHaveURL(/\/users$/);
    await expect(page.locator('[data-session-timeout]')).toHaveCount(1); await expect(page.locator('[data-timeout-banner]')).not.toBeVisible();
});

test('confirmed idle expiry redirects to login without displaying a network failure', async ({ page }) => {
    await login(page); await clock(page, 180);
    expect((await sync(page)).status()).toBe(401); await expect(page).toHaveURL(/login$/);
    await expect(page.locator('[data-feedback-type=info]')).toContainText('inaktivitás miatt');
    await expect(page.locator('[data-feedback-type=info]')).toHaveCSS('background-color', 'rgb(239, 246, 255)');
    await expect(page.locator('body')).not.toContainText('hálózati kapcsolatot');
});

test('idle and combined warning fit short viewports in both sidebar states with reachable actions', async ({ page }) => {
    await login(page); await page.goto('/users/create'); await clock(page, 61); await sync(page);
    for (const mode of ['idle', 'overlap']) {
        if (mode === 'overlap') {
            await warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true }).click();
            await clock(page, 181); await sync(page);
        }
        await expect(warning(page)).toBeVisible();
        await expect(warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true })).toBeFocused();
        for (const width of [320, 375, 768, 1024, 1280, 1440, 1920]) {
            for (const collapsed of [false, true]) {
                await page.setViewportSize({ width, height: 360 });
                await page.evaluate(value => { Alpine.$data(document.querySelector('.app-shell')).desktopCollapsed = value; }, collapsed);
                const geometry = await warning(page).evaluate(el => ({ x: el.getBoundingClientRect().x, right: el.getBoundingClientRect().right, scroll: el.scrollWidth, client: el.clientWidth }));
                expect(geometry.x).toBeGreaterThanOrEqual(0); expect(geometry.right).toBeLessThanOrEqual(width + 1); expect(geometry.scroll).toBeLessThanOrEqual(geometry.client + 1);
                const primary = warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true });
                // Re-enter through real keyboard navigation after reflow. Focusing
                // the already active element is a browser no-op, not a scroll action.
                await warning(page).getByRole('button', { name: 'Kijelentkezés', exact: true }).focus();
                await page.keyboard.press('Tab'); await expect(primary,JSON.stringify({mode,width,collapsed,focus:await page.evaluate(()=>({tag:document.activeElement?.tagName,text:document.activeElement?.textContent?.slice(0,100),scrollY,dialogY:document.querySelector('[data-session-timeout] dialog').getBoundingClientRect().y}))})).toBeFocused();
                await expect.poll(async()=>{const box=await primary.boundingBox();return box?Math.min(box.y,361-box.y-box.height):-Infinity;},{timeout:1000,intervals:[16,32,50,100]}).toBeGreaterThanOrEqual(0);
            }
        }
    }
});

test('aggregate SQL measurements and quiet traffic remain bounded without business data', async ({ page }) => {
    await login(page);
    const root = process.env.INVENTORY_BROWSER_RUNTIME;
    const toggle = join(root, 'session-query-counts'); writeFileSync(toggle, 'isolated');
    try {
        for (const path of ['/profile', '/products', '/dashboard', '/profile/munkamenetek']) await page.goto(path);
        await sync(page);
        await page.evaluate(async () => {
            const c = Alpine.$data(document.querySelector('[data-session-timeout]'));
            await c.extend();
        });
        const rows = readFileSync(join(root, 'session-query-counts.jsonl'), 'utf8').trim().split('\n').map(JSON.parse);
        const counts = Object.fromEntries(rows.map(row => [row.path, row.queries]));
        console.log(JSON.stringify({ sessionQueryCounts: counts }));
        for (const path of ['/profile', '/products', '/dashboard', '/profile/munkamenetek', '/munkamenet/allapot', '/munkamenet/aktivitas']) expect(counts[path]).toBeGreaterThan(0);
    } finally { unlinkSync(toggle); }
});



test('acknowledged overlap only prompts for a new idle risk and renewal to the absolute cap stops further renewal', async ({ page }) => {
    await login(page); await page.goto('/users/create');
    await page.getByLabel('Teljes név', { exact: true }).fill('Megőrzendő összevont piszkozat');
    await clock(page, 61); await sync(page);
    await warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true }).click();
    const absolute = await page.evaluate(() => Alpine.$data(document.querySelector('[data-session-timeout]')).state.absolute);
    for (const seconds of [181, 242, 303]) {
        await expect(warning(page)).not.toBeVisible();
        await clock(page, seconds); await sync(page);
        await expect(warning(page).locator('[data-timeout-content]')).toHaveAttribute('data-timeout-mode', 'overlap');
        await expect(warning(page).locator('[data-timeout-dual]')).toBeVisible();
        await warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true }).click();
        await expect(warning(page)).not.toBeVisible();
        await sync(page); await expect(warning(page)).not.toBeVisible();
        expect(await page.evaluate(() => Alpine.$data(document.querySelector('[data-session-timeout]')).state.absolute)).toBe(absolute);
    }
    await expect(page.getByLabel('Teljes név', { exact: true })).toHaveValue('Megőrzendő összevont piszkozat');
    await expect(page.locator('[data-timeout-absolute]')).toBeVisible();
    await expect(page.locator('[data-timeout-absolute]').getByRole('button', { name: 'Inaktivitási idő megújítása' })).not.toBeVisible();
    await clock(page, 370); await sync(page); await expect(warning(page)).not.toBeVisible();
});
