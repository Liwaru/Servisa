import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

function setup() {
    const events = new Map();
    let focused;
    const node = name => ({
        open: false, addEventListener() {}, setAttribute() {}, focus() { focused = name; },
        classList: { toggle() {}, contains: () => false }, contains(target) { return target === this; },
    });
    const bell = node('bell'), summary = node('summary'), profile = node('profile');
    bell.querySelector = () => summary;
    const nodes = { '.account-bell': bell, '.d-profile': profile };
    vm.runInNewContext(readFileSync(new URL('../public/js/customer-dashboard.js', import.meta.url), 'utf8'), {
        document: { querySelector: key => nodes[key] ?? node(key), body: node('body'), addEventListener: (key, fn) => events.set(key, fn) },
        window: { matchMedia: () => ({ matches: false, addEventListener() {} }) },
    });
    return { bell, events, focused: () => focused };
}

test('bell Escape closes dropdown and returns keyboard focus to summary', () => {
    const s = setup(); s.bell.open = true;
    s.events.get('keydown')({ key: 'Escape' });
    assert.equal(s.bell.open, false); assert.equal(s.focused(), 'summary');
});

test('bell clicks inside stay open and outside clicks dismiss', () => {
    const s = setup(); s.bell.open = true;
    s.events.get('click')({ target: s.bell }); assert.equal(s.bell.open, true);
    s.events.get('click')({ target: {} }); assert.equal(s.bell.open, false);
});
