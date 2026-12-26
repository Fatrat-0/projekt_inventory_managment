import { expect, test } from '@playwright/test';

const picker = page => page.getByRole('button', { name: 'Táblázat oszlopai', exact: true });
const panel = page => page.getByRole('dialog', { name: 'Táblázat oszlopai', exact: true });
async function login(page) {
    await page.goto('/login');
    await page.getByLabel('E-mail-cím', { exact: true }).fill('warehouse-admin@example.test');
    await page.getByLabel('Jelszó', { exact: true }).fill('browser-test-password');
    await page.getByRole('button', { name: 'Bejelentkezés', exact: true }).click();
    await expect(page).toHaveURL(/dashboard/);
}
async function geometry(page) {
    const trigger = await picker(page).boundingBox();
    const popup = await panel(page).boundingBox();
    const viewport = page.viewportSize();
    expect(popup.x).toBeGreaterThanOrEqual(7);
    expect(popup.x + popup.width).toBeLessThanOrEqual(viewport.width - 7);
    expect(popup.y).toBeGreaterThanOrEqual(7);
    expect(popup.y + popup.height).toBeLessThanOrEqual(viewport.height - 7);
    const direction = await panel(page).getAttribute('data-placement');
    if (direction === 'above') expect(Math.abs(popup.y + popup.height - trigger.y + 4)).toBeLessThanOrEqual(1);
    else expect(Math.abs(popup.y - trigger.y - trigger.height - 4)).toBeLessThanOrEqual(1);
    return { trigger, popup };
}

test('a magas oszloppanel az ikonhoz kapcsolódik eltérő ablakmagasságoknál és görgetés után', async ({ page }) => {
    await login(page);
    await page.goto('/stock?sort_by=product_name&sort_dir=asc&then_by=warehouse_name&then_dir=desc');
    await page.getByRole('button', { name: 'Táblázatos nézet', exact: true }).click();
    for (const [width, height] of [[1920, 1080], [1920, 900], [1920, 800], [1440, 900], [1366, 768], [1024, 768], [375, 667], [320, 568]]) {
        await page.setViewportSize({ width, height });
        await page.evaluate(() => window.scrollTo(0, 0));
        await picker(page).click();
        await expect(panel(page)).toBeVisible();
        await geometry(page);
        await expect(panel(page).getByRole('button', { name: 'Alapbeállítások visszaállítása' })).toBeInViewport();
        await panel(page).getByRole('button', { name: 'Alapbeállítások visszaállítása' }).click();
        await geometry(page);
        await page.keyboard.press('Escape');
        await expect(picker(page)).toBeFocused();
        await page.evaluate(() => window.scrollBy(0, 60));
        await picker(page).click();
        await geometry(page);
        await page.keyboard.press('Escape');
    }
});

test('a nyitott panel magasságváltáskor és táblázatgörgetéskor is követi az ikont', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await login(page);
    await page.goto('/stock');
    await picker(page).click();
    await page.setViewportSize({ width: 1440, height: 700 });
    await expect(panel(page)).toBeVisible();
    await geometry(page);
    await page.evaluate(() => window.scrollBy(0, 40));
    await expect.poll(async () => {
        const trigger = await picker(page).boundingBox();
        const popup = await panel(page).boundingBox();
        const above = await panel(page).getAttribute('data-placement') === 'above';
        return Math.abs(above ? popup.y + popup.height - trigger.y + 4 : popup.y - trigger.y - trigger.height - 4);
    }).toBeLessThanOrEqual(1);
    const list = panel(page).locator('[data-listing-column-options]');
    expect(await list.evaluate(node => node.scrollHeight > node.clientHeight)).toBe(true);
    await list.evaluate(node => { node.scrollTop = node.scrollHeight; });
    await expect(panel(page).getByRole('heading')).toBeInViewport();
    await expect(panel(page).getByRole('button', { name: 'Alapbeállítások visszaállítása', exact: true })).toBeInViewport();
    await page.keyboard.press('Escape');
    const scroller = page.locator('[data-stock-table]');
    await scroller.locator('table').evaluate(node => { node.style.minWidth = '120rem'; });
    await scroller.evaluate(node => { node.scrollLeft = 180; });
    await picker(page).click();
    await geometry(page);
    await scroller.evaluate(node => { node.scrollLeft = 360; });
    await expect.poll(async () => {
        const { trigger, popup } = await geometry(page);
        return Math.abs(trigger.x + trigger.width - (popup.x + popup.width));
    }).toBeLessThanOrEqual(1);
});

test('az automatikus nézetváltás bezárja az eltűnő oszlopválasztót', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await login(page);
    await page.goto('/products');
    await picker(page).click();
    await expect(panel(page)).toBeVisible();
    await page.setViewportSize({ width: 375, height: 667 });
    await expect(page.getByRole('button', { name: 'Kártyás nézet' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('[data-listing-columns-panel]:popover-open')).toHaveCount(0);
    const fields = page.getByRole('button', { name: 'Mezők', exact: true });
    await fields.click();
    await expect(page.getByRole('dialog', { name: 'Kártyák mezői' })).toBeVisible();
    await page.setViewportSize({ width: 1440, height: 900 });
    await expect(page.getByRole('button', { name: 'Táblázatos nézet' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('[data-listing-columns-panel]:popover-open')).toHaveCount(0);
    await picker(page).click();
    await expect(panel(page)).toBeVisible();
});

test('nagyított szöveggel alacsony ablakban is elérhető a panel címe és visszaállítása', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 256 });
    await login(page);
    await page.goto('/stock');
    await page.evaluate(() => { document.documentElement.style.fontSize = '24px'; });
    await page.getByRole('button', { name: 'Kártyás nézet', exact: true }).click();
    await page.getByRole('button', { name: 'Mezők', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Kártyák mezői' });
    await expect(dialog).toBeVisible();
    const footer = dialog.getByRole('button', { name: 'Alapbeállítások visszaállítása' });
    await expect(footer).toBeInViewport({ ratio: 1 });
    await expect(dialog.getByRole('heading')).toBeInViewport({ ratio: 1 });
    expect(await dialog.locator('[data-listing-column-options]').evaluate(node => node.clientHeight)).toBeGreaterThan(30);
    expect(await dialog.evaluate(node => {
        const button = node.querySelector(':scope > button').getBoundingClientRect();
        const rect = node.getBoundingClientRect();
        return button.bottom <= rect.bottom;
    })).toBe(true);
    await footer.click();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('button', { name: 'Mezők', exact: true })).toBeFocused();
});
