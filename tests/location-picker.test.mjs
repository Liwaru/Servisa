import test from 'node:test';
import assert from 'node:assert/strict';
import { LocationSelection, geolocate, setCallLocationVisibility } from '../public/js/location-picker.js';
import { createLeafletMap } from '../public/js/leaflet-adapter.js';
function setup(request = async () => ({ alamat: 'Batam', jarak_km: 4, biaya_panggilan: 30000 })) {
    let timer, latest; let requests = 0;
    const selection = new LocationSelection({ request: point => { requests++; return request(point); }, onChange: state => latest = state, schedule: callback => { timer = callback; return 1; }, cancel: () => { timer = null; } });
    return { selection, run: () => timer(), state: () => latest, requests: () => requests };
}
test('pin changes update coordinates immediately and debounce reverse geocode to latest point', async () => {
    const ui = setup(); ui.selection.select(1.13,104.055); ui.selection.select(1.14,104.056);
    assert.equal(ui.requests(),0); assert.equal(ui.state().latitude,1.14); assert.equal(ui.state().pending,true);
    await ui.run(); assert.equal(ui.requests(),1); assert.equal(ui.state().address,'Batam'); assert.equal(ui.state().quote.biaya_panggilan,30000); assert.equal(ui.state().valid,true);
    assert.equal(ui.selection.delay,1000);
});
test('same point uses cache without repeated reverse requests', async () => {
    const ui=setup(); ui.selection.select(1.13,104.055); await ui.run(); ui.selection.select(1.13,104.055); await ui.run(); assert.equal(ui.requests(),1);
});
test('Nominatim failure keeps coordinates and fee and allows manual address', async () => {
    const ui=setup(async () => ({alamat:null,jarak_km:2,biaya_panggilan:20000})); ui.selection.select(1.13,104.055); await ui.run();
    assert.equal(ui.state().valid,false); assert.match(ui.state().message,/Silakan isi alamat secara manual/); assert.equal(ui.state().latitude,1.13);
    ui.selection.setAddress('Alamat manual'); assert.equal(ui.state().valid,true); assert.equal(ui.state().quote.biaya_panggilan,20000);
});
test('outside area or network error invalidates preview without throwing', async () => {
    const ui=setup(async () => { throw new Error('Lokasi berada di luar area layanan Panggilan Mekanik Servisa.'); }); ui.selection.select(-6,106); await ui.run();
    assert.equal(ui.state().valid,false); assert.equal(ui.state().quote,null); assert.match(ui.state().message,/di luar area/);
});
test('stale reverse responses cannot overwrite a newer pin', async () => {
    const resolves=[]; const ui=setup(() => new Promise(resolve=>resolves.push(resolve)));
    ui.selection.select(1.13,104.055); const a=ui.run(); ui.selection.select(1.14,104.06); const b=ui.run();
    resolves[1]({alamat:'Baru',jarak_km:2,biaya_panggilan:20000}); await b;
    resolves[0]({alamat:'Lama',jarak_km:8,biaya_panggilan:50000}); await a;
    assert.equal(ui.state().address,'Baru'); assert.equal(ui.state().latitude,1.14);
});
test('primary location preview keeps profile address without geocoding on load', async () => {
    let sent; const ui=setup(async point => { sent=point; return {alamat:null,jarak_km:2,biaya_panggilan:20000}; });
    ui.selection.select(1.13,104.055,{address:'Alamat profil',geocode:false}); await ui.run(); assert.equal(sent.geocode,false); assert.equal(ui.state().address,'Alamat profil'); assert.equal(ui.state().valid,true);
});
test('geolocation success selects pin; denied and unsupported explain manual fallback', () => {
    let point, message;
    geolocate({getCurrentPosition(success){success({coords:{latitude:1.13,longitude:104.055}});}},(...coords)=>point=coords,()=>{});
    assert.deepEqual(point,[1.13,104.055]);
    geolocate({getCurrentPosition(success,error){error({code:1});}},()=>{},text=>message=text); assert.match(message,/Akses lokasi belum diizinkan/);
    geolocate(null,()=>{},text=>message=text); assert.match(message,/manual/);
});
test('workshop hides and disables map fields; mechanic call shows and enables them', () => {
    const fields={}; assert.equal(setCallLocationVisibility(fields,'bengkel'),false); assert.equal(fields.disabled,true); assert.equal(fields.hidden,true);
    assert.equal(setCallLocationVisibility(fields,'panggilan'),true); assert.equal(fields.disabled,false); assert.equal(fields.hidden,false);
});
function fakeMap() {
    const map={handlers:{},on(name,cb){this.handlers[name]=cb;return this;},setView(){return this;},getZoom(){return 13;},invalidateSize(){}};
    const markers=[]; let options, tile;
    const L={map(el,opts){options=opts;return map;},tileLayer(url,opts){tile={url,opts,handlers:{},on(name,cb){this.handlers[name]=cb;return this;},addTo(){return this;}};return tile;},divIcon:opts=>opts,marker(point,opts){const marker={point,opts,handlers:{},addTo(){return this;},on(name,cb){this.handlers[name]=cb;return this;},setLatLng(point){this.point=point;},getLatLng(){return {lat:this.point[0],lng:this.point[1]};}};markers.push(marker);return marker;}};
    const message={textContent:''}; return {L,map,markers,options:()=>options,tile:()=>tile,root:{querySelector:()=>message},message};
}
test('Leaflet click and dragend use one marker and notify coordinates only on completed movement', () => {
    const ui=fakeMap(), points=[]; createLeafletMap(ui.L,ui.root,{workshop:{latitude:1.13,longitude:104.055},tileUrl:'https://tile.openstreetmap.org/{z}/{x}/{y}.png'},false,(...point)=>points.push(point));
    ui.map.handlers.click({latlng:{lat:1.13,lng:104.055}}); ui.map.handlers.click({latlng:{lat:1.14,lng:104.06}});
    assert.equal(ui.markers.length,1); ui.markers[0].setLatLng([1.15,104.07]); ui.markers[0].handlers.dragend();
    assert.deepEqual(points.at(-1),[1.15,104.07]); assert.equal(ui.markers[0].handlers.drag,undefined);
    ui.tile().handlers.tileerror(); assert.match(ui.message.textContent,/Peta dasar gagal/); assert.match(ui.tile().opts.attribution,/OpenStreetMap/);
});
test('historical detail map is readonly and never geocodes or allows dragging', () => {
    const ui=fakeMap(); const adapter=createLeafletMap(ui.L,ui.root,{workshop:{latitude:1.13,longitude:104.055},tileUrl:'tiles'},true,()=>assert.fail());
    adapter.setPoint(1.13,104.055); assert.equal(ui.options().dragging,false); assert.equal(ui.markers[0].opts.draggable,false); assert.equal(ui.map.handlers.click,undefined);
});

test('editable map enables wheel, controls, touch, pan and keyboard while readonly disables all', () => {
    for (const readonly of [false,true]) {
        const ui=fakeMap(); createLeafletMap(ui.L,ui.root,{workshop:{latitude:1.13,longitude:104.055},tileUrl:'tiles'},readonly,()=>{});
        for (const option of ['scrollWheelZoom','dragging','zoomControl','doubleClickZoom','touchZoom','boxZoom','keyboard']) assert.equal(ui.options()[option],!readonly,option);
    }
});


test('default timers preserve the browser global receiver', () => {
    const originalSchedule = globalThis.setTimeout;
    const originalCancel = globalThis.clearTimeout;
    try {
        globalThis.setTimeout = function () { assert.equal(this, globalThis); return 1; };
        globalThis.clearTimeout = function () { assert.equal(this, globalThis); };
        const selection = new LocationSelection({ request: async () => ({}), onChange() {} });
        selection.select(1.13, 104.055);
        selection.select(1.14, 104.056);
    } finally {
        globalThis.setTimeout = originalSchedule;
        globalThis.clearTimeout = originalCancel;
    }
});
