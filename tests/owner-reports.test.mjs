import test from 'node:test';
import assert from 'node:assert/strict';
import { chartConfig, initializeOwnerChart } from '../resources/js/owner-reports.js';

const data = { labels: ['1 Sep 2026', '2 Sep 2026'], series: [{ name: 'Pendapatan', values: [0, 1250000] }], money: true };
test('owner chart preserves backend buckets and formats Indonesian currency without changing source', () => {
    const config = chartConfig(data);
    assert.deepEqual(config.data.labels, data.labels);
    assert.deepEqual(config.data.datasets[0].data, [0, 1250000]);
    config.data.datasets[0].data[0] = 12;
    assert.equal(data.series[0].values[0], 0);
    assert.match(config.options.plugins.tooltip.callbacks.label({ dataset: { label: 'Pendapatan' }, parsed: { y: 1250000 } }), /Rp.*1\.250\.000/);
    assert.equal(config.options.animation, false);
});
test('count chart uses integer ticks and readable density for long ranges', () => {
    const config = chartConfig({ ...data, money: false, labels: Array(100).fill('date') });
    assert.equal(config.options.scales.y.ticks.precision, 0);
    assert.equal(config.data.datasets[0].pointRadius, 0);
    assert.equal(config.options.scales.x.ticks.maxTicksLimit, 6);
});
function panel() {
    const nodes = { canvas: {}, '[data-chart-canvas]': { hidden: true }, '.owner-chart': { hidden: false }, '.chart-legend': { hidden: false }, '[data-chart-json]': { textContent: JSON.stringify(data) } };
    return { nodes, dataset: {}, querySelector: selector => nodes[selector] };
}
test('chart initializes once and retains accessible fallback until successful initialization', () => {
    const view = panel(); let count = 0;
    class FakeChart { constructor(canvas, config) { count++; assert.equal(canvas, view.nodes.canvas); assert.deepEqual(config.data.labels, data.labels); } }
    assert.ok(initializeOwnerChart(view, FakeChart));
    assert.equal(view.nodes['.owner-chart'].hidden, true);
    assert.equal(view.nodes['[data-chart-canvas]'].hidden, false);
    assert.equal(initializeOwnerChart(view, FakeChart), null);
    assert.equal(count, 1);
});
test('failed chart enhancement leaves server SVG usable', () => {
    const view = panel();
    class BrokenChart { constructor() { throw new Error('Canvas unavailable'); } }
    assert.equal(initializeOwnerChart(view, BrokenChart), null);
    assert.equal(view.nodes['.owner-chart'].hidden, false);
    assert.equal(view.nodes['[data-chart-canvas]'].hidden, true);
});
