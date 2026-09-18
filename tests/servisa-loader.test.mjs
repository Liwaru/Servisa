import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
const source = readFileSync(new URL('../public/js/servisa-loader.js', import.meta.url), 'utf8');
function setup({ library = true, reduced = false, fetch, initialTime = 0 } = {}) {
    const events = new Map(), timers = new Map(), classes = new Set(), pageClasses = new Set(['page-loading']);
    let nextTimer = 0, paused = 0, clock = initialTime;
    const options = [], navigations = [];
    const overlay = { hidden: false, dataset: { animationPath: '/images/Wrench.json' }, hasAttribute: () => true,
        querySelector: () => ({}), setAttribute() {}, classList: { add: n => classes.add(n), remove: n => classes.delete(n) } };
    const document = { readyState: 'loading', querySelector: () => overlay,
        querySelectorAll: s => s.includes('loader-overlay') ? [overlay] : [],
        body: { classList: { add: n => pageClasses.add(n), remove: n => pageClasses.delete(n) } }, addEventListener: (n, fn) => events.set(n, fn) };
    const lottie = { loadAnimation: config => { options.push(config); return { pause: () => paused++, play() {}, addEventListener() {} }; } };
    const window = { servisaLoaderShownAt: 0, location: { href: 'http://localhost:8000/dashboard', origin: 'http://localhost:8000', pathname: '/dashboard', search: '', assign: url => navigations.push(url) },
        matchMedia: () => ({ matches: reduced }), innerHeight: 768, addEventListener: (n, fn) => events.set(n, fn), ...(library ? { lottie } : {}), ...(fetch ? { fetch } : {}) };
    class HTMLFormElement { dataset = {}; method = 'post'; target = ''; noValidate = false; checkValidity() { return true; } }
    vm.runInNewContext(source, { window, document, URL, HTMLFormElement, performance: { now: () => clock },
        setTimeout: (fn, delay) => { timers.set(++nextTimer, { fn, due: clock + delay }); return nextTimer; }, clearTimeout: id => timers.delete(id) });
    const advance = amount => {
        const end = clock + amount;
        while (true) { const next = [...timers].filter(([, t]) => t.due <= end).sort((a, b) => a[1].due - b[1].due)[0]; if (!next) break; clock = next[1].due; timers.delete(next[0]); next[1].fn(); }
        clock = end;
    };
    const click = (href, overrides = {}, attrs = {}) => {
        const link = { target: attrs.target || '', getAttribute: n => n === 'href' ? href : attrs[n], hasAttribute: n => n in attrs };
        const event = { button: 0, defaultPrevented: false, target: { closest: () => link }, preventDefault() { this.defaultPrevented = true; }, ...overrides };
        events.get('click')(event); return event;
    };
    return { window, document, overlay, events, classes, pageClasses, options, advance, timers, click, navigations, lottie, HTMLFormElement, paused: () => paused };
}
test('fast DOM ready keeps visual for 800ms then one 200ms fade; releases interaction immediately', () => {
    const s = setup(); s.events.get('DOMContentLoaded')();
    assert.equal(s.options[0].path, '/images/Wrench.json'); assert.equal(s.options[0].autoplay, true);
    assert.equal(s.pageClasses.has('page-loading'), false); assert.equal(s.classes.has('is-ready'), true);
    s.advance(799); assert.equal(s.classes.has('is-leaving'), false); assert.equal(s.overlay.hidden, false);
    s.advance(1); assert.equal(s.classes.has('is-leaving'), true);
    s.advance(199); assert.equal(s.overlay.hidden, false); s.advance(1); assert.equal(s.overlay.hidden, true); assert.equal(s.paused(), 1);
});
test('slow page uses initial inline timestamp and has no extra minimum wait', () => {
    const s = setup({ initialTime: 1400 }); s.events.get('DOMContentLoaded')();
    assert.equal(s.classes.has('is-leaving'), true); s.advance(200); assert.equal(s.overlay.hidden, true);
});
test('duplicate readiness/pageshow calls do not schedule multiple fades', () => {
    const s = setup(); s.events.get('DOMContentLoaded')(); s.advance(300); s.events.get('pageshow')({ persisted: false }); s.window.hideServisaLoader();
    s.advance(700); assert.equal(s.overlay.hidden, true); assert.equal(s.paused(), 1); assert.equal(s.timers.size, 0);
});
test('images fonts and window load never determine readiness', () => {
    const s = setup(); for (const key of ['images','fonts']) Object.defineProperty(s.document,key,{ get(){throw Error('Unexpected media wait');} });
    s.events.get('DOMContentLoaded')(); assert.equal(s.events.has('load'), false); s.advance(1000); assert.equal(s.overlay.hidden,true);
});
test('missing or late Lottie never leaves overlay stuck', () => {
    const s = setup({ library: false }); s.events.get('DOMContentLoaded')(); s.advance(1000);
    s.window.lottie=s.lottie; s.events.get('servisa:lottie-ready')(); assert.equal(s.options.length,0); assert.equal(s.overlay.hidden,true);
});
test('internal navigation starts synchronously without timeout and ignores duplicate click', () => {
    const s=setup(); s.events.get('DOMContentLoaded')(); s.advance(1000);
    s.click('/dashboard/pelanggan'); assert.deepEqual(s.navigations,['http://localhost:8000/dashboard/pelanggan']);
    s.click('/login'); assert.equal(s.navigations.length,1); assert.equal(s.overlay.hidden,false); assert.equal(s.options.length,1);
});
test('external modified download hash and action links stay native', () => {
    const s=setup(); for(const href of ['', '#layanan','/dashboard#layanan','https://example.com','mailto:a@b.com','javascript:void(0)']) assert.equal(s.click(href).defaultPrevented,false);
    for(const key of ['ctrlKey','metaKey','shiftKey','altKey']) assert.equal(s.click('/login',{[key]:true}).defaultPrevented,false);
    for(const attr of ['download','data-no-servisa-loader','onclick','data-bs-toggle']) assert.equal(s.click('/login',{}, {[attr]:''}).defaultPrevented,false);
    assert.equal(s.click('/login',{}, {target:'_blank'}).defaultPrevented,false);
});
test('bfcache restore force clears all pending timers and unlocks immediately', () => {
    const s=setup(); s.events.get('DOMContentLoaded')(); s.events.get('pagehide')(); s.events.get('pageshow')({persisted:true});
    assert.equal(s.overlay.hidden,true); assert.equal(s.pageClasses.has('page-loading'),false); assert.equal(s.timers.size,0);
});
test('eight second safety releases stalled navigation', () => { const s=setup(); s.click('/login'); s.advance(8000); assert.equal(s.overlay.hidden,true); assert.equal(s.timers.size,0); });
test('new show cancels an old fade and only its own completed cycle can hide', () => {
    const s=setup(); s.events.get('DOMContentLoaded')(); s.advance(850); s.window.showServisaLoader(); s.window.hideServisaLoader();
    s.advance(150); assert.equal(s.overlay.hidden,false); s.advance(849); assert.equal(s.overlay.hidden,false); s.advance(1); assert.equal(s.overlay.hidden,true);
});
test('reduced motion bypasses minimum animation and fade', () => { const s=setup({reduced:true}); s.events.get('DOMContentLoaded')(); assert.equal(s.overlay.hidden,true); assert.equal(s.options[0].autoplay,false); });
test('valid form submits are not delayed; invalid or prevented forms stay native', () => {
    const s=setup(); s.window.hideServisaLoader(true); const invalid=new s.HTMLFormElement(); invalid.checkValidity=()=>false;
    s.events.get('submit')({target:invalid}); assert.equal(s.overlay.hidden,true);
    s.events.get('submit')({target:new s.HTMLFormElement(),defaultPrevented:true}); assert.equal(s.overlay.hidden,true);
    const form=new s.HTMLFormElement(); let prevented=false; s.events.get('submit')({target:form,preventDefault(){prevented=true;}});
    assert.equal(prevented,false); assert.equal(s.overlay.hidden,false); assert.equal(form.dataset.servisaSubmitting,'true');
});
test('fetch starts immediately and its promise resolves before visual minimum expires', async () => {
    let resolve,started=false; const s=setup({fetch:()=>{started=true;return new Promise(done=>resolve=done);}}); s.window.hideServisaLoader(true);
    const request=s.window.fetch('/data'); assert.equal(started,true); resolve({ok:true}); assert.equal((await request).ok,true); assert.equal(s.overlay.hidden,false);
    s.advance(1000); assert.equal(s.overlay.hidden,true);
});
test('slow fetch and failed fetch hide safely after completion without delaying network', async () => {
    let reject; const s=setup({fetch:()=>new Promise((_,bad)=>reject=bad)}); s.window.hideServisaLoader(true);
    const request=s.window.fetch('/data'); s.advance(1200); reject(new Error('offline')); await assert.rejects(request,/offline/);
    assert.equal(s.classes.has('is-leaving'),true); s.advance(200); assert.equal(s.overlay.hidden,true);
});
test('concurrent fetch completion cannot hide while another fetch or navigation remains', async () => {
    const resolves=[]; const s=setup({fetch:()=>new Promise(done=>resolves.push(done))}); s.window.hideServisaLoader(true);
    const a=s.window.fetch('/a'),b=s.window.fetch('/b'); resolves[0]({}); await a; s.advance(1000); assert.equal(s.overlay.hidden,false);
    s.click('/login'); resolves[1]({}); await b; s.events.get('pageshow')({persisted:false}); assert.equal(s.overlay.hidden,false); assert.deepEqual(s.navigations,['http://localhost:8000/login']);
});
