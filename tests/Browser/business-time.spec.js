import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';
const formatterSource = readFileSync(new URL('../../resources/js/components/business-time.js', import.meta.url), 'utf8');

test.use({ trace: 'off', screenshot: 'off', video: 'off' });
for (const timezoneId of ['UTC', 'Europe/Budapest', 'America/New_York']) {
    test(`session HTML, dynamic deadlines and shared formatter agree in ${timezoneId}`, async ({ browser, baseURL }) => {
        for (const [instant, display] of [
            ['2026-01-05T07:03:00Z', '2026.01.05. 08:03'],
            ['2026-07-15T22:30:00Z', '2026.07.16. 00:30'],
            ['2026-10-25T00:30:00Z', '2026.10.25. 02:30'],
            ['2026-10-25T01:30:00Z', '2026.10.25. 02:30'],
        ]) {
            const context = await browser.newContext({ baseURL, timezoneId });
            try {
                await context.addCookies([{ name: 'inventory_browser_test_time', value: instant, url: baseURL }]);
                const page = await context.newPage();
                await page.goto('/login');
                await page.getByLabel('E-mail-cím', { exact: true }).fill('warehouse-admin@example.test');
                await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
                await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
                await expect(page).toHaveURL(/\/dashboard$/);
                await page.goto('/profile/munkamenetek');
                const login = page.locator('[data-current-session] time').first();
                await expect(login).toHaveText(display);
                expect(Date.parse(await login.getAttribute('datetime'))).toBe(Date.parse(instant));
                const formatted = await page.evaluate(async ({ source, instant }) => {
                    const url = URL.createObjectURL(new Blob([source], { type: 'text/javascript' }));
                    try { return (await import(url)).formatBusinessTime(instant); }
                    finally { URL.revokeObjectURL(url); }
                }, { source: formatterSource, instant });
                expect(formatted).toBe(display);
                const initial = await page.locator('[data-security-idle]').textContent();
                const state = await page.evaluate(async () => {
                    const component = Alpine.$data(document.querySelector('[data-session-timeout]'));
                    const response = await fetch('/munkamenet/allapot', { headers: { Accept: 'application/json', 'X-Session-Page': component.state.scope } });
                    return { status: response.status, data: await response.json() };
                });
                expect(state.status).toBe(200);
                expect(state.data.presentation.idle).toBe(initial.trim());
                expect(state.data.server_now).toBe(Date.parse(instant) / 1000);
                expect(state.data.idle - state.data.server_now).toBe(900);
                await page.evaluate(() => window.dispatchEvent(new Event('online')));
                await expect(page.locator('[data-security-idle]')).toHaveText(initial.trim());
            } finally { await context.close(); }
        }
    });
}
