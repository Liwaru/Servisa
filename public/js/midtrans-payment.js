export function initializeMidtrans(form, { fetcher = fetch, snap = () => window.snap, navigate = url => window.location.assign(url) } = {}) {
    const button = form.querySelector('button');
    const message = form.querySelector('[data-midtrans-message]');
    const show = text => { message.textContent = text; button.disabled = false; };
    const callbacks = {
        onSuccess: () => { show('Memuat status pembayaran yang diverifikasi server.'); navigate(form.dataset.detailUrl); },
        onPending: () => show('Menunggu pembayaran. Gunakan Cek Status Pembayaran untuk memeriksa status gateway.'),
        onError: () => show('Pembayaran belum dapat dilanjutkan. Cek status gateway sebelum mencoba kembali.'),
        onClose: () => show('Jendela pembayaran ditutup. Status pembayaran tidak berubah; Anda dapat melanjutkan atau cek status.'),
    };
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (button.disabled) return;
        button.disabled = true;
        message.textContent = 'Membuka Midtrans Sandbox...';
        try {
            if (!snap()?.pay) throw new Error('Layar Midtrans belum dimuat. Periksa koneksi lalu muat ulang halaman.');
            const response = await fetcher(form.action, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value } });
            const data = await response.json();
            if (!response.ok || !data.token) throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : data.message || 'Midtrans belum dapat dibuka.');
            snap().pay(data.token, callbacks);
        } catch (error) { show(error.message || 'Gagal membuka Midtrans. Silakan coba lagi.'); }
    });
    return callbacks;
}

if (typeof document !== 'undefined') document.querySelectorAll('[data-midtrans-form]').forEach(form => initializeMidtrans(form));
