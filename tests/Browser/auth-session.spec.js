import { test, expect } from '@playwright/test';

test('restored login with lost session recovers safely and a fresh login succeeds', async ({ page, context }) => {
    const response = await page.goto('/login');
    expect(response.headers()['cache-control']).toContain('no-store');
    const staleToken = await page.locator('input[name="_token"]').inputValue();
    await page.getByLabel('E-mail-cím', { exact: true }).fill('browser@example.test');
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    // Keep the old HTML, but lose the session cookie as after expiry/browser restore.
    await context.clearCookies();
    const submitted = page.waitForResponse(r => r.url().endsWith('/login') && r.request().method() === 'POST');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    expect((await submitted).status()).toBe(303);
    await expect(page).toHaveURL(/\/login$/);
    await expect(page.locator('[data-feedback-type=warning]')).toContainText('A bejelentkezési űrlap lejárt.');
    await expect(page.locator('[data-feedback-type=warning]')).toHaveCSS('background-color', 'rgb(255, 251, 235)');
    await expect(page.getByLabel('Jelszó', { exact: true })).toBeFocused();
    await expect(page.getByLabel('E-mail-cím', { exact: true })).toHaveValue('browser@example.test');
    await expect(page.getByLabel('Jelszó', { exact: true })).toHaveValue('');
    expect(await page.locator('input[name="_token"]').inputValue()).not.toBe(staleToken);
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/\/dashboard$/);
});

test('fresh login after session loss retains the requested protected page', async ({ page, context }) => {
    await page.goto('/products?search=Alpha');
    await expect(page).toHaveURL(/\/login$/);
    await page.getByLabel('E-mail-cím', { exact: true }).fill('browser@example.test');
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/\/products\?search=Alpha$/);
    await context.clearCookies();
    await page.reload();
    await expect(page).toHaveURL(/\/login$/);
    await page.getByLabel('E-mail-cím', { exact: true }).fill('browser@example.test');
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/\/products\?search=Alpha$/);
});


test('bad credentials are an explicit error and normal logout is an explicit success', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím', { exact: true }).fill('browser@example.test');
    await page.getByLabel('Jelszó', { exact: true }).fill('incorrect-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page.locator('[data-feedback-type=error]')).toHaveText('A bejelentkezés nem sikerült. Ellenőrizd az e-mail-címedet és a jelszavadat.');
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/dashboard/);
    await page.evaluate(() => document.querySelector('form[action$="/logout"]').requestSubmit());
    await expect(page).toHaveURL(/login$/);
    await expect(page.locator('[data-feedback-type=success]')).toContainText('Sikeresen kijelentkeztél.');
});
