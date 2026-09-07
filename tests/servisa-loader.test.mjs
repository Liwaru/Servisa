import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
const source = readFileSync(new URL('../public/js/servisa-loader.js', import.meta.url), 'utf8');
const flush = () => new Promise(setImmediate);
function setup({ library = true, reduced = false } = {}) {
    const events = new Map(), timers = new Map(), classes = new Set(), pageClasses = new Set(['page-loading']);
    let nextTimer = 0, paused = 0;
    const options = [], navigations = [];
    const overlay = { hidden: false, dataset: { animationPath: '/images/Wrench.json' }, hasAttribute: () => true,
        querySelector: () => ({}), setAttribute() {}, classList: { add: n => classes.add(n), remove: n => classes.delete(n) } };
    const document = { readyState: 'loading', critical: [], querySelector: () => overlay,
        querySelectorAll: s => s.includes('fetchpriority') ? document.critical : s.includes('loader-overlay') ? [overlay] : [],
        body: { classList: { add: n => pageClasses.add(n), remove: n => pageClasses.delete(n) } },
        addEventListener: (n, fn) => events.set(n, fn) };
    const lottie = { loadAnimation: config => { options.push(config); return { pause: () => paused++, play() {}, addEventListener() {} }; } };
    const window = { location: { href: 'http://localhost:8000/dashboard', origin: 'http://localhost:8000', pathname: '/dashboard', search: '', assign: url => navigations.push(url) },
        matchMedia: () => ({ matches: reduced }), innerHeight: 768, addEventListener: (n, fn) => events.set(n, fn), ...(library ? { lottie } : {}) };
    class HTMLFormElement { dataset = {}; method = 'post'; target = ''; noValidate = false; checkValidity() { return true; } }
    vm.runInNewContext(source, { window, document, URL, HTMLFormElement,
        setTimeout: (fn, delay) => { timers.set(++nextTimer, { fn, delay }); return nextTimer; }, clearTimeout: id => timers.delete(id) });
    const tick = delay => { const entry = [...timers].find(([, t]) => t.delay === delay); assert.ok(entry, `Expected ${delay}ms timer`); timers.delete(entry[0]); entry[1].fn(); };
    const click = (href, overrides = {}, attrs = {}) => {
        const link = { target: attrs.target || '', getAttribute: n => n === 'href' ? href : attrs[n], hasAttribute: n => n in attrs };
        const event = { button: 0, defaultPrevented: false, target: { closest: () => link }, preventDefault() { this.defaultPrevented = true; }, ...overrides };
        events.get('click')(event); return event;
    };
    return { window, document, overlay, events, classes, pageClasses, options, tick, timers, click, navigations, lottie, HTMLFormElement, paused: () => paused };
}
test('DOM ready fades in 250ms without window.load or artificial delay', () => {
    const s = setup(); s.events.get('DOMContentLoaded')();
    assert.equal(s.options[0].path, '/images/Wrench.json'); assert.equal(s.options[0].renderer, 'svg');
    assert.equal(s.options[0].autoplay, true); assert.equal(s.options[0].loop, true);
    assert.ok(s.classes.has('is-leaving')); assert.equal(s.events.has('load'), false);
    assert.ok(s.pageClasses.has('page-loading')); s.tick(250);
    assert.equal(s.overlay.hidden, true); assert.equal(s.pageClasses.has('page-loading'), false); assert.equal(s.paused(), 1);
});
test('critical image wait is capped at 900ms', async () => {
    const s = setup(); s.document.critical = [{ tagName: 'IMG', decode: () => new Promise(() => {}) }];
    s.events.get('DOMContentLoaded')(); assert.equal(s.classes.has('is-leaving'), false);
    s.tick(900); await flush(); s.tick(250); assert.equal(s.overlay.hidden, true);
});
test('ready critical image skips timeout; all-page images and fonts are not accessed', async () => {
    const s = setup(); s.document.critical = [{ tagName: 'IMG', decode: () => Promise.resolve() }];
    for (const key of ['images', 'fonts']) Object.defineProperty(s.document, key, { get() { throw Error('Do not wait for all assets'); } });
    s.events.get('DOMContentLoaded')(); await flush();
    assert.equal([...s.timers.values()].some(t => t.delay === 900), false); s.tick(250);
});
test('missing/late library never blocks dismissal or starts hidden animation', () => {
    const s = setup({ library: false }); s.events.get('DOMContentLoaded')(); s.tick(250);
    s.window.lottie = s.lottie; s.events.get('servisa:lottie-ready')(); assert.equal(s.options.length, 0);
});
test('internal navigation reuses one animation and proceeds after 60ms', () => {
    const s = setup(); s.events.get('DOMContentLoaded')(); s.tick(250);
    assert.equal(s.click('/dashboard/pelanggan/kendaraan').defaultPrevented, true);
    assert.equal(s.overlay.hidden, false); assert.equal(s.options.length, 1);
    s.click('/dashboard/pelanggan/pembayaran'); s.tick(60);
    assert.deepEqual(s.navigations, ['http://localhost:8000/dashboard/pelanggan/kendaraan']);
});
test('external, modified, download, fragment and action links stay native', () => {
    const s = setup();
    for (const href of ['', '#layanan', '/dashboard#layanan', 'https://example.com', 'mailto:a@b.com', 'javascript:void(0)']) assert.equal(s.click(href).defaultPrevented, false);
    for (const key of ['ctrlKey', 'metaKey', 'shiftKey', 'altKey']) assert.equal(s.click('/login', { [key]: true }).defaultPrevented, false);
    assert.equal(s.click('/login', { button: 1 }).defaultPrevented, false);
    for (const attr of ['download', 'data-no-servisa-loader', 'onclick', 'data-bs-toggle']) assert.equal(s.click('/login', {}, { [attr]: '' }).defaultPrevented, false);
    assert.equal(s.click('/login', {}, { target: '_blank' }).defaultPrevented, false);
});
test('pagehide is lightweight and bfcache restore unlocks the page', () => {
    const s = setup(); s.events.get('DOMContentLoaded')(); s.tick(250);
    s.events.get('pagehide')(); assert.equal(s.overlay.hidden, false); assert.equal(s.options.length, 1);
    s.events.get('pageshow')({ persisted: true }); assert.equal(s.overlay.hidden, true); assert.equal(s.pageClasses.has('page-loading'), false);
});
test('safety clears a stalled or cancelled navigation', () => {
    const s = setup(); s.click('/login'); s.tick(8000);
    assert.equal(s.overlay.hidden, true); assert.equal(s.timers.size, 0);
});
test('valid GET/POST forms show loader, invalid/custom submissions do not', () => {
    const s = setup(); s.window.hideServisaLoader();
    const invalid = new s.HTMLFormElement(); invalid.checkValidity = () => false;
    s.events.get('submit')({ target: invalid }); assert.equal(s.overlay.hidden, true);
    s.events.get('submit')({ target: new s.HTMLFormElement(), defaultPrevented: true }); assert.equal(s.overlay.hidden, true);
    for (const method of ['get', 'post']) { const form = new s.HTMLFormElement(); form.method = method;
        s.events.get('submit')({ target: form }); assert.equal(s.overlay.hidden, false); s.window.hideServisaLoader(); }
});
test('reduced motion disables animated fade', () => {
    const s = setup({ reduced: true }); s.events.get('DOMContentLoaded')(); s.tick(0);
    assert.equal(s.overlay.hidden, true); assert.equal(s.options[0].autoplay, false);
});
