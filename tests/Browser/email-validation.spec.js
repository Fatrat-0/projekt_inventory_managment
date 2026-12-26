import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
test.use({ trace: 'off', screenshot: 'off', video: 'off' });
async function login(page) {
    const user = JSON.parse(execFileSync('php', ['tests/Browser/mfa-fixture.php', 'create', 'admin', ''], { encoding: 'utf8' }));
    await page.goto('/login'); await page.locator('#email').fill(user.email); await page.locator('#password').fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click(); await expect(page).toHaveURL(/dashboard/);
    return user;
}
const formatMessage = 'Adj meg érvényes e-mail-címet, például: nev@pelda.hu.';
async function invalid(page, input) {
    await input.fill('nincskukac'); await input.evaluate(el => el.reportValidity());
    await expect(input).toHaveAttribute('aria-invalid', 'true');
    const id = (await input.getAttribute('aria-describedby')).split(' ').find(id => id.startsWith('email-format-error-'));
    await expect(page.locator(`#${id}`)).toHaveText(formatMessage);
    await expect(input).toHaveAttribute('data-email-invalid', '');
    await input.fill("nev+doboz.o'hara@pelda.hu");
    await expect(input).toHaveAttribute('aria-invalid', 'false'); await expect(page.locator(`#${id}`)).toBeHidden();
    expect(await input.evaluate(el => el.validity.valid)).toBe(true);
}
for (const path of ['/login', '/forgot-password', 'password-reset']) {
    test(`public email feedback is Hungarian without account lookup: ${path}`, async ({ page }) => {
        const url = path === 'password-reset' ? execFileSync('php', ['tests/Browser/email-validation-fixture.php'], { encoding: 'utf8' }).trim() : path;
        await page.goto(url); const email = page.locator('input[type=email]');
        await invalid(page, email); await email.clear(); await email.evaluate(el => el.reportValidity());
        await expect(page.getByText('Add meg az e-mail-címet.', { exact: true })).toBeVisible();
    });
}
test('create and edit user and own profile share email feedback without losing other fields', async ({ page }) => {
    const user = await login(page);
    for (const path of ['/users/create', `/users/${user.id}/edit`, '/profile']) {
        await page.goto(path); const name = page.locator('input[name=name]'), email = page.locator('input[type=email]');
        await name.fill('Megőrzött név'); await invalid(page, email); await expect(name).toHaveValue('Megőrzött név');
        await expect(page.locator('dialog[open]')).toHaveCount(0);
    }
});
test('optional partner email accepts empty and clears stale format feedback', async ({ page }) => {
    await login(page); await page.goto('/partners/create'); const email = page.locator('input[type=email]');
    await invalid(page, email); await email.clear(); await expect(email).toHaveAttribute('aria-invalid', 'false');
    expect(await email.evaluate(el => el.checkValidity())).toBe(true);
});

test('leaving an invalid email cannot move the Save button between pointerdown and click', async ({ page }) => {
    await login(page); await page.goto('/partners/create');
    await page.getByLabel('Név / Cégnév', { exact: true }).fill('Kattintási próba');
    await page.getByLabel('E-mail', { exact: true }).fill('nincskukac');
    await page.getByRole('button', { name: 'Partner mentése', exact: true }).click();
    await expect(page.getByText(formatMessage, { exact: true })).toBeVisible();
    await expect(page.getByLabel('E-mail', { exact: true })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Partner mentése', exact: true })).toBeEnabled();
});
test('invalid creation email cannot open confirmation or submit even with other valid fields', async ({ page }) => {
    await login(page); await page.goto('/users/create');
    await page.locator('[name=name]').fill('Validációs próba'); await page.locator('[name=email]').fill('hibascim');
    await page.locator('#account-role').selectOption('admin');
    await page.getByRole('radio', { name: 'Ideiglenes jelszó', exact: true }).check();
    await page.locator('[name=password]').fill('Egyedi tesztelési jelmondat 2026!');
    await page.locator('[name=password_confirmation]').fill('Egyedi tesztelési jelmondat 2026!');
    let submitted = 0; page.on('request', r => { if (r.method() === 'POST' && new URL(r.url()).pathname === '/users') submitted++; });
    await page.getByRole('button', { name: 'Felhasználó létrehozása', exact: true }).click();
    await expect(page.getByText(formatMessage, { exact: true })).toBeVisible();
    await expect(page.getByRole('dialog', { name: 'Fiók mentésének megerősítése' })).not.toBeVisible(); expect(submitted).toBe(0);
    await page.locator('[name=email]').fill('valid-'+Date.now()+'@example.test');
    await page.getByRole('button', { name: 'Felhasználó létrehozása', exact: true }).click();
    await expect(page.getByRole('dialog', { name: 'Fiók mentésének megerősítése' })).toBeVisible(); expect(submitted).toBe(0);
});
