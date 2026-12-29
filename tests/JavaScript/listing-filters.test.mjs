import { test } from 'node:test';
import assert from 'node:assert/strict';
import listingFilters from '../../resources/js/components/listing-filters.js';

test('implicit submit inside the panel uses current values while an explicit search keeps applied filters', () => {
    const previousDocument = globalThis.document;
    const previousSelect = globalThis.HTMLSelectElement;
    globalThis.HTMLSelectElement = class {};
    const field = { name: 'date_from', type: 'date', value: '2026-10-01', checked: false };
    const trigger = { setAttribute() {}, focus() {} };
    const form = { querySelector: () => trigger, addEventListener() {}, removeEventListener() {} };
    const component = listingFilters();
    component.$el = { id: 'filters', closest: () => form, querySelectorAll: () => [field], contains: value => value === field };
    component.init();
    component.open = true;
    field.value = '2026-11-21';
    try {
        globalThis.document = { activeElement: field };
        component.beforeSubmit({ submitter: { matches: () => false } });
        const data = new FormData(); data.set('date_from', field.value);
        component.prepareData({ formData: data });
        assert.equal(data.get('date_from'), '2026-11-21');

        globalThis.document.activeElement = {};
        component.beforeSubmit({ submitter: { matches: () => false } });
        const searchData = new FormData(); searchData.set('date_from', field.value);
        component.prepareData({ formData: searchData });
        assert.equal(searchData.get('date_from'), '2026-10-01');

        component.beforeSubmit({ submitter: { matches: () => true } });
        const applyData = new FormData(); applyData.set('date_from', field.value);
        component.prepareData({ formData: applyData });
        assert.equal(applyData.get('date_from'), '2026-11-21');
        component.close();
        assert.equal(field.value, '2026-10-01');
        assert.equal(component.open, false);
    } finally {
        component.destroy();
        globalThis.document = previousDocument;
        globalThis.HTMLSelectElement = previousSelect;
    }
});
