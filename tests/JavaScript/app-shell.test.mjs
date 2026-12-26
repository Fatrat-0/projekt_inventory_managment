import { test } from 'node:test';
import assert from 'node:assert/strict';
import appShell from '../../resources/js/components/app-shell.js';

test('mobile navigation owns the complete Tab sequence even when native focus would skip links', t => {
    const original = globalThis.document;
    t.after(() => { if (original === undefined) delete globalThis.document; else globalThis.document = original; });
    const targets = Array.from({ length: 3 }, () => ({ getClientRects: () => [1], focus() { globalThis.document.activeElement = this; } }));
    globalThis.document = { activeElement: targets[0] };
    const c = appShell(); c.$refs = { navigationDialog: { querySelectorAll: () => targets } };
    let prevented = 0;
    const press = shiftKey => c.trapNavigationFocus({ shiftKey, preventDefault() { prevented++; } });
    press(false); assert.equal(document.activeElement, targets[1]);
    press(false); assert.equal(document.activeElement, targets[2]);
    press(false); assert.equal(document.activeElement, targets[0]);
    press(true); assert.equal(document.activeElement, targets[2]);
    assert.equal(prevented, 4);
    c.trapNavigationFocus({ ctrlKey: true, preventDefault() { throw new Error('Browser shortcut was captured'); } });
});

test('closing a mobile drawer explicitly restores the trigger once even if native close is delivered later', t => {
    const original = globalThis.document;
    globalThis.document = { body: { style: { overflow: 'hidden' } } };
    t.after(() => { if (original === undefined) delete globalThis.document; else globalThis.document = original; });
    const c = appShell(); let focused = 0;
    c.mobileOpen = true; c.previousOverflow = 'auto'; c.$nextTick = fn => fn();
    c.$refs = { navigationDialog: { open: false }, navigationTrigger: { getClientRects: () => [1], focus() { focused++; } } };
    c.onNavigationClosed(); c.onNavigationClosed();
    assert.equal(focused, 1); assert.equal(document.body.style.overflow, 'auto'); assert.equal(c.mobileOpen, false);
});
