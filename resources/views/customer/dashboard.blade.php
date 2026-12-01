@extends('layouts.customer')
@section('content')
<section class="d-hero" aria-labelledby="welcome-title">
    <div class="d-hero-copy"><h1 id="welcome-title">Halo, {{ $displayName }}!</h1><p>Kendaraan yang terawat, perjalanan lebih bermakna.<br>Servisa selalu siap membantu kamu.</p>
        <div class="d-hero-actions"><a class="d-button" href="{{ route('dashboard.pelanggan.section', 'pesan-servis') }}"><x-dashboard-icon name="plus" />Pesan Servis Sekarang</a><button type="button" class="d-how" data-how-it-works-open aria-haspopup="dialog" aria-controls="how-it-works-modal"><span class="d-play"><x-dashboard-icon name="play" /></span><span>Lihat Cara Kerja<br>Servisa</span></button></div>
    </div>
    <p class="d-quote">“Perawatan hari ini,<br>perjalanan lebih baik esok.”</p>
</section>
<section class="d-stats" aria-label="Ringkasan aktivitas">
    @foreach($stats as $stat)<article class="d-stat"><span class="d-stat-icon"><x-dashboard-icon :name="$stat['icon']" /></span><div><h2>{{ $stat['label'] }}</h2><strong>{{ $stat['value'] }}</strong><p>{{ $stat['caption'] }}</p></div></article>@endforeach
</section>
<div class="d-content-grid">
    <section class="d-panel d-orders">
        <header class="d-panel-heading"><h2>Pesanan Aktif</h2><a href="{{ route('dashboard.pelanggan.section', 'pesanan') }}">Lihat Semua <x-dashboard-icon name="arrow-right" /></a></header>
        <div class="d-order-inner">
            @if($activeOrder)
            <div class="d-order-summary">
                <div class="d-vehicle-placeholder" aria-label="Ilustrasi kendaraan"><x-vehicle-icon :type="$activeOrder['vehicleType']" :size="64" /></div>
                <div class="d-order-copy"><h3>{{ $activeOrder['service'] }}</h3><p>{{ $activeOrder['vehicle'] }} <span>·</span> {{ $activeOrder['plate'] }}</p><p class="d-meta"><x-dashboard-icon name="calendar-days" />{{ $activeOrder['date'] }} <span>·</span> {{ $activeOrder['time'] }}</p><p class="d-meta"><x-dashboard-icon name="map-pin" />{{ $activeOrder['address'] }}</p></div>
                <span class="d-status">{{ $activeOrder['status'] }}</span>
            </div>
            <p class="d-meta">{{ $activeOrder['code'] }}@if($activeOrder['mechanic']) · Mekanik: {{ $activeOrder['mechanic'] }}@endif</p>
            <div class="d-timeline-scroll" tabindex="0" role="region" aria-label="Progres pesanan: {{ $activeOrder['status'] }}">
                <ol class="d-timeline">
                    @foreach($steps as [$icon, $label])<li data-state="{{ $activeOrder['stepStates'][$loop->index] }}" class="{{ $activeOrder['stepStates'][$loop->index] !== 'upcoming' ? 'is-complete' : '' }} {{ $activeOrder['stepStates'][$loop->index] === 'current' ? 'is-current' : '' }}" @if($activeOrder['stepStates'][$loop->index] === 'current') aria-current="step" @endif><span class="d-step-icon"><x-dashboard-icon :name="$icon" /></span><span>{{ $label }}</span></li>@endforeach
                </ol>
            </div>
            @else
            <div class="d-empty"><span class="d-stat-icon"><x-dashboard-icon name="wrench" /></span><h3>Belum Ada Servis Aktif</h3><p>Kendaraan Anda belum memiliki servis yang sedang berlangsung.</p><a class="d-button" href="{{ route('dashboard.pelanggan.section', 'pesan-servis') }}">Pesan Servis</a></div>
            @endif
        </div>
    </section>
    <section class="d-panel d-vehicles">
        <header class="d-panel-heading"><h2>Kendaraan Saya</h2><a href="{{ route('dashboard.pelanggan.section', 'kendaraan') }}">Lihat Semua <x-dashboard-icon name="arrow-right" /></a></header>
        <div class="d-vehicle-list">@forelse($vehicles as $vehicle)<article class="d-vehicle"><span class="d-brand-badge"><x-vehicle-brand-logo :brand="$vehicle['brand']" :vehicle-type="$vehicle['type']" :size="32" /></span><div><h3>{{ $vehicle['name'] }}</h3><p>{{ $vehicle['plate'] }}</p><p>{{ $vehicle['detail'] }}</p></div><span class="d-vehicle-mini" aria-label="Jenis kendaraan: {{ $vehicle['type'] }}"><x-vehicle-icon :type="$vehicle['type']" :size="40" /></span></article>@empty<div class="d-empty"><h3>Belum Ada Kendaraan</h3></div>@endforelse</div>
        <a class="d-add-vehicle" href="{{ route('dashboard.pelanggan.section', 'kendaraan') }}"><x-dashboard-icon name="plus" />Tambah Kendaraan</a>
    </section>
    <section class="d-panel d-services">
        <header class="d-panel-heading"><h2>{{ $servicesTitle }}</h2><a href="{{ route('dashboard.pelanggan.section', 'pesan-servis') }}">Lihat Semua <x-dashboard-icon name="arrow-right" /></a></header>
        <div class="d-service-grid">@forelse($services as $service)<a class="d-service" href="{{ route('dashboard.pelanggan.section', ['section' => 'pesan-servis', 'layanan' => $service['slug']]) }}"><x-dashboard-icon :name="$service['icon']" /><span>{{ $service['name'] }}</span></a>@empty<div class="d-empty"><p>Belum ada layanan tersedia.</p></div>@endforelse</div>
    </section>
    <section class="d-routine"><x-dashboard-icon class="d-routine-art" name="calendar-cog" /><h2>Jadwalkan Servis<br>Rutin Sekarang</h2><p>Rawat kendaraan, jaga performa,<br>perjalanan selalu aman.</p><a class="d-button d-button-white" href="{{ route('dashboard.pelanggan.section', 'pesan-servis') }}">Pesan Servis <x-dashboard-icon name="arrow-right" /></a></section>
    <section class="d-panel d-history">
        <header class="d-panel-heading"><h2>Riwayat Servis Terakhir</h2><a href="{{ route('dashboard.pelanggan.section', 'riwayat') }}">Lihat Semua <x-dashboard-icon name="arrow-right" /></a></header>
        <div class="d-history-list">@forelse($serviceHistory as $history)<article class="d-history-row"><span class="d-history-car"><x-vehicle-icon :type="$history['vehicleType']" /></span><div><h3>{{ $history['service'] }}</h3><p>{{ $history['vehicle'] }} · {{ $history['plate'] }}</p></div><span class="d-history-date"><x-dashboard-icon name="calendar-days" />{{ $history['date'] }}</span><strong>{{ $history['price'] }}</strong><span class="d-status d-success">{{ $history['status'] }}</span></article>@empty<div class="d-empty"><h3>Belum Ada Riwayat Servis</h3><p>Riwayat akan tampil setelah servis selesai.</p></div>@endforelse</div>
    </section>
    <section class="d-panel d-notifications">
        <header class="d-panel-heading"><h2>Notifikasi Terbaru</h2><a href="{{ route('dashboard.pelanggan.section', 'notifikasi') }}">Lihat Semua <x-dashboard-icon name="arrow-right" /></a></header>
        <div>@forelse($notifications as $notification)<article class="d-notification"><span class="d-notification-icon {{ $notification['success'] ? 'is-success' : '' }}"><x-dashboard-icon :name="$notification['icon']" /></span><div><form method="POST" action="{{ route('dashboard.pelanggan.notifications.open', $notification['id']) }}">@csrf<h3><button type="submit" style="font:inherit;color:inherit;background:none;border:0;padding:0;text-align:left;cursor:pointer">{{ $notification['title'] }}</button></h3></form><p>{{ $notification['description'] }}</p></div><span class="d-notification-time">{{ $notification['time'] }}</span></article>@empty<div class="d-empty"><h3>Belum Ada Notifikasi</h3><p>Perkembangan servis Anda akan tampil di sini.</p></div>@endforelse</div>
    </section>
</div>
<x-customer.how-it-works-modal />
@endsection
