import { test } from 'node:test';
import assert from 'node:assert/strict';
import { initializeMidtrans } from '../public/js/midtrans-payment.js';

function setup() {
    const button = { disabled: false }, message = {}, listeners = {}, requests = [], navigations = [];
    let captured;
    const form = { action: '/payments/1/snap', dataset: { detailUrl: '/payments/1' }, querySelector: q => q === 'button' ? button : q.includes('_token') ? { value: 'csrf-test' } : message, addEventListener: (key, fn) => listeners[key] = fn };
    const callbacks = initializeMidtrans(form, { fetcher: async (...args) => { requests.push(args); return { ok: true, json: async () => ({ token: 'snap-test' }) }; }, snap: () => ({ pay: (...args) => captured = args }), navigate: url => navigations.push(url) });
    return { button, message, requests, navigations, callbacks, submit: () => listeners.submit({ preventDefault() {} }), captured: () => captured };
}
test('Snap creation sends CSRF with no frontend amount and blocks duplicate clicks', async () => {
    const s = setup(); await s.submit(); await s.submit();
    assert.equal(s.requests.length, 1); assert.equal(s.requests[0][1].headers['X-CSRF-TOKEN'], 'csrf-test');
    assert.equal(s.requests[0][1].body, undefined); assert.equal(s.captured()[0], 'snap-test');
});
for (const callback of ['onSuccess','onPending','onError','onClose']) test(`${callback} changes UX only and never posts a successful payment`, async () => {
    const s=setup(); await s.submit(); s.callbacks[callback]({ transaction_status: 'settlement' });
    assert.equal(s.requests.length,1); assert.equal(s.button.disabled,false);
    assert.equal(s.navigations.length,callback==='onSuccess'?1:0); assert.ok(s.message.textContent);
});
