@php
    $navigation = ['beranda' => 'Beranda', 'layanan' => 'Layanan', 'cara-kerja' => 'Cara Kerja', 'keunggulan' => 'Keunggulan', 'testimoni' => 'Testimoni', 'faq' => 'FAQ'];
    $services = [
        ['Ganti Oli', '299.000', 'Pelumasan optimal untuk perjalanan yang lebih nyaman.', 'Penggantian oli membantu menjaga pelumasan dan performa mesin. Jenis oli dan kebutuhan filter disesuaikan dengan kendaraan Anda.'],
        ['Tune Up', '350.000', 'Kembalikan respons dan efisiensi kendaraan Anda.', 'Pemeriksaan dan penyetelan komponen pendukung performa mesin sesuai kondisi kendaraan.'],
        ['Servis Mesin', '500.000', 'Perhatian menyeluruh untuk jantung kendaraan.', 'Pemeriksaan keluhan mesin untuk menentukan kebutuhan perawatan atau perbaikan. Pekerjaan dan sparepart mengikuti hasil pemeriksaan.'],
        ['Servis Rem', '200.000', 'Lebih tenang di setiap perjalanan.', 'Pemeriksaan sistem pengereman, termasuk kondisi kampas dan komponen terkait untuk menentukan perawatan yang diperlukan.'],
        ['Aki', '700.000', 'Daya yang siap menemani aktivitas Anda.', 'Pemeriksaan kondisi aki dan kebutuhan penggantian. Spesifikasi aki disesuaikan dengan jenis kendaraan.'],
        ['Ban', '600.000', 'Traksi yang baik, kendali yang lebih nyaman.', 'Pemeriksaan kondisi ban dan kebutuhan penggantian sesuai ukuran serta spesifikasi kendaraan.'],
        ['Pemeriksaan Umum', '150.000', 'Kenali kondisi kendaraan lebih awal.', 'Pemeriksaan umum untuk membantu mengenali kondisi kendaraan dan rekomendasi perawatan selanjutnya.'],
    ];
    $serviceImages = ['service-oil.png', 'service-tuneup.png', 'service-engine.png', 'service-brake.png', 'service-battery.png', 'service-tire.png'];
    $steps = [
        ['Pilih Layanan', 'Temukan perawatan yang sesuai dengan kebutuhan kendaraan Anda.'],
        ['Tentukan Lokasi', 'Tentukan lokasi dan ajukan jadwal yang nyaman untuk Anda.'],
        ['Mekanik Datang', 'Mekanik memeriksa kendaraan dan menjelaskan kebutuhan servis.'],
        ['Kendaraan Kembali Prima', 'Selesaikan perawatan dan kembali jalani aktivitas dengan tenang.'],
    ];
    $benefits = [
        ['shield', 'Mekanik Terverifikasi', 'Kendaraan Anda ditangani dengan teliti oleh mekanik yang memahami pekerjaannya.'],
        ['wrench', 'Harga Lebih Transparan', 'Pahami estimasi biaya dan kebutuhan perawatan sebelum pekerjaan dimulai.'],
        ['lock', 'Riwayat Servis Tersimpan', 'Catatan perawatan dalam satu tempat, untuk keputusan yang lebih baik di perjalanan berikutnya.'],
    ];
    $testimonials = [
        ['B', 'Budi', 'Honda Brio', 'Booking gampang, mekanik datang tepat waktu dan biaya dijelaskan dari awal.'],
        ['S', 'Sinta', 'Toyota Avanza', 'Praktis banget karena servis bisa dilakukan di rumah.'],
        ['A', 'Andi', 'Mitsubishi Xpander', 'Harga sesuai estimasi dan pengerjaannya rapi.'],
    ];
    $faqs = [
        ['Apakah Servisa melayani panggilan ke rumah?', 'Ya, Anda dapat mengajukan servis panggilan ke rumah atau lokasi yang Anda tentukan. Ketersediaan mekanik dan kesesuaian lokasi akan dikonfirmasi saat pemesanan.'],
        ['Apakah harga sudah termasuk jasa?', 'Harga yang ditampilkan merupakan estimasi awal. Rincian jasa dan sparepart bergantung pada layanan serta kondisi kendaraan dan perlu dikonfirmasi sebelum pengerjaan.'],
        ['Apakah saya bisa memilih jadwal servis?', 'Anda dapat mengajukan jadwal servis yang diinginkan. Jadwal akhir menyesuaikan ketersediaan mekanik dan akan dikonfirmasi.'],
        ['Apakah ada garansi pengerjaan?', 'Ketentuan garansi mengikuti jenis pekerjaan dan sparepart yang digunakan. Konfirmasikan cakupan serta masa garansi sebelum menyetujui pengerjaan.'],
        ['Wilayah mana saja yang dilayani?', 'Servisa berlokasi di Batam, Indonesia. Cakupan lokasi servis panggilan perlu dikonfirmasi pada saat pemesanan.'],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#071e38">
    <meta name="description" content="Servisa membantu Anda merawat kendaraan dengan mekanik profesional, servis di lokasi, dan biaya yang transparan.">
    <title>Servisa — Servis Kendaraan Tanpa Ribet</title>
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}">
    <link rel="stylesheet" href="{{ asset('css/landing-refinements.css') }}?v={{ filemtime(public_path('css/landing-refinements.css')) }}">
    <script defer src="{{ asset('js/landing.js') }}"></script>
</head>
<body>
<a class="skip-link" href="#konten">Langsung ke konten</a>
<header class="site-header">
    <div class="container nav-shell">
        <a class="brand" href="#beranda" aria-label="Servisa, beranda">
            <img src="{{ asset('images/logo-servisa.png') }}" width="46" height="46" alt="Logo Servisa">
            <span>SERVISA</span>
        </a>
        <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="main-navigation" aria-label="Buka menu"><span></span><span></span></button>
        <nav id="main-navigation" aria-label="Navigasi utama">
            <div class="nav-links">
                @foreach ($navigation as $id => $label)<a href="#{{ $id }}">{{ $label }}</a>@endforeach
            </div>
            <div class="nav-actions"><a href="{{ route('login') }}">Masuk</a><a class="button button-small" href="{{ route('register') }}">Pesan Servis <span aria-hidden="true">↗</span></a></div>
        </nav>
    </div>
</header>
<main id="konten">
    <section class="hero" id="beranda" aria-labelledby="hero-title">
        <div class="container hero-grid">
            <div class="hero-copy">
                <p class="eyebrow hero-enter"><span class="orange-line"></span> MEKANIK PROFESIONAL, LEBIH DEKAT DENGAN ANDA</p>
                <h1 class="hero-enter" id="hero-title">Servis Kendaraan<br><em>Tanpa Ribet</em></h1>
                <p class="hero-description hero-enter">Mekanik profesional siap datang ke lokasi Anda.<br> Cepat, transparan, dan terpercaya.</p>
                <div class="hero-actions hero-enter"><a class="button" href="{{ route('register') }}">Pesan Servis Sekarang <span aria-hidden="true">↗</span></a><a class="text-link" href="#layanan">Lihat Layanan <span aria-hidden="true">↓</span></a></div>
                <ul class="trust-points hero-enter"><li>Mekanik Terverifikasi</li><li>Servis di Lokasi Anda</li><li>Harga Transparan</li></ul>
            </div>
            <div class="hero-visual" aria-label="Mobil putih dengan layanan Servisa">
                <span class="visual-word" aria-hidden="true">CARE.</span>
                <div class="hero-orbit" aria-hidden="true"></div>
                <div class="car-motion"><img class="hero-car" src="{{ asset('images/car-hero.png') }}" alt="Mobil sedan putih tampak depan dan samping" width="1448" height="1086" fetchpriority="high"></div>
                <div class="floating-info info-mechanic"><span class="icon">@include('components.icon', ['name' => 'shield'])</span><span><strong>Mekanik Profesional</strong><small>Perawatan yang Anda percaya</small></span></div>
                <div class="floating-info info-location"><span class="icon">@include('components.icon', ['name' => 'pin'])</span><span><strong>Servis di Lokasi</strong><small>Kami yang datang kepada Anda</small></span></div>
                <div class="floating-info info-secure"><span class="secure-dot"></span> Transaksi Aman &amp; Terpercaya</div>
                <p class="visual-caption">YOUR CAR. OUR CARE.</p>
            </div>
        </div>
    </section>
    <section class="statistics container" aria-label="Gambaran layanan Servisa">
        @foreach (['500+' => 'Servis Selesai', '100+' => 'Mekanik Profesional', '4.9/5' => 'Rating Pelanggan', '24/7' => 'Pemesanan Layanan'] as $value => $label)
            <div class="stat-item"><x-landing-sprite sheet="stats" :index="$loop->index" /><div><strong>{{ $value }}</strong><span>{{ $label }}</span></div></div>
        @endforeach
        <p class="presentation-note">Angka ilustrasi untuk presentasi layanan.</p>
    </section>
    <section class="section container" id="layanan" aria-labelledby="services-title">
        <div class="section-heading reveal"><div><p class="eyebrow">01 / LAYANAN KAMI</p><h2 id="services-title">Perawatan Kendaraan dalam Satu Platform</h2></div><p>Dari perawatan rutin hingga perbaikan.<br>Temukan layanan yang kendaraan Anda butuhkan.</p></div>
        <div class="service-grid">
            @foreach ($services as $service)
                <article class="service-card reveal">
                    <div class="service-top">
                        @if (isset($serviceImages[$loop->index]))
                            <img class="service-image" src="{{ asset('images/'.$serviceImages[$loop->index]) }}?v={{ filemtime(public_path('images/'.$serviceImages[$loop->index])) }}" alt="{{ $service[0] }}" width="1254" height="1254" loading="lazy" decoding="async">
                        @else
                            <x-landing-sprite sheet="stats" :index="0" class="service-inspection-icon" />
                        @endif
                    </div>
                    <h3>{{ $service[0] }}</h3>
                    <div class="service-bottom"><span>Mulai dari <strong>Rp{{ $service[1] }}</strong></span><button type="button" class="detail-button" data-service-title="{{ $service[0] }}" data-service-price="{{ $service[1] }}" data-service-description="{{ $service[3] }}" aria-label="Lihat Detail {{ $service[0] }}">Lihat Detail <span aria-hidden="true">↗</span></button></div>
                </article>
            @endforeach
        </div>
        <p class="price-note">Harga dapat berbeda tergantung jenis kendaraan, kondisi kendaraan, dan kebutuhan sparepart.</p>
    </section>
    <section class="vehicle-section" aria-labelledby="vehicle-title">
        <div class="container vehicle-layout">
            <div class="vehicle-heading reveal">
                <p class="eyebrow">LEBIH DARI SEKADAR SERVIS</p>
                <h2 id="vehicle-title">Kami Memahami Kendaraan Anda<br><span>Hingga ke Setiap Detail</span></h2>
                <p>Dengan teknisi profesional dan peralatan lengkap, kami memastikan setiap komponen kendaraan mendapatkan perawatan terbaik.</p>
                <a class="button" href="#layanan">Pelajari Lebih Lanjut <span aria-hidden="true">→</span></a>
            </div>
            <div class="vehicle-blueprint reveal" data-vehicle-preview>
                <img src="{{ asset('images/exploded-car.png') }}" alt="Exploded view mobil putih: bodi, mesin, interior, suspensi dan rangka tersusun terpisah" width="1448" height="1086" loading="lazy" decoding="async">
            </div>
            <ul class="component-list">
                @foreach (['Eksterior' => 'Body & Panel', 'Interior' => 'Kabin & Fitur', 'Mesin' => 'Performa Optimal', 'Suspensi' => 'Stabil & Nyaman', 'Rangka' => 'Kuat & Aman'] as $part => $description)
                    <li class="reveal"><strong>{{ $part }}</strong><span>{{ $description }}</span></li>
                @endforeach
            </ul>
        </div>
    </section>
    <section class="section container" id="cara-kerja" aria-labelledby="steps-title">
        <div class="section-heading reveal"><div><p class="eyebrow">02 / CARA KERJA</p><h2 id="steps-title">Mudah dalam 4 Langkah</h2></div><p>Anda atur waktunya.<br>Kami bantu urus kendaraannya.</p></div>
        <ol class="steps">
            @foreach ($steps as $step)<li class="reveal"><span class="step-number">{{ $loop->iteration }}</span><x-landing-sprite sheet="steps" :index="$loop->index" /><h3>{{ $step[0] }}</h3><p>{{ $step[1] }}</p></li>@endforeach
        </ol>
    </section>
    <section class="benefits-section" id="keunggulan" aria-labelledby="benefits-title">
        <div class="container section">
            <div class="section-heading reveal"><div><p class="eyebrow">03 / STANDAR SERVISA</p><h2 id="benefits-title">Lebih dari Sekadar<br>Layanan Servis</h2></div><p>Bukan cuma datang ke lokasi. Kami bikin proses servis lebih jelas, aman, dan nyaman dari awal sampai selesai.</p></div>
            <div class="benefit-grid">@foreach ($benefits as $benefit)<article class="benefit-card reveal"><span class="benefit-number" aria-hidden="true">0{{ $loop->iteration }}</span><x-landing-sprite sheet="benefit" :index="$loop->index" /><h3>{{ $benefit[1] }}</h3><p>{{ $benefit[2] }}</p></article>@endforeach</div>
        </div>
    </section>
    <section class="section container" id="testimoni" aria-labelledby="testimonials-title">
        <div class="section-heading reveal"><div><p class="eyebrow">04 / CERITA PERJALANAN</p><h2 id="testimonials-title">Testimoni Pelanggan</h2></div><p>Gambaran pengalaman bersama Servisa.<br><small>Contoh testimoni untuk presentasi.</small></p></div>
        <div class="testimonial-grid">@foreach ($testimonials as $review)<figure class="testimonial reveal"><span class="stars" aria-label="5 dari 5 bintang">★★★★★</span><blockquote>“{{ $review[3] }}”</blockquote><figcaption><span class="avatar" aria-hidden="true">{{ $review[0] }}</span><span><strong>{{ $review[1] }}</strong><small>{{ $review[2] }} · Batam</small></span></figcaption></figure>@endforeach</div>
    </section>
    <section class="faq-section container section" id="faq" aria-labelledby="faq-title">
        <div class="faq-heading reveal"><p class="eyebrow">05 / SEBELUM MEMULAI</p><h2 id="faq-title">Ada Pertanyaan?<br>Kami Bantu Jawab.</h2><p>Beberapa hal yang perlu Anda ketahui<br>sebelum memesan layanan.</p></div>
        <div class="faq-list">@foreach ($faqs as $faq)<div class="faq-item"><h3><button type="button" class="faq-toggle" aria-expanded="false" aria-controls="faq-answer-{{ $loop->iteration }}" id="faq-question-{{ $loop->iteration }}">{{ $faq[0] }}<span aria-hidden="true">+</span></button></h3><div class="faq-answer" id="faq-answer-{{ $loop->iteration }}" role="region" aria-labelledby="faq-question-{{ $loop->iteration }}" hidden><div><p>{{ $faq[1] }}</p></div></div></div>@endforeach</div>
    </section>
    <section class="final-cta container reveal"><div><p class="eyebrow">PERJALANAN BAIK DIMULAI DARI SINI</p><h2>Kendaraan Bermasalah?<br><span>Servisa Siap Datang.</span></h2><p>Pesan layanan sekarang dan dapatkan mekanik terpercaya langsung ke lokasi Anda.</p></div><a class="button" href="{{ route('register') }}">Pesan Servis Sekarang <span aria-hidden="true">↗</span></a></section>
</main>
<footer class="container site-footer">
    <div class="footer-grid">
        <div class="footer-brand"><a class="brand" href="#beranda"><img src="{{ asset('images/logo-servisa.png') }}" alt="Logo Servisa" width="46" height="46" loading="lazy"><span>SERVISA</span></a><p>Mekanik Siap Datang ke Lokasi Anda.</p><span class="footer-tagline">Better care. Better journeys.</span></div>
        <div><h2>Navigasi</h2><a href="#beranda">Beranda</a><a href="#cara-kerja">Cara Kerja</a><a href="#keunggulan">Keunggulan</a><a href="#faq">FAQ</a></div>
        <div><h2>Layanan</h2><a href="#layanan">Perawatan Rutin</a><a href="#layanan">Perbaikan Kendaraan</a><a href="#layanan">Pemeriksaan Umum</a></div>
        <div>
            <h2>Kontak</h2>
            <p>Batam, Indonesia</p>
            <a href="tel:+6282388486205">082388486205</a>
            <a href="mailto:Hendrikhuang51@gmail.com" style="overflow-wrap: anywhere;">Hendrikhuang51@gmail.com</a>
        </div>
    </div>
    <div class="footer-bottom"><span>© {{ date('Y') }} Servisa. Semua hak dilindungi.</span><div><button class="legal-button" type="button" data-notice-title="Kebijakan Privasi">Kebijakan Privasi</button><button class="legal-button" type="button" data-notice-title="Syarat & Ketentuan">Syarat & Ketentuan</button></div></div>
</footer>
<dialog class="service-dialog" aria-labelledby="dialog-title">
    <form method="dialog"><button class="dialog-close" aria-label="Tutup detail" type="submit">×</button></form>
    <p class="eyebrow">SERVISA / INFORMASI</p><h2 id="dialog-title"></h2><p data-dialog-description></p><p class="dialog-price" data-dialog-price></p><p class="price-note" data-dialog-note>Harga dapat berbeda tergantung jenis kendaraan, kondisi kendaraan, dan kebutuhan sparepart.</p><a class="button" data-dialog-cta href="{{ route('register') }}">Pesan Servis <span aria-hidden="true">↗</span></a>
</dialog>
</body>
</html>
