import test from 'node:test';
import assert from 'node:assert/strict';
import { validateProfilePhoto, initializeProfile, reflectSavedLocation } from '../public/js/customer-profile.js';
import { createReadonlyMapRenderer } from '../public/js/readonly-location-map.js';

function node(properties = {}) {
    const listeners = new Map();
    return { hidden: false, value: '', defaultValue: '', textContent: '', dataset: {},
        addEventListener: (type, callback) => listeners.set(type, callback),
        emit(type, event = {}) { listeners.get(type)?.({ currentTarget: this, ...event }); },
        focus() { this.focused = true; }, setCustomValidity(message) { this.validity = message; },
        getAttribute(name) { return this[name] || null; }, removeAttribute(name) { delete this[name]; }, ...properties };
}
function setup(photo = '') {
    const elements = new Map();
    for (const selector of ['[data-profile-edit]', '[data-profile-form]', '[data-profile-edit-open]', '[data-profile-photo]', '[data-profile-photo-preview]', '[data-profile-photo-initial]', '[data-profile-photo-error]', '[data-profile-photo-name]', '[data-location-picker]']) elements.set(selector, node());
    const fullName = node({ value: 'Nama belum disimpan' });
    elements.get('[data-profile-form]').querySelector = selector => selector === '[name="nama_lengkap"]' ? fullName : null;
    elements.get('[data-profile-photo-preview]').src = photo;
    const root = { querySelector: selector => elements.get(selector) };
    const events = new Map(), revoked = []; let serial = 0;
    globalThis.window = { addEventListener: (name, callback) => events.set(name, callback) };
    initializeProfile(root, { createObjectURL: () => 'blob:photo-'+ ++serial, revokeObjectURL: url => revoked.push(url) });
    return { get: selector => elements.get(`[data-profile-${selector}]`), fullName, events, revoked };
}
const photo = (name = 'avatar.png', type = 'image/png', size = 200) => ({ name, type, size });

test('photo accepts supported types up to 2 MB and rejects oversize or disguised files', () => {
    for (const [name, type] of [['p.jpg','image/jpeg'],['p.JPEG','image/jpeg'],['p.png','image/png'],['p.webp','image/webp']]) assert.equal(validateProfilePhoto(photo(name, type, 2097152)), '');
    assert.match(validateProfilePhoto(photo('p.png','image/png',2097153)), /2 MB/);
    assert.match(validateProfilePhoto(photo('p.svg','image/svg+xml')), /JPG/);
    assert.match(validateProfilePhoto(photo('p.txt','image/png')), /JPG/);
    assert.equal(validateProfilePhoto(null), '');
});

test('Edit opens panel and Batal closes it and returns focus without submitting', () => {
    const ui = setup(); ui.get('edit-open').emit('click');
    assert.equal(ui.get('edit').open, true); assert.equal(ui.fullName.focused, true);
    ui.get('form').emit('reset');
    assert.equal(ui.get('edit').open, false); assert.equal(ui.get('edit-open').focused, true);
});

test('new photo previews locally; switching files and cancelling revoke object URLs', () => {
    const ui = setup('/current-photo');
    ui.get('photo').files = [photo()]; ui.get('photo').emit('change');
    assert.equal(ui.get('photo-preview').src, 'blob:photo-1'); assert.equal(ui.get('photo-initial').hidden, true);
    ui.get('photo').files = [photo('next.webp','image/webp')]; ui.get('photo').emit('change');
    assert.deepEqual(ui.revoked, ['blob:photo-1']);
    ui.get('form').emit('reset');
    assert.deepEqual(ui.revoked, ['blob:photo-1','blob:photo-2']); assert.equal(ui.get('photo-preview').src, '/current-photo');
    assert.equal(ui.get('photo-error').textContent, '');
});

test('bad or unreadable photo blocks submit and restores initial/current avatar', () => {
    const ui = setup(); ui.get('photo').files = [photo('bad.exe','image/png')]; ui.get('photo').emit('change');
    assert.match(ui.get('photo').validity, /JPG/); assert.equal(ui.get('photo-preview').hidden, true); assert.equal(ui.get('photo-initial').hidden, false);
    ui.get('photo').files = [photo()]; ui.get('photo').emit('change'); ui.get('photo-preview').emit('error');
    assert.match(ui.get('photo').validity, /tidak dapat dibaca/); assert.equal(ui.get('photo-preview').hidden, true); assert.deepEqual(ui.revoked,['blob:photo-1']);
});

test('pagehide releases preview without losing other profile input for bfcache', () => {
    const ui = setup(); ui.get('photo').files = [photo()]; ui.get('photo').emit('change');
    ui.events.get('pagehide')();
    assert.deepEqual(ui.revoked,['blob:photo-1']); assert.equal(ui.fullName.value,'Nama belum disimpan'); assert.equal(ui.get('photo').value,'');
});

function locationSetup({ saved = true, editingAddress = false, existingMap = false } = {}) {
    const nodes = new Map();
    const selectors = ['[data-profile-location-summary]','[data-profile-location-empty]','[data-profile-location-address]','[data-profile-personal-address]','[data-profile-location-detail]','[data-profile-location-feedback]'];
    selectors.forEach(key => nodes.set(key,node()));
    nodes.set('[data-profile-form] [name="alamat"]', node({ value: editingAddress ? 'Draft pribadi' : 'Lama', defaultValue: 'Lama' }));
    const map = node(); const mapEvents = []; map.dispatchEvent = event => mapEvents.push(event.type);
    let attached = existingMap, copies = 0;
    nodes.set('[data-profile-map-holder]', { querySelector: () => attached ? map : null, append() { attached = true; copies++; } });
    nodes.set('[data-profile-map-template]', { content: { cloneNode: () => ({}) } });
    const fields = new Map([
        ['[data-save-status]', node({ textContent: saved ? 'Lokasi utama berhasil disimpan.' : 'Gagal menyimpan.' })],
        ['[data-location-address]', node({ value: '<b>Alamat baru</b>' })], ['[data-location-detail]',node({ value: 'Pagar biru' })],
        ['[data-latitude]',node({ value: '1.13' })], ['[data-longitude]',node({ value: '104.055' })],
        ['[data-set-primary]',node()], ['[data-location-editor]',node()],
    ]);
    const picker = { dataset: { mustSave: saved ? 'false' : 'true', valid: 'true' }, querySelector: selector => fields.get(selector) };
    return { root: { querySelector: selector => nodes.get(selector) }, picker, nodes, fields, map, mapEvents, copies: () => copies };
}

test('successful existing location PATCH updates summary, mini map and personal address safely', () => {
    const ui = locationSetup(); assert.equal(reflectSavedLocation(ui.root, ui.picker), true);
    assert.equal(ui.nodes.get('[data-profile-personal-address]').textContent,'<b>Alamat baru</b>');
    assert.equal(ui.nodes.get('[data-profile-location-empty]').hidden,true);
    assert.equal(ui.fields.get('[data-location-editor]').hidden,true);
    assert.equal(ui.fields.get('[data-set-primary]').textContent,'Ubah Lokasi');
    assert.deepEqual(ui.mapEvents,['servisa:readonly-map-refresh']); assert.equal(ui.map.dataset.latitude,'1.13'); assert.equal(ui.copies(),1);
    assert.equal(ui.nodes.get('[data-profile-form] [name="alamat"]').value,'<b>Alamat baru</b>');
});

test('failed save does not falsely update summary or hide editor', () => {
    const ui = locationSetup({ saved: false }); assert.equal(reflectSavedLocation(ui.root, ui.picker), false);
    assert.equal(ui.copies(),0); assert.equal(ui.fields.get('[data-location-editor]').hidden,false); assert.equal(ui.mapEvents.length,0);
});

test('location save preserves unrelated unsaved address draft and reuses rendered mini map', () => {
    const ui = locationSetup({ editingAddress:true, existingMap:true }); reflectSavedLocation(ui.root,ui.picker);
    assert.equal(ui.nodes.get('[data-profile-form] [name="alamat"]').value,'Draft pribadi');
    assert.equal(ui.nodes.get('[data-profile-form] [name="alamat"]').defaultValue,'<b>Alamat baru</b>'); assert.equal(ui.copies(),0);
});

test('readonly renderer initializes once and refreshes latest saved point without geocoding', async () => {
    let complete, count = 0; const points = []; let refreshed = 0;
    const render = createReadonlyMapRenderer((root, config, readonly) => {
        count++; assert.equal(readonly,true); assert.equal(config.tileUrl,'tiles');
        return new Promise(resolve => { complete = resolve; });
    });
    const root = { dataset:{ latitude:'1.13', longitude:'104.055', tileUrl:'tiles' } };
    const first = render(root); root.dataset.latitude='1.14'; const second = render(root);
    complete({ setPoint:(...point)=>points.push(point), refresh:()=>refreshed++ }); await Promise.all([first,second]);
    assert.equal(count,1); assert.deepEqual(points,[[1.14,104.055],[1.14,104.055]]); assert.equal(refreshed,2);
});

test('readonly renderer skips empty or invalid coordinates and can retry failed initialization', async () => {
    let count=0; const message=node();
    const render=createReadonlyMapRenderer(async()=>{count++;throw Error('offline');});
    const root={dataset:{latitude:'',longitude:''},querySelector:()=>message}; await render(root); assert.equal(count,0);
    root.dataset={latitude:'100',longitude:'104'};await render(root);assert.equal(count,0);
    root.dataset={latitude:'1.13',longitude:'104.055'};await render(root);await render(root);
    assert.equal(count,2); assert.match(message.textContent,/Alamat tersimpan tetap tersedia/);
});
