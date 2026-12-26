import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';

const fixture = (...args) => JSON.parse(execFileSync('php', ['tests/Browser/form-ux-fixture.php', ...args], { encoding: 'utf8' }));
async function login(page) {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím', { exact: true }).fill('warehouse-admin@example.test');
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/dashboard/);
}

test('új terméknél tudatos kategóriaválasztás kell, amely validációs hiba és szerkesztés után is megmarad', async ({ page }) => {
    const data = fixture('create');
    await login(page);
    await page.goto('/products/create');
    const category = page.getByLabel('Kategória', { exact: true });
    await expect(category).toHaveValue('');
    await expect(page.locator('[data-unsaved-changes]')).toBeHidden();
    const sku = 'NEW-' + data.sku;
    await page.getByLabel('Terméknév', { exact: true }).fill('Tudatos kategóriaválasztás');
    await page.getByLabel('Cikkszám (SKU)', { exact: true }).fill(sku);
    await page.getByLabel('Ár (Ft)', { exact: true }).fill('25.50');
    await page.getByRole('button', { name: 'Termék létrehozása', exact: true }).click();
    await expect(page).toHaveURL(/\/products\/create$/);
    expect(await category.evaluate(input => input.validity.valueMissing)).toBe(true);
    await expect(page.getByRole('button', { name: 'Termék létrehozása', exact: true })).toBeEnabled();
    await category.selectOption(String(data.category));
    await page.getByLabel('Ár (Ft)', { exact: true }).fill('-1');
    await page.locator('[data-native-form]').evaluate(form => { form.noValidate = true; });
    await page.getByRole('button', { name: 'Termék létrehozása', exact: true }).click();
    await expect(category).toHaveValue(String(data.category));
    await expect(page.getByLabel('Ár (Ft)', { exact: true })).toHaveAttribute('aria-invalid', 'true');
    await page.getByLabel('Ár (Ft)', { exact: true }).fill('25.50');
    await page.getByRole('button', { name: 'Termék létrehozása', exact: true }).click();
    await expect(page).toHaveURL(/\/products$/);
    await page.goto('/products?search=' + sku);
    const id = await page.locator('[data-product-id]').first().getAttribute('data-product-id');
    await page.goto('/products/' + id + '/edit');
    await expect(category).toHaveValue(String(data.category));
    await expect(page.getByRole('button', { name: 'Módosítások mentése', exact: true })).toBeVisible();
});

test('az űrlapok és adatlapok hét szélességen hosszú nevekkel is a képernyőn maradnak', async ({ page }) => {
    test.setTimeout(120000);
    const data = fixture('create');
    await login(page);
    const paths = ['/products/create', '/products/' + data.product + '/edit', '/products/' + data.product,
        '/categories/create', '/categories/' + data.category + '/edit', '/warehouses/create', '/warehouses/' + data.warehouse + '/edit',
        '/partners/create', '/partners/' + data.partner + '/edit', '/users/create', '/users/' + data.user, '/users/' + data.user + '/edit',
        '/profile', '/movements/create', '/transfers/create', '/atmozgatasok/uj-igeny', '/shipments/create'];
    const overflow = [];
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    for (const path of paths) {
        expect((await page.goto(path)).status(), path).toBe(200);
        await expect(page.locator('h1')).toHaveCount(1);
        for (const width of [320, 375, 768, 1024, 1440, 1920, 2048]) {
            await page.setViewportSize({ width, height: 800 });
            const scrollWidth = await page.evaluate(() => document.documentElement.scrollWidth);
            if (scrollWidth > width) overflow.push({ path, width, scrollWidth });
        }
    }
    expect(errors).toEqual([]);
    expect(overflow).toEqual([]);
});

test('a mentetlenség valódi eltérést követ, a decimális formázás és visszaállítás nem okoz hamis jelzést', async ({ page }) => {
    const data = fixture('create');
    await login(page);
    await page.goto('/products/' + data.product + '/edit');
    const dirty = page.locator('[data-unsaved-changes]');
    const name = page.getByLabel('Terméknév', { exact: true });
    await expect(dirty).toBeHidden();
    await name.fill('Másik név');
    await expect(dirty).toBeVisible();
    await name.fill(data.name);
    await expect(dirty).toBeHidden();
    await page.getByLabel('Ár (Ft)', { exact: true }).fill('100.2500');
    await expect(dirty).toBeHidden();
    await page.getByLabel('Bruttó tömeg (kg)', { exact: true }).fill('6');
    await expect(dirty).toBeVisible();
    await page.getByLabel('Bruttó tömeg (kg)', { exact: true }).fill('5.5');
    await expect(dirty).toBeHidden();
    await page.goto('/categories/' + data.category + '/edit');
    const parent = page.getByRole('combobox', { name: 'Szülő kategória', exact: true });
    await parent.fill('Browser');
    await parent.press('ArrowDown');
    await parent.press('Enter');
    await expect(dirty).toBeVisible();
    await page.getByRole('button', { name: 'Szülő kategória törlése a mezőből' }).click();
    await expect(dirty).toBeHidden();
});

test('a hibás mentés megőrzi a mezőket és a hibára mutató hivatkozás a mezőre visz', async ({ page }) => {
    const data = fixture('create');
    await login(page);
    await page.goto('/products/' + data.product + '/edit');
    const initialWeight = await page.getByLabel('Bruttó tömeg (kg)', { exact: true }).inputValue();
    await page.getByLabel('Terméknév', { exact: true }).fill('Megőrzendő szerkesztés');
    await page.getByLabel('Ár (Ft)', { exact: true }).fill('-1');
    await page.locator('[data-native-form]').evaluate(form => { form.noValidate = true; });
    await page.getByRole('button', { name: 'Módosítások mentése', exact: true }).click();
    const price = page.getByLabel('Ár (Ft)', { exact: true });
    await expect(price).toHaveValue('-1');
    await expect(price).toHaveAttribute('aria-invalid', 'true');
    await expect(page.getByLabel('Terméknév', { exact: true })).toHaveValue('Megőrzendő szerkesztés');
    await expect(page.getByLabel('Bruttó tömeg (kg)', { exact: true })).toHaveValue(initialWeight);
    await page.locator('[role="alert"] a[href="#product-price"]').click();
    await expect(price).toBeFocused();
    await expect(page.locator('[data-unsaved-changes]')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Módosítások mentése', exact: true })).toBeEnabled();
});

test('a lassú natív mentés dupla beküldése egyszer küldi el az adatokat és siker után tiszta az űrlap', async ({ page }) => {
    const data = fixture('create');
    await login(page);
    await page.goto('/products/' + data.product + '/edit');
    await page.getByLabel('Terméknév', { exact: true }).fill('Egyszer elmentett termék');
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    let writes = 0;
    await page.route('**/products/' + data.product, async route => {
        if (route.request().method() !== 'POST') return route.continue();
        writes++;
        await gate;
        await route.continue();
    });
    try {
        // Capture UI state in the submitting task, before the held native navigation starts.
        const state = await page.locator('[data-native-form]').evaluate(async form => {
            form.requestSubmit();
            form.requestSubmit();
            await Promise.resolve();
            const button = form.querySelector('button[type="submit"]');
            return { disabled: button.disabled, busy: button.getAttribute('aria-busy') };
        });
        expect(state).toEqual({ disabled: true, busy: 'true' });
        await expect.poll(() => writes).toBe(1);
    } finally { release(); }
    await expect(page).toHaveURL(/\/products$/);
    expect(writes).toBe(1);
    await page.goto('/products/' + data.product + '/edit');
    await expect(page.getByLabel('Terméknév', { exact: true })).toHaveValue('Egyszer elmentett termék');
    await expect(page.locator('[data-unsaved-changes]')).toBeHidden();
});

test('a Mégse változatlan űrlapon közvetlen, módosításnál megelőzi az adatvesztést', async ({ page }) => {
    await login(page);
    await page.goto('/warehouses/create');
    await page.getByLabel('Raktár neve', { exact: true }).fill('Mentetlen raktár');
    const pending = new Promise(resolve => page.once('dialog', async dialog => {
        expect(dialog.type()).toBe('beforeunload');
        await dialog.dismiss();
        resolve();
    }));
    await Promise.all([pending, page.getByRole('link', { name: 'Mégse', exact: true }).click({ noWaitAfter: true })]);
    await expect(page).toHaveURL(/\/warehouses\/create$/);
    await expect(page.getByLabel('Raktár neve', { exact: true })).toHaveValue('Mentetlen raktár');
    await page.getByLabel('Raktár neve', { exact: true }).fill('');
    await expect(page.locator('[data-unsaved-changes]')).toBeHidden();
    await page.getByRole('link', { name: 'Mégse', exact: true }).click();
    await expect(page).toHaveURL(/\/warehouses$/);
});

test('az alacsony fiókműveleti ablak görgethető, visszaadja a fókuszt, és beküldés közben nem zárható be', async ({ page }) => {
    const data = fixture('create');
    await login(page);
    await page.goto('/users/' + data.user);
    await page.setViewportSize({ width: 320, height: 360 });
    await page.evaluate(() => { document.documentElement.style.fontSize = '24px'; });
    const trigger = page.getByRole('button', { name: 'Műveletek: ' + data.userName, exact: true });
    const open = async () => {
        await trigger.click();
        await page.getByRole('menuitem', { name: 'Inaktiválás', exact: true }).click();
    };
    await open();
    const dialog = page.getByRole('dialog', { name: 'Inaktiválás', exact: true });
    await expect(dialog).toBeVisible();
    const box = await dialog.boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.width).toBeLessThanOrEqual(320);
    expect(box.height).toBeLessThanOrEqual(360);
    await page.keyboard.press('Escape');
    await expect(dialog).not.toBeVisible();
    await expect(trigger).toBeFocused();
    await open();
    await dialog.evaluate(element => {
        window.Alpine.$data(element.closest('[data-account-actions]')).saving = true;
        window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
    });
    await expect(dialog).not.toBeVisible();
    await open();
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    let writes = 0;
    await page.route('**/users/' + data.user + '/access', async route => {
        writes++;
        await gate;
        await route.continue();
    });
    try {
        const state = await dialog.getByRole('button', { name: 'Fiók inaktiválása', exact: true }).evaluate(async button => {
            const dialog = button.closest('dialog');
            button.click();
            await Promise.resolve();
            const cancel = new Event('cancel', { cancelable: true });
            dialog.dispatchEvent(cancel);
            return { open: dialog.open, prevented: cancel.defaultPrevented, busy: dialog.getAttribute('aria-busy'),
                cancelDisabled: dialog.querySelector('form[method="dialog"] button').disabled,
                message: dialog.querySelector('[role="status"]').textContent };
        });
        expect(state).toEqual({ open: true, prevented: true, busy: 'true', cancelDisabled: true, message: 'A művelet folyamatban van…' });
        await expect.poll(() => writes).toBe(1);
    } finally { release(); }
    await expect(dialog).not.toBeVisible();
    expect(writes).toBe(1);
    expect(fixture('read-user', String(data.user)).active).toBe(false);
});

test('a profil hibás jelszavai nem töltődnek vissza, a megőrzött oldal visszatérése is kiüríti őket', async ({ page }) => {
    await login(page);
    await page.goto('/profile');
    const email = page.getByLabel('E-mail', { exact: true });
    const emailPassword = page.getByLabel('Jelenlegi jelszó e-mail-cím módosításához', { exact: true });
    await email.fill('other-address@example.test');
    await emailPassword.fill('not-submitted-password');
    await email.fill('warehouse-admin@example.test');
    await expect(emailPassword).toBeDisabled();
    await expect(page.locator('form[action$="/profile"]').getByText('Mentetlen módosítások', { exact: true })).toBeHidden();
    await page.goto('/profile/jelszo');
    const form = page.locator('form[action$="/password"]');
    const current = page.getByLabel('Jelenlegi jelszó', { exact: true });
    const next = page.getByLabel('Új jelszó', { exact: true });
    const confirmation = page.getByLabel('Új jelszó megerősítése', { exact: true });
    await current.fill('wrong-sensitive-value');
    await next.fill('New-sensitive-value-123!');
    await confirmation.fill('Different-sensitive-value-123!');
    await form.getByRole('button', { name: 'Jelszó módosítása', exact: true }).click();
    await expect(current).toHaveAttribute('aria-invalid', 'true');
    for (const input of [current, next, confirmation]) await expect(input).toHaveValue('');
    await current.fill('browser-test-password');
    await next.fill('Another-sensitive-value-123!');
    await confirmation.fill('Another-sensitive-value-123!');
    // Server-rendered validation does not imply Alpine has initialized the restored form.
    // A real BFCache event targets an active page; wait for its observable dirty state first.
    await expect(form.getByText('Mentetlen módosítások', { exact: true })).toBeVisible();
    await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
    for (const input of [current, next, confirmation]) await expect(input).toHaveValue('');
    await expect(form.getByText('Mentetlen módosítások', { exact: true })).toBeHidden();
    await expect(form.getByRole('button', { name: 'Jelszó módosítása', exact: true })).toBeEnabled();
});
