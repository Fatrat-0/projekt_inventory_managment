import { test } from 'node:test';
import assert from 'node:assert/strict';
import moduleNavigation from '../../resources/js/components/module-navigation.js';

test('a null WebKit focus target cannot remove a menu link before click activation', () => {
    const c = moduleNavigation(); let closes = 0;
    const trigger = {}, inside = {}, outside = {};
    c.$refs = { trigger, menu: { contains: target => target === inside } };
    c.close = () => closes++;
    c.leave({ relatedTarget: null }); c.leave({ relatedTarget: inside }); c.leave({ relatedTarget: trigger });
    assert.equal(closes, 0);
    c.leave({ relatedTarget: outside }); assert.equal(closes, 1);
});
