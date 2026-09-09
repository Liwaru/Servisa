@once
@php
    // Instructional content local to this reusable component, not transactional data.
    $howSteps = [
        ['clipboard-check', 'Pilih Layanan', 'Pilih layanan servis yang sesuai dengan kebutuhan kendaraan Anda.'],
        ['map-pin', 'Tentukan Lokasi', 'Tentukan lokasi servis serta jadwal yang paling nyaman untuk Anda.'],
        ['car-front', 'Mekanik Datang', 'Mekanik Servisa yang telah ditugaskan akan datang ke lokasi Anda.'],
        ['circle-check', 'Kendaraan Kembali Prima', 'Servis dilakukan secara profesional hingga kendaraan siap digunakan kembali.'],
    ];
@endphp
<dialog id="how-it-works-modal" class="d-how-modal" role="dialog" aria-modal="true" aria-labelledby="how-it-works-title" aria-describedby="how-it-works-description">
    <header class="d-how-modal-header">
        <span class="d-how-eyebrow">LEBIH MUDAH BERSAMA SERVISA</span>
        <h2 id="how-it-works-title">Cara Kerja Servisa</h2>
        <p id="how-it-works-description">Servis kendaraan lebih mudah, mulai dari pemesanan hingga kendaraan kembali prima.</p>
        <button class="d-how-close" type="button" data-how-it-works-close aria-label="Tutup cara kerja Servisa" autofocus><x-dashboard-icon name="x" /></button>
    </header>
    <div class="d-how-modal-content">
        <ol class="d-how-steps">
            @foreach($howSteps as [$icon, $title, $description])
                <li>
                    <span class="d-how-step-icon"><x-dashboard-icon :name="$icon" /><span class="d-how-step-number" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span></span>
                    <div><h3>{{ $title }}</h3><p>{{ $description }}</p></div>
                </li>
            @endforeach
        </ol>
        <footer class="d-how-modal-footer">
            <p>Siap merawat kendaraan Anda?</p>
            <div><button class="d-how-dismiss" type="button" data-how-it-works-close>Tutup</button><a class="d-button" data-how-it-works-navigate href="{{ route('dashboard.pelanggan.section', 'pesan-servis') }}">Pesan Servis Sekarang</a></div>
        </footer>
    </div>
</dialog>
<script defer src="{{ asset('js/customer-how-it-works.js') }}?v={{ filemtime(public_path('js/customer-how-it-works.js')) }}"></script>
@endonce
