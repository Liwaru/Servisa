import { setCallLocationVisibility } from './location-picker.js';
export const compatible = (vehicleType, serviceType) => serviceType === 'semua' || vehicleType === serviceType;
export const calculateTotal = (prices, kind, fee) => prices.reduce((total, price) => total + price, 0) + (kind === 'panggilan' ? fee : 0);
export function initBooking(form) {
    const cards = [...form.querySelectorAll('[data-service-card]')];
    const review = form.querySelector('[data-review]');
    const confirm = form.querySelector('[data-confirm]');
    const money = cents => 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(cents / 100);
    const row = (label, value) => {
        const p = document.createElement('p'); p.className = 'booking-cost';
        const span = document.createElement('span'); span.textContent = label;
        const strong = document.createElement('strong'); strong.textContent = value;
        p.append(span, strong); review.append(p);
    };
    function update() {
        const vehicle = form.querySelector('[name="id_kendaraan"]:checked');
        const kind = form.querySelector('[name="jenis_servis"]:checked')?.value;
        let available = 0;
        cards.forEach(card => {
            const input = card.querySelector('input');
            const allowed = !!vehicle && compatible(vehicle.dataset.type, card.dataset.type);
            card.hidden = !allowed; input.disabled = !allowed;
            if (!allowed) input.checked = false;
            if (allowed) available++;
        });
        form.querySelector('[data-no-services]').hidden = available > 0;
        const locationFields = form.querySelector('[data-call-location]');
        const picker = form.querySelector('[data-location-picker]');
        const wasHidden = locationFields.hidden;
        setCallLocationVisibility(locationFields, kind);
        if (wasHidden && kind === 'panggilan') picker.dispatchEvent(new CustomEvent('location:activate'));
        const selected = cards.map(card => card.querySelector('input')).filter(input => input.checked && !input.disabled);
        const fee = Number(picker.dataset.fee || 0) * 100;
        review.replaceChildren();
        row('Kendaraan', vehicle?.dataset.name ?? 'Pilih kendaraan');
        row('Jenis servis', kind === 'panggilan' ? 'Panggilan Mekanik' : 'Datang ke Bengkel');
        row('Jadwal (WIB)', form.elements.tanggal_servis.value.replace('T', ' ') || 'Belum dipilih');
        if (kind === 'panggilan') {
            row('Lokasi', form.elements.alamat_lokasi.value || 'Pilih pin lokasi');
            row('Detail alamat', form.elements.detail_alamat.value || '-');
            row('Jarak', picker.dataset.distance ? picker.dataset.distance + ' km' : 'Belum diperiksa');
        }
        row('Keluhan', form.elements.keluhan.value || 'Belum diisi');
        selected.forEach(input => row(input.dataset.name, money(Number(input.dataset.price))));
        if (!selected.length) row('Layanan', 'Pilih minimal satu layanan');
        const locationReady = kind !== 'panggilan' || picker.dataset.valid === 'true';
        row('Biaya Panggilan', locationReady ? money(kind === 'panggilan' ? fee : 0) : 'Pilih lokasi yang valid');
        row('Total', locationReady ? money(calculateTotal(selected.map(input => Number(input.dataset.price)), kind, fee)) : 'Menunggu lokasi valid');
        confirm.disabled = !vehicle || !selected.length || !locationReady;
    }
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    form.addEventListener('location:change', update);
    form.addEventListener('submit', event => {
        if (confirm.disabled) { event.preventDefault(); return; }
        confirm.disabled = true; confirm.textContent = 'Menyimpan pesanan...';
    });
    globalThis.addEventListener?.('pageshow', update);
    update();
}
if (typeof document !== 'undefined') document.querySelectorAll('[data-booking-form]').forEach(initBooking);
