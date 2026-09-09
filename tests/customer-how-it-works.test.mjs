import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../public/js/customer-how-it-works.js', import.meta.url), 'utf8');
function setup(reduced = false) {
    const timers = new Map(), bodyClasses = new Set(), windowEvents = new Map();
    let id = 0, focus = null;
    const element = name => {
        const handlers = new Map(), classes = new Set();
        return { handlers, addEventListener: (event, fn) => handlers.set(event, fn),
            focus: () => { focus = name; }, classList: { add: c => classes.add(c), remove: c => classes.delete(c), contains: c => classes.has(c) } };
    };
    const trigger = element('trigger'), x = element('x'), dismiss = element('dismiss'), cta = element('cta'), modal = element('modal');
    modal.open = false;
    modal.showModal = () => { modal.open = true; };
    modal.close = () => { modal.open = false; modal.handlers.get('close')(); };
    modal.getBoundingClientRect = () => ({ left: 100, right: 900, top: 100, bottom: 600 });
    modal.querySelector = selector => selector.includes('navigate') ? cta : x;
    modal.querySelectorAll = () => [x, dismiss];
    vm.runInNewContext(source, {
        document: { getElementById: () => modal, querySelector: () => trigger,
            body: { classList: { add: c => bodyClasses.add(c), remove: c => bodyClasses.delete(c) } } },
        window: { matchMedia: () => ({ matches: reduced }), addEventListener: (name, fn) => windowEvents.set(name, fn) },
        setTimeout: (fn, delay) => { timers.set(++id, { fn, delay }); return id; }, clearTimeout: key => timers.delete(key),
    });
    const tick = () => { const timer = [...timers.values()][0]; assert.equal(timer.delay, 220); timer.fn(); };
    return { trigger, modal, x, dismiss, cta, timers, bodyClasses, windowEvents, tick, focus: () => focus };
}
test('opens without any page-loader/navigation dependency; locks scroll and focuses close', () => {
    const s = setup(); s.trigger.handlers.get('click')();
    assert.equal(s.modal.open, true); assert.equal(s.focus(), 'x'); assert.ok(s.bodyClasses.has('d-how-modal-open'));
});
for (const button of ['x', 'dismiss']) test(`${button} closes smoothly, unlocks and restores trigger focus`, () => {
    const s = setup(); s.trigger.handlers.get('click')(); s[button].handlers.get('click')();
    assert.equal(s.modal.open, true); s.tick(); assert.equal(s.modal.open, false);
    assert.equal(s.focus(), 'trigger'); assert.equal(s.bodyClasses.size, 0);
    s.trigger.handlers.get('click')(); assert.equal(s.modal.open, true);
});
test('Escape cancel is animated and backdrop clicks close; inside clicks do not', () => {
    const s = setup(); s.trigger.handlers.get('click')(); let prevented = false;
    s.modal.handlers.get('cancel')({ preventDefault: () => { prevented = true; } }); assert.ok(prevented); s.tick();
    s.trigger.handlers.get('click')();
    for (const name of ['pointerdown', 'click']) s.modal.handlers.get(name)({ target: s.modal, clientX: 200, clientY: 200 });
    assert.equal(s.timers.size, 0);
    for (const name of ['pointerdown', 'click']) s.modal.handlers.get(name)({ target: s.modal, clientX: 20, clientY: 20 });
    s.tick(); assert.equal(s.modal.open, false);
});
test('CTA closes immediately without cancelling normal navigation; modified click leaves modal open', () => {
    const s = setup(); s.trigger.handlers.get('click')();
    s.cta.handlers.get('click')({ button: 0, ctrlKey: true }); assert.equal(s.modal.open, true);
    s.cta.handlers.get('click')({ button: 0 }); assert.equal(s.modal.open, false); assert.equal(s.bodyClasses.size, 0);
});
test('reduced motion and restored browser page release locks', () => {
    const s = setup(true); s.trigger.handlers.get('click')(); s.x.handlers.get('click')();
    assert.equal(s.modal.open, false); assert.equal(s.timers.size, 0);
    s.trigger.handlers.get('click')(); s.windowEvents.get('pageshow')({ persisted: true });
    assert.equal(s.bodyClasses.size, 0);
});
