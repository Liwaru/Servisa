// Presentation-only reuse of the existing read-only adapter. No geocoding or pricing.
export function createReadonlyMapRenderer(createMap) {
    const instances = new WeakMap();
    return async root => {
        const latitude = Number(root.dataset.latitude), longitude = Number(root.dataset.longitude);
        if (root.dataset.latitude === '' || root.dataset.longitude === '' || !Number.isFinite(latitude) || !Number.isFinite(longitude) || Math.abs(latitude) > 90 || Math.abs(longitude) > 180) return;
        try {
            if (!instances.has(root)) instances.set(root, createMap(root, { workshop: { latitude, longitude }, tileUrl: root.dataset.tileUrl }, true));
            const map = await instances.get(root);
            // Read latest values after async initialization so an earlier refresh cannot restore a stale pin.
            map.setPoint(Number(root.dataset.latitude), Number(root.dataset.longitude));
            map.refresh();
        } catch {
            instances.delete(root);
            root.querySelector('[data-map-message]').textContent = 'Peta tidak dapat dimuat. Alamat tersimpan tetap tersedia.';
        }
    };
}
