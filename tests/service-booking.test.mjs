import test from 'node:test';
import assert from 'node:assert/strict';
import { compatible, calculateTotal } from '../public/js/service-booking.js';
test('filters car, motorcycle and universal services', () => {
    assert.equal(compatible('mobil', 'motor'), false);
    assert.equal(compatible('motor', 'mobil'), false);
    assert.equal(compatible('motor', 'semua'), true);
    assert.equal(compatible('mobil', 'semua'), true);
    assert.equal(compatible('mobil', 'mobil'), true);
});
test('review sums multiple decimal prices and applies call fee only for home service', () => {
    assert.equal(calculateTotal([1000050, 2500025], 'panggilan', 5000000), 8500075);
    assert.equal(calculateTotal([1000050, 2500025], 'bengkel', 5000000), 3500075);
    assert.equal(calculateTotal([], 'bengkel', 5000000), 0);
});
