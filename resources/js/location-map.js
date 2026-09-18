import { initializePicker } from '../../public/js/location-picker.js';
import { createLeafletMap } from '../../public/js/leaflet-adapter.js';
import 'leaflet/dist/leaflet.css';
import { createReadonlyMapRenderer } from '../../public/js/readonly-location-map.js';
let leaflet;
async function createMap(root, config, readonly, onPoint) {
    leaflet ??= import('leaflet').then(module => module.default);
    return createLeafletMap(await leaflet, root, config, readonly, onPoint);
}
document.querySelectorAll('[data-location-picker]').forEach(root => initializePicker(root, createMap).catch(() => {
    root.querySelector('[data-map-message]').textContent = 'Peta tidak dapat dimuat. Silakan muat ulang; booking bengkel tetap tersedia.';
}));
const renderReadonlyMap = createReadonlyMapRenderer(createMap);
document.querySelectorAll('[data-location-readonly]').forEach(renderReadonlyMap);
document.addEventListener('servisa:readonly-map-refresh', event => {
    if (event.target.matches?.('[data-location-readonly]')) renderReadonlyMap(event.target);
});
