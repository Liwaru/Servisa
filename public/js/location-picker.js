export class LocationSelection {
    constructor({ request, onChange, delay = 1000, schedule = (...args) => globalThis.setTimeout(...args), cancel = timer => globalThis.clearTimeout(timer) }) {
        Object.assign(this, { request, onChange, delay, schedule, cancel });
        this.cache = new Map(); this.version = 0;
        this.state = { latitude: '', longitude: '', address: '', quote: null, pending: false, valid: false, message: '' };
    }
    emit() { this.state.valid = !this.state.pending && !!this.state.quote && !!this.state.address.trim(); this.onChange({ ...this.state }); }
    select(latitude, longitude, { address = '', geocode = true } = {}) {
        this.cancel(this.timer); const version = ++this.version;
        this.state = { latitude, longitude, address, quote: null, pending: true, valid: false, message: 'Memeriksa lokasi dan Biaya Panggilan...' }; this.emit();
        this.timer = this.schedule(() => this.resolve(version, geocode), this.delay);
    }
    setAddress(address) { this.state.address = address; this.emit(); }
    async resolve(version, geocode) {
        const { latitude, longitude } = this.state;
        const key = `${Number(latitude).toFixed(5)},${Number(longitude).toFixed(5)},${geocode}`;
        try {
            const result = this.cache.get(key) ?? await this.request({ latitude, longitude, geocode });
            if (version !== this.version) return;
            if (result.alamat || !geocode) this.cache.set(key, result);
            this.state.quote = result;
            if (geocode) this.state.address = result.alamat || '';
            this.state.message = geocode && !result.alamat ? 'Alamat otomatis tidak ditemukan. Silakan isi alamat secara manual.' : 'Lokasi berada dalam area layanan. Pesanan menunggu persetujuan admin.';
        } catch (error) {
            if (version !== this.version) return;
            this.state.quote = null;
            this.state.message = error.message || 'Lokasi belum dapat diperiksa. Silakan coba lagi.';
        }
        this.state.pending = false; this.emit();
    }
}

export function geolocate(geolocation, onPoint, onError) {
    if (!geolocation) { onError('Lokasi otomatis tidak tersedia. Pilih titik secara manual pada peta.'); return; }
    geolocation.getCurrentPosition(position => onPoint(position.coords.latitude, position.coords.longitude), error => {
        const messages = {
            1: 'Akses lokasi belum diizinkan. Kamu tetap bisa menentukan lokasi secara manual melalui peta. Untuk mencoba kembali, buka izin lokasi di pengaturan situs browser.',
            2: 'Lokasi perangkat tidak tersedia. Pilih lokasi secara manual melalui peta.',
            3: 'Pencarian lokasi terlalu lama. Coba kembali atau pilih lokasi secara manual melalui peta.',
        };
        onError(messages[error.code] || 'Lokasi otomatis gagal ditemukan. Pilih titik secara manual pada peta.');
    }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 60000 });
}

export function setCallLocationVisibility(fieldset, kind) {
    const visible = kind === 'panggilan';
    fieldset.hidden = !visible; fieldset.disabled = !visible;
    return visible;
}

export async function initializePicker(root, createMap) {
    const config = JSON.parse(root.querySelector('[data-location-config]').textContent);
    const editor = root.querySelector('[data-location-editor]');
    const lat = root.querySelector('[data-latitude]'), lon = root.querySelector('[data-longitude]');
    const address = root.querySelector('[data-location-address]'), detail = root.querySelector('[data-location-detail]');
    const status = root.querySelector('[data-location-status]'), quote = root.querySelector('[data-location-quote]');
    const save = root.querySelector('[data-save-primary]'), saveStatus = root.querySelector('[data-save-status]');
    const token = root.closest('form').querySelector('[name="_token"]').value;
    const money = amount => 'Rp ' + new Intl.NumberFormat('id-ID').format(amount);
    let map, mapPromise, initialized = false, confirmed = false, gpsPending = false;
    const confirmation = root.querySelector('[data-confirm-location]');
    const confirmationInput = root.querySelector('[data-location-confirmed]');
    const invalidate = () => { confirmed = false; if (confirmationInput) confirmationInput.value = ''; };
    const selectPoint = (latitude, longitude, options = {}) => { invalidate(); selection.select(latitude, longitude, options); };
    const notify = () => root.dispatchEvent(new CustomEvent('location:change', { bubbles: true }));
    const api = async (url, values, method = 'POST') => {
        const response = await fetch(url, { method, headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(values) });
        const data = await response.json();
        if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || (response.status === 429 ? 'Terlalu banyak permintaan. Tunggu sebentar, lalu pilih titik kembali.' : 'Lokasi belum dapat diperiksa. Silakan coba lagi.'));
        return data;
    };
    const selection = new LocationSelection({
        request: point => api(root.dataset.previewUrl, point),
        onChange: state => {
            lat.value = state.latitude; lon.value = state.longitude; address.value = state.address;
            root.dataset.valid = String(state.valid && confirmed && root.dataset.mustSave !== 'true');
            root.dataset.fee = state.quote?.biaya_panggilan ?? '';
            root.dataset.distance = state.quote?.jarak_km ?? '';
            status.textContent = state.message;
            quote.textContent = state.quote ? `Jarak: ${state.quote.jarak_km.toLocaleString('id-ID')} km · Biaya Panggilan: ${money(state.quote.biaya_panggilan)}` : '';
            save.disabled = !state.valid || !confirmed;
            if (confirmation) { confirmation.disabled = !state.valid; confirmation.textContent = confirmed ? 'Lokasi Dikonfirmasi' : 'Konfirmasi Lokasi Ini'; }
            notify();
        },
    });
    async function ensureMap() {
        if (!mapPromise) mapPromise = createMap(root, config, false, (latitude, longitude) => selectPoint(latitude, longitude))
            .then(instance => { map = instance; return instance; })
            .catch(() => { root.querySelector('[data-map-message]').textContent = 'Peta gagal dimuat. Coba muat ulang atau gunakan lokasi otomatis. Datang ke Bengkel tetap tersedia.'; return null; });
        await mapPromise; map?.refresh();
    }
    async function open() {
        editor.hidden = false; await ensureMap();
        if (!initialized) {
            initialized = true;
            if (lat.value !== '' && lon.value !== '') {
                map?.setPoint(Number(lat.value), Number(lon.value));
                selectPoint(Number(lat.value), Number(lon.value), { address: address.value, geocode: false });
            }
        }
    }
    root.querySelector('[data-set-primary]')?.addEventListener('click', () => { root.dataset.mustSave = 'true'; save.hidden = false; selection.emit(); open(); });
    root.querySelector('[data-custom-location]')?.addEventListener('click', () => { root.dataset.mustSave = 'false'; save.hidden = true; selection.emit(); open(); });
    root.querySelector('[data-use-primary]')?.addEventListener('click', async () => {
        root.dataset.mustSave = 'false'; save.hidden = true; await open();
        lat.value = config.primary.latitude; lon.value = config.primary.longitude;
        detail.value = config.primary.detail_alamat || '';
        map?.setPoint(Number(lat.value), Number(lon.value));
        selectPoint(Number(lat.value), Number(lon.value), { address: config.primary.alamat || '', geocode: false });
    });
    confirmation?.addEventListener('click', () => {
        if (!selection.state.valid) return;
        confirmed = true;
        if (confirmationInput) confirmationInput.value = '1';
        selection.emit();
    });
    root.querySelector('[data-manual-location]')?.addEventListener('click', async () => {
        root.querySelector('[data-gps-consent]').hidden = true;
        await open();
        root.querySelector('[data-map]').focus();
    });
    const gps = root.querySelector('[data-geolocate]');
    const explanation = root.querySelector('[data-gps-consent]');
    gps.addEventListener('click', async () => {
        await open();
        explanation.hidden = false;
    });
    root.querySelector('[data-gps-request]')?.addEventListener('click', async () => {
        if (gpsPending) return;
        if (!globalThis.isSecureContext) {
            status.textContent = 'GPS memerlukan HTTPS atau localhost. Kamu tetap bisa memilih lokasi pada peta.';
            return;
        }
        const selectionVersion = selection.version;
        gpsPending = true;
        const requestButton = root.querySelector('[data-gps-request]');
        requestButton.disabled = true;
        status.textContent = 'Menunggu izin dan mencari lokasi perangkat...';
        const done = () => { gpsPending = false; requestButton.disabled = false; };
        geolocate(navigator.geolocation, (latitude, longitude) => {
            done();
            if (selectionVersion !== selection.version) return;
            explanation.hidden = true;
            map?.setPoint(latitude, longitude);
            // Preview only after the customer approves sending this point.
            invalidate();
            selection.cancel(selection.timer); selection.version++;
            selection.state = { latitude, longitude, address: '', quote: null, pending: false, valid: false, message: 'Periksa posisi pin. Tekan Periksa Jarak untuk mengirim lokasi terpilih dan menghitung biaya.' };
            selection.emit();
        }, message => { done(); status.textContent = message; });
    });
    root.querySelector('[data-preview-location]')?.addEventListener('click', () => {
        if (lat.value !== '' && lon.value !== '') selectPoint(Number(lat.value), Number(lon.value), { address: address.value });
        else status.textContent = 'Pilih titik di peta atau gunakan lokasi perangkat terlebih dahulu.';
    });
    address.addEventListener('input', () => { invalidate(); selection.setAddress(address.value); });
    save.addEventListener('click', async () => {
        if (!selection.state.valid || !confirmed) return;
        save.disabled = true;
        try {
            const data = await api(root.dataset.saveUrl, { latitude: lat.value, longitude: lon.value, alamat: address.value, detail_alamat: detail.value }, 'PATCH');
            config.primary = { latitude: lat.value, longitude: lon.value, alamat: address.value, detail_alamat: detail.value };
            root.dataset.mustSave = 'false'; saveStatus.textContent = data.message;
            root.querySelector('[data-primary-prompt]')?.setAttribute('hidden', '');
        } catch (error) { saveStatus.textContent = error.message || 'Lokasi gagal disimpan. Silakan coba lagi.'; }
        selection.emit();
    });
    root.addEventListener('location:activate', () => { if (!editor.hidden) open(); });
    if (root.dataset.context === 'profile' || !root.closest('[data-call-location]')?.hidden) {
        if (!editor.hidden) open();
    }
    return selection;
}
