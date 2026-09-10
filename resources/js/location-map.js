import { initializePicker } from '../../public/js/location-picker.js';
import { createLeafletMap } from '../../public/js/leaflet-adapter.js';
import 'leaflet/dist/leaflet.css';
let leaflet;
async function createMap(root, config, readonly, onPoint) {
    leaflet ??= import('leaflet').then(module => module.default);
    return createLeafletMap(await leaflet, root, config, readonly, onPoint);
}
document.querySelectorAll('[data-location-picker]').forEach(root => initializePicker(root, createMap).catch(() => {
    root.querySelector('[data-map-message]').textContent = 'Peta tidak dapat dimuat. Silakan muat ulang; booking bengkel tetap tersedia.';
}));
document.querySelectorAll('[data-location-readonly]').forEach(root => {
    const latitude = Number(root.dataset.latitude), longitude = Number(root.dataset.longitude);
    createMap(root, { workshop: { latitude, longitude }, tileUrl: root.dataset.tileUrl }, true).then(map => map.setPoint(latitude, longitude)).catch(() => {
        root.querySelector('[data-map-message]').textContent = 'Peta tidak dapat dimuat. Alamat pesanan tetap tersedia.';
    });
});
