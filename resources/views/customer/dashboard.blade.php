@extends('layouts.customer')
@section('content')
<section class="d-hero" aria-labelledby="welcome-title">
    <div class="d-hero-copy"><h1 id="welcome-title">Halo, {{ $displayName }}! <span>👋</span></h1><p>Kendaraan yang terawat, perjalanan lebih bermakna.<br>Servisa selalu siap membantu kamu.</p>
        <div class="d-hero-actions"><a class="d-button" href="{{ route('dashboard.pelanggan.section', 'pesan-servis') }}"><x-dashboard-icon name="plus" />Pesan Servis Sekarang</a><a class="d-how" href="{{ route('home') }}#cara-kerja"><span class="d-play"><x-dashboard-icon name="play" /></span><span>Lihat Cara Kerja<br>Servisa</span></a></div>
    </div>
    <p class="d-quote">“Perawatan hari ini,<br>perjalanan lebih baik esok.”</p>
</section>
<section class="d-stats" aria-label="Ringkasan aktivitas contoh">
    @foreach($stats as $stat)<article class="d-stat"><span class="d-stat-icon"><x-dashboard-icon :name="$stat['icon']" /></span><div><h2>{{ $stat['label'] }}</h2><strong>{{ $stat['value'] }}</strong><p>{{ $stat['caption'] }}</p></div></article>@endforeach
</section>
<div class="d-content-grid">
    <section class="d-panel d-orders">
        <header class="d-panel-heading"><h2>Pesanan Aktif</h2><a href="{{ route('dashboard.pelanggan.section', 'pesanan') }}">Lihat Semua <x-dashboard-icon name="arrow-right" /></a></header>
        <div class="d-order-inner">
            <div class="d-order-summary">
                <div class="d-vehicle-placeholder" aria-label="Ilustrasi kendaraan"><x-dashboard-icon name="car-front" /></div>
                <div class="d-order-copy"><h3>{{ $activeOrder['service'] }}</h3><p>{{ $activeOrder['vehicle'] }} <span>·</span> {{ $activeOrder['plate'] }}</p><p class="d-meta"><x-dashboard-icon name="calendar-days" />{{ $activeOrder['date'] }} <span>·</span> {{ $activeOrder['time'] }}</p><p class="d-meta"><x-dashboard-icon name="map-pin" />{{ $activeOrder['address'] }}</p></div>
                <span class="d-status">{{ $activeOrder['status'] }}</span>
            </div>
            <div class="d-timeline-scroll" tabindex="0" role="region" aria-label="Progres pesanan: Mekanik dalam perjalanan">
                <ol class="d-timeline">
                    @foreach($steps as [$icon, $label])<li class="{{ $loop->index <= $activeOrder['currentStep'] ? 'is-complete' : '' }} {{ $loop->index === $activeOrder['currentStep'] ? 'is-current' : '' }}" @if($loop->index === $activeOrder['currentStep']) aria-current="step" @endif><span class="d-step-icon"><x-dashboard-icon :name="$icon" /></span><span>{{ $label }}</span></li>@endforeach
                </ol>
            </div>
        </div>
    </section>
    <section class="d-panel d-vehicles">
        <header class="d-panel-heading"><h2>Kendaraan Saya</h2><a href="{{ route('dashboard.pelanggan.section', 'kendaraan') }}">Lihat Semua <x-dashboard-icon name="arrow-right" /></a></header>
        <div class="d-vehicle-list">@foreach($vehicles as $vehicle)<article class="d-vehicle"><span class="d-brand-badge">{{ $vehicle['brand'] }}</span><div><h3>{{ $vehicle['name'] }}</h3><p>{{ $vehicle['plate'] }}</p><p>{{ $vehicle['detail'] }}</p></div><span class="d-vehicle-mini" aria-label="Ilustrasi kendaraan"><x-dashboard-icon name="car-front" /></span></article>@endforeach</div>
        <a class="d-add-vehicle" href="{{ route('dashboard.pelanggan.section', 'kendaraan') }}"><x-dashboard-icon name="plus" />Tambah Kendaraan</a>
    </section>
    <section class="d-panel d-services">
        <header class="d-panel-heading"><h2>Layanan Populer</h2><a href="{{ route('dashboard.pelanggan.section', 'pesan-servis') }}">Lihat Semua <x-dashboard-icon name="arrow-right" /></a></header>
        <div class="d-service-grid">@foreach($services as $service)<a class="d-service" href="{{ route('dashboard.pelanggan.section', ['section' => 'pesan-servis', 'layanan' => $service['slug']]) }}"><x-dashboard-icon :name="$service['icon']" /><span>{{ $service['name'] }}</span></a>@endforeach</div>
    </section>
    <section class="d-routine"><x-dashboard-icon class="d-routine-art" name="calendar-cog" /><h2>Jadwalkan Servis<br>Rutin Sekarang</h2><p>Rawat kendaraan, jaga performa,<br>perjalanan selalu aman.</p><a class="d-button d-button-white" href="{{ route('dashboard.pelanggan.section', 'pesan-servis') }}">Pesan Servis <x-dashboard-icon name="arrow-right" /></a></section>
    <section class="d-panel d-history">
        <header class="d-panel-heading"><h2>Riwayat Servis Terakhir</h2><a href="{{ route('dashboard.pelanggan.section', 'riwayat') }}">Lihat Semua <x-dashboard-icon name="arrow-right" /></a></header>
        <div class="d-history-list">@foreach($serviceHistory as $history)<article class="d-history-row"><span class="d-history-car"><x-dashboard-icon name="car-front" /></span><div><h3>{{ $history['service'] }}</h3><p>{{ $history['vehicle'] }} · {{ $history['plate'] }}</p></div><span class="d-history-date"><x-dashboard-icon name="calendar-days" />{{ $history['date'] }}</span><strong>{{ $history['price'] }}</strong><span class="d-status d-success">{{ $history['status'] }}</span></article>@endforeach</div>
    </section>
    <section class="d-panel d-notifications">
        <header class="d-panel-heading"><h2>Notifikasi Terbaru</h2><a href="{{ route('dashboard.pelanggan.section', 'notifikasi') }}">Lihat Semua <x-dashboard-icon name="arrow-right" /></a></header>
        <div>@foreach($notifications as $notification)<article class="d-notification"><span class="d-notification-icon {{ $notification['success'] ? 'is-success' : '' }}"><x-dashboard-icon :name="$notification['icon']" /></span><div><h3>{{ $notification['title'] }}</h3><p>{{ $notification['description'] }}</p></div><span class="d-notification-time">{{ $notification['time'] }}</span></article>@endforeach</div>
    </section>
</div>
@endsection
