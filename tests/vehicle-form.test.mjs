import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const script = fs.readFileSync(new URL('../public/js/vehicle-form.js', import.meta.url), 'utf8');
const mapping = JSON.parse(fs.readFileSync(new URL('../resources/data/vehicle-icons-map.json', import.meta.url), 'utf8'));
function setup(brand = '', type = 'mobil', missing = false) {
    const input = { value: brand, addEventListener: (_, fn) => input.change = fn };
    const radio = { value: type, addEventListener: (_, fn) => radio.change = fn };
    const target = () => ({ replaceChildren(node) { this.node = node.key; } });
    const brandPreview = target(), typePreview = target(), label = {};
    const template = (key, attribute, fallback = false) => ({ dataset: { [attribute]: key }, content: { querySelector: () => fallback ? {} : null, cloneNode: () => ({ key }) } });
    const brands = Object.keys(mapping.brands).map(key => template(key, 'brandTemplate', missing));
    const types = Object.keys(mapping.types).map(key => template(key, 'typeTemplate'));
    const form = {
        querySelector: selector => ({ '[data-vehicle-icon-map]': { textContent: JSON.stringify(mapping) }, '[name="merk"]': input, '[data-brand-preview]': brandPreview, '[data-type-preview]': typePreview, '[data-brand-text]': label, '[name="jenis_kendaraan"]:checked': radio })[selector],
        querySelectorAll: selector => selector === '[data-brand-template]' ? brands : selector === '[data-type-template]' ? types : [radio],
    };
    vm.runInNewContext(script, { document: { querySelectorAll: () => [form] } });
    return { input, radio, brandPreview, typePreview, label };
}
test('edit preview initializes from actual brand and type without resetting fields', () => {
    const h = setup('Yamaha', 'motor');
    assert.equal(h.brandPreview.node, 'yamaha');
    assert.equal(h.typePreview.node, 'motor');
    assert.equal(h.input.value, 'Yamaha');
});
test('typing switches logos using shared case insensitive aliases; no network API needed', () => {
    const h = setup('Toyota');
    for (const [value, key] of [['HONDA', 'honda'], ['Tesla', 'tesla'], [' mercedes   benz ', 'mercedes-benz'], ['vw', 'volkswagen'], ['mitsubishi motors', 'mitsubishi']]) {
        h.input.value = value; h.input.change();
        assert.equal(h.brandPreview.node, key);
        assert.equal(h.label.textContent, value.trim());
    }
});
test('unsupported brand follows selected type and treats arbitrary text as text', () => {
    const h = setup('Brand Tidak Ada');
    assert.equal(h.brandPreview.node, 'mobil');
    h.radio.value = 'motor'; h.radio.change();
    assert.equal(h.brandPreview.node, 'motor');
    h.input.value = '<img onerror=alert(1)>'; h.input.change();
    assert.equal(h.label.textContent, '<img onerror=alert(1)>');
    assert.equal(h.brandPreview.node, 'motor');
});
test('model names never resolve to brand logos; missing logo asset uses type fallback', () => {
    for (const brand of ['Avanza', 'Fortuner', 'Beat', 'NMAX', 'Model 3', '__proto__']) assert.equal(setup(brand).brandPreview.node, 'mobil');
    assert.equal(setup('Toyota', 'motor', true).brandPreview.node, 'motor');
});
