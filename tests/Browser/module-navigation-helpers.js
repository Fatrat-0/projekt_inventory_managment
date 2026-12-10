import {expect} from '@playwright/test';

export async function openModuleLink(navigation, name) {
    await expect(navigation).toHaveAttribute('data-ready','');
    const link=navigation.getByRole('link',{name,exact:true});
    if (!await link.isVisible()) {
        const more=navigation.locator('[data-module-more]');
        await expect(more).toBeVisible();await more.click();
    }
    await expect(link).toBeVisible();return link;
}
