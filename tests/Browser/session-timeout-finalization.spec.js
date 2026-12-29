import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';

const origin = Date.parse('2026-01-05T08:03:00Z') / 1000;
const raw = (file, ...args) => execFileSync('php', [`tests/Browser/${file}.php`, ...args.map(String)], { encoding: 'utf8' }).trim();
const warning = page => page.locator('[data-session-timeout] dialog');
test.use({ trace: 'off', screenshot: 'off', video: 'off' });
async function clock(page, seconds = 0) {
    await page.context().addCookies([{ name: 'inventory_browser_test_time', value: new Date((origin + seconds) * 1000).toISOString().replace('.000Z', 'Z'), url: test.info().project.use.baseURL }]);
}
async function login(page) {
    const user = JSON.parse(raw('mfa-fixture', 'create', 'admin', ''));
    await clock(page); await page.goto('/login');
    await page.getByLabel('E-mail-cím', { exact: true }).fill(user.email);
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/dashboard/); return user;
}
async function sync(page, event = 'online') {
    await page.waitForFunction(() => !Alpine.$data(document.querySelector('[data-session-timeout]')).busy);
    const response = page.waitForResponse(r => r.url().endsWith('/munkamenet/allapot'));
    await page.evaluate(event => window.dispatchEvent(new Event(event)), event);
    return (await response).json();
}

test('acknowledgement itself cannot send a queued sampled activity or change either server deadline', async ({ page }) => {
    const user = await login(page); await page.goto('/users/create');
    const activity = page.waitForResponse(r => r.url().endsWith('/munkamenet/aktivitas'));
    await page.getByLabel('Teljes név', { exact: true }).fill('Első valódi szerkesztés'); await activity;
    await page.getByLabel('Teljes név', { exact: true }).fill('Megőrzendő második szerkesztés');
    await expect.poll(() => page.evaluate(() => Alpine.$data(document.querySelector('[data-session-timeout]')).pendingInput)).toBe(true);
    raw('session-timeout-fixture', 'absolute', user.id, origin, 180);
    await clock(page, 61); await sync(page); await expect(warning(page)).toBeVisible();
    const before = JSON.parse(raw('session-timeout-fixture', 'state', user.id, origin + 61));
    let posts = 0; page.on('request', r => { if (r.url().endsWith('/munkamenet/aktivitas')) posts++; });
    await warning(page).getByRole('button', { name: 'Vissza a munkához', exact: true }).click();
    // Accelerate only the already-existing sampling interval; no new user edit occurs.
    await page.evaluate(() => { const c = Alpine.$data(document.querySelector('[data-session-timeout]')); c.lastActivity = performance.now() - 60001; c.sendActivity(); });
    await sync(page); expect(posts).toBe(0);
    const after = JSON.parse(raw('session-timeout-fixture', 'state', user.id, origin + 61));
    expect(after.timing.idle).toBe(before.timing.idle); expect(after.timing.absolute).toBe(before.timing.absolute);
    await expect(page.getByLabel('Teljes név', { exact: true })).toHaveValue('Megőrzendő második szerkesztés');
    const genuine = page.waitForResponse(r => r.url().endsWith('/munkamenet/aktivitas'));
    await page.getByLabel('Teljes név', { exact: true }).fill('Új valódi aktivitás a nyugtázás után');
    expect((await genuine).status()).toBe(200); expect(posts).toBe(1);
    expect(JSON.parse(raw('session-timeout-fixture', 'state', user.id, origin + 61)).timing.absolute).toBe(before.timing.absolute);
});

async function assertCard(page, timing) {
    for (const field of ['idle', 'absolute', 'effective', 'reason']) {
        await expect(page.locator(`[data-security-${field}]`)).toHaveText(timing.presentation[field]);
    }
    for (const field of ['idle', 'absolute', 'effective']) {
        await expect(page.locator(`[data-security-${field}]`)).toHaveText(/^\d{4}\.\d{2}\.\d{2}\. \d{2}:\d{2}$/);
    }
}

for (const mode of ['idle', 'overlap', 'absolute', 'tie']) {
    test(`exactly two warning actions, authoritative deadline and proper continuation: ${mode}`, async ({ page }) => {
        const user = await login(page); await page.goto('/profile/munkamenetek');
        raw('session-timeout-fixture', mode, user.id, origin, mode === 'absolute' ? 180 : 90);
        const before = await sync(page); await assertCard(page, before);
        await expect(warning(page)).toBeVisible();
        await expect(warning(page).locator('[data-timeout-content]')).toHaveAttribute('data-timeout-mode', mode === 'tie' ? 'absolute' : mode);
        await expect(warning(page).locator('[data-security-actions] button:visible')).toHaveCount(2);
        let posts = 0; page.on('request', r => { if (r.url().endsWith('/munkamenet/aktivitas')) posts++; });
        if (mode === 'idle' || mode === 'overlap') {
            await expect(warning(page).getByRole('button', { name: 'Vissza a munkához', exact: true })).not.toBeVisible();
            const response = page.waitForResponse(r => r.url().endsWith('/munkamenet/aktivitas'));
            await expect(warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true })).toBeFocused();
            await page.keyboard.press('Enter');
            const accepted = await response;
            expect(accepted.request().postDataJSON()).toEqual({ continue: true });
            const after = await accepted.json(); expect(after.absolute).toBe(before.absolute); expect(after.idle).toBeGreaterThan(before.idle);
            await expect(warning(page)).not.toBeVisible(); await assertCard(page, after); expect(posts).toBe(1);
            if (mode === 'overlap') {
                expect(after.effective).toBe(after.absolute);
                await expect(page.locator('[data-security-reason]')).toHaveText('A maximális munkamenet-élettartam elérése miatt.');
                await expect(page.locator('[data-timeout-absolute]')).toBeVisible();
            }
        } else {
            await expect(warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true })).not.toBeVisible();
            await expect(warning(page).getByRole('button', { name: 'Vissza a munkához', exact: true })).toBeFocused();
            await page.keyboard.press('Enter'); await expect(warning(page)).not.toBeVisible();
            await assertCard(page, await sync(page)); expect(posts).toBe(0);
        }
        await sync(page); await expect(warning(page)).not.toBeVisible();
    });
}

test('date formatting remains stable through visibility, restored pages, native tab focus, history and list refresh', async ({ page, context }) => {
    const user = await login(page); await page.goto('/profile/munkamenetek'); await assertCard(page, await sync(page));
    for (const kind of ['visibilitychange', 'pageshow']) {
        const response = page.waitForResponse(r => r.url().endsWith('/munkamenet/allapot'));
        await page.evaluate(kind => {
            Alpine.$data(document.querySelector('[data-session-timeout]')).lastStatus = performance.now() - 6001;
            if (kind === 'visibilitychange') document.dispatchEvent(new Event(kind));
            else { window.dispatchEvent(new PageTransitionEvent('pagehide', { persisted: true })); window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })); }
        }, kind);
        await assertCard(page, await (await response).json());
    }
    const other = await context.newPage(); await other.goto('/profile');
    await page.evaluate(() => Alpine.$data(document.querySelector('[data-session-timeout]')).lastStatus = performance.now() - 6001);
    await page.bringToFront(); await assertCard(page, await sync(page, 'focus')); await other.close();
    await page.goto('/products'); await page.goBack(); await expect(page).toHaveURL(/profile\/munkamenetek/);
    await assertCard(page, await sync(page)); await page.goForward(); await page.goBack();
    const refresh = page.waitForResponse(r => r.request().isNavigationRequest() && r.url().includes('/profile/munkamenetek'));
    await page.getByRole('link', { name: 'Lista frissítése', exact: true }).click();
    const initial = await (await refresh).text();
    const timing = JSON.parse(raw('session-timeout-fixture', 'state', user.id, origin)).timing;
    expect(initial).toContain(`data-security-idle>${timing.presentation.idle}</dd>`); await assertCard(page, timing);
    await expect(page.locator('[data-timeout-banner]')).not.toBeVisible();
});

test('an obsolete JSON response cannot restore old deadline dates or their reason', async ({ page }) => {
    await login(page); await page.goto('/profile/munkamenetek');
    let release, started;
    const gate = new Promise(resolve => release = resolve), ready = new Promise(resolve => started = resolve);
    await page.route('**/munkamenet/allapot', async route => {
        const response = await route.fetch(); const body = await response.body(); started(); await gate;
        await route.fulfill({ response, body }).catch(() => {});
    }, { times: 1 });
    await page.evaluate(() => window.dispatchEvent(new Event('online'))); await ready; await clock(page, 61);
    const accepted = page.waitForResponse(r => r.url().endsWith('/munkamenet/aktivitas'));
    await page.evaluate(() => Alpine.$data(document.querySelector('[data-session-timeout]')).extend());
    const latest = await (await accepted).json(); await assertCard(page, latest); release();
    await assertCard(page, await sync(page)); await assertCard(page, latest);
});

for (const form of ['create', 'edit', 'movement']) {
    test(`continuation preserves the ${form} draft and never submits the business form`, async ({ page }) => {
        const user = await login(page);
        await page.goto(form === 'movement' ? '/movements/create' : form === 'edit' ? `/users/${user.id}/edit` : '/users/create');
        const input = page.locator(form === 'movement' ? '#movement-reference' : '[name=name]');
        await input.fill('Megőrzendő űrlapadat');
        await page.waitForFunction(() => !Alpine.$data(document.querySelector('[data-session-timeout]')).busy);
        raw('session-timeout-fixture', 'overlap', user.id, origin, 90); await sync(page);
        let businessWrites = 0;
        page.on('request', r => { if (r.method() !== 'GET' && !r.url().endsWith('/munkamenet/aktivitas')) businessWrites++; });
        await warning(page).getByRole('button', { name: 'Munkamenet folytatása', exact: true }).click();
        await expect(warning(page)).not.toBeVisible(); await expect(input).toHaveValue('Megőrzendő űrlapadat');
        expect(businessWrites).toBe(0);
    });
}

test('initial HTML and focus-driven status refresh use exactly the same date text', async ({ page }) => {
    await login(page);
    const response = await page.goto('/profile/munkamenetek');
    const html = await response.text();
    expect(html).toMatch(/data-security-idle[^>]*>2026\.01\.05\. 09:18</);
    await expect(page.locator('[data-security-idle]')).toHaveText('2026.01.05. 09:18');
    await page.evaluate(() => Alpine.$data(document.querySelector('[data-session-timeout]')).lastStatus = performance.now() - 6001);
    await sync(page, 'focus');
    await expect(page.locator('[data-security-idle]')).toHaveText('2026.01.05. 09:18');
});
