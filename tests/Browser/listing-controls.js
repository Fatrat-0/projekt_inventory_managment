import { expect } from '@playwright/test';

export async function openFilters(page) {
    const button = page.locator('[data-listing-filter-trigger]');
    await expect(button).toBeVisible();
    if (await button.getAttribute('aria-expanded') === 'false') await button.click();
}

export async function applyFilters(page) {
    await page.locator('[data-listing-filter-apply]').click();
}

export async function sortList(page, field, direction = null) {
    await page.locator('[data-listing-sort-trigger]').click();
    const dialog = page.getByRole('dialog', { name: 'Rendezés beállítása' });
    await expect(dialog).toBeVisible();
    await dialog.getByLabel('Elsődleges szempont').selectOption(field);
    if (direction) await dialog.getByLabel('Elsődleges irány').selectOption(direction);
    await dialog.getByRole('button', { name: 'Rendezés alkalmazása' }).click();
}
