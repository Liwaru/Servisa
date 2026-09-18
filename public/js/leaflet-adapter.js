export function createLeafletMap(L, root, config, readonly, onPoint) {
    const element = root.querySelector('[data-map]');
    const map = L.map(element, { scrollWheelZoom: !readonly, dragging: !readonly, zoomControl: !readonly, doubleClickZoom: !readonly, touchZoom: !readonly, boxZoom: !readonly, keyboard: !readonly }).setView([config.workshop.latitude, config.workshop.longitude], 13);
    L.tileLayer(config.tileUrl, { maxZoom: 19, updateWhenIdle: true, keepBuffer: 1, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors' })
        .on('tileerror', () => { root.querySelector('[data-map-message]').textContent = 'Peta dasar gagal dimuat. Pin tetap tersimpan; coba koneksi internet Anda.'; }).addTo(map);
    let marker;
    const icon = L.divIcon({ html: '<div class="location-pin"></div>', className: 'servisa-map-marker', iconSize: [32, 32], iconAnchor: [16, 32] });
    const setPoint = (lat, lng) => {
        if (!marker) {
            marker = L.marker([lat, lng], { draggable: !readonly, icon, autoPan: !readonly, title: 'Lokasi kendaraan' }).addTo(map);
            if (!readonly) marker.on('dragend', () => { const point = marker.getLatLng(); onPoint(point.lat, point.lng); });
        } else marker.setLatLng([lat, lng]);
        map.setView([lat, lng], map.getZoom());
    };
    if (!readonly) map.on('click', event => { setPoint(event.latlng.lat, event.latlng.lng); onPoint(event.latlng.lat, event.latlng.lng); });
    return { setPoint, refresh: () => map.invalidateSize() };
}
