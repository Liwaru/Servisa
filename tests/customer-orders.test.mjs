import test from 'node:test';
import assert from 'node:assert/strict';
import { initCancel } from '../public/js/customer-orders.js';
function setup() {
    const target = () => ({ handlers: {}, addEventListener(name, handler) { this.handlers[name] = handler; }, fire(name) { this.handlers[name]?.(); }, focus() { this.focused = true; } });
    const back = target(), form = target(), trigger = target(), lifecycle = target();
    const classes = new Set();
    const body = { classList: { add: value => classes.add(value), remove: value => classes.delete(value) } };
    const dialog = Object.assign(target(), { open: false, querySelector: selector => selector === '[data-cancel-close]' ? back : form, showModal() { this.open = true; }, close() { this.open = false; this.fire('close'); } });
    initCancel(dialog, trigger, body, lifecycle);
    return { dialog, trigger, back, form, lifecycle, classes };
}
test('cancel confirmation opens as native modal with focus on safe action', () => {
    const ui = setup(); ui.trigger.fire('click');
    assert.equal(ui.dialog.open, true); assert.equal(ui.back.focused, true); assert.equal(ui.classes.has('orders-modal-open'), true);
});
test('back and native close restore focus and unlock page without submitting', () => {
    const ui = setup(); ui.trigger.fire('click'); ui.back.fire('click');
    assert.equal(ui.dialog.open, false); assert.equal(ui.trigger.focused, true); assert.equal(ui.classes.size, 0);
});
test('confirmation preserves native form submission and releases modal for loader', () => {
    const ui = setup(); ui.trigger.fire('click'); ui.form.fire('submit');
    assert.equal(ui.dialog.open, false); assert.equal(ui.classes.size, 0);
});
test('restored page cannot remain locked by stale dialog', () => {
    const ui = setup(); ui.trigger.fire('click'); ui.lifecycle.fire('pageshow');
    assert.equal(ui.dialog.open, false); assert.equal(ui.classes.size, 0);
});
