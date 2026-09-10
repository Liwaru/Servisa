@extends('layouts.customer')
@section('title', 'Pesanan Saya')
@section('content')

<link rel="stylesheet" href="{{ asset('css/customer-orders.css') }}?v={{ filemtime(public_path('css/customer-orders.css')) }}">
<section class="d-panel orders-intro">
    <header class="d-panel-heading"><div><h1>Pesanan Saya</h1><p>Pantau perawatan dan perjalanan servis kendaraan Anda.</p></div><a class="d-button" href="{{ route('dashboard.pelanggan.section', 'pesan-servis') }}"><x-dashboard-icon name="plus" />Pesan Servis</a></header>
    @if(session('success'))<p class="orders-feedback" role="status">{{ session('success') }}</p>@endif
    <form method="GET" action="{{ route('dashboard.pelanggan.section', 'pesanan') }}" class="orders-filters">
        <label>Status pesanan<select name="status">@foreach(array_keys(\App\Services\CustomerOrderService::FILTERS) as $status)<option value="{{ $status }}" @selected($filterStatus === $status)>{{ ucfirst($status) }}</option>@endforeach</select></label>
        <label>Cari pesanan<input type="search" name="q" value="{{ $query }}" maxlength="100" placeholder="Kode servis, merek, model, atau no polisi"></label>
        <button class="d-button" type="submit"><x-dashboard-icon name="search" />Terapkan</button>
    </form>
    @if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
</section>
<div class="orders-list">
@forelse($orders as $order)
<article class="d-panel orders-card" id="pesanan-{{ $order->id_servis }}">
    <header><h2>{{ $order->kode_servis }}</h2><span class="orders-badge" data-status="{{ $order->status_servis }}">{{ \App\Support\OrderDisplay::status($order->status_servis) }}</span></header>
    <h3>{{ app(\App\Services\CustomerDashboardData::class)->serviceTitle($order) }}</h3>
    <div class="orders-vehicle"><x-vehicle-brand-logo :brand="$order->kendaraan?->merk ?? ''" :vehicle-type="$order->kendaraan?->jenis_kendaraan" :size="32" /><div><strong>{{ $order->kendaraan ? $order->kendaraan->merk.' '.$order->kendaraan->model : 'Kendaraan tidak tersedia' }}</strong><p>{{ $order->kendaraan?->no_polisi ?? '-' }}</p></div></div>
    <div class="orders-meta"><p><x-dashboard-icon name="calendar-days" />{{ \App\Support\OrderDisplay::date($order->tanggal_servis) }}</p><p><x-dashboard-icon :name="$order->jenis_servis === 'panggilan' ? 'map-pin' : 'house'" />{{ \App\Support\OrderDisplay::kind($order->jenis_servis) }}</p><p><x-dashboard-icon name="user-cog" />{{ $order->penugasanMekanik->first()?->mekanik?->display_name ?? 'Belum Ada Mekanik Ditugaskan' }}</p></div>
    <footer><div><strong class="orders-total">{{ \App\Support\OrderDisplay::money($order->total_biaya) }}</strong><p>{{ \App\Support\OrderDisplay::payment($order->status_pembayaran) }}</p></div><a class="d-button" href="{{ route('dashboard.pelanggan.orders.show', $order->id_servis) }}">Lihat Detail</a></footer>
</article>
@empty
<section class="d-panel d-empty"><x-dashboard-icon name="clipboard-list" /><h2>{{ $filterStatus === 'semua' && $query === '' ? 'Belum Ada Pesanan' : 'Tidak Ada Pesanan yang Cocok' }}</h2><p>{{ $filterStatus === 'semua' && $query === '' ? 'Pesanan servis yang kamu buat akan tampil di sini.' : 'Coba ubah filter status atau kata pencarian.' }}</p><a class="d-button" href="{{ route('dashboard.pelanggan.section', 'pesan-servis') }}">Pesan Servis</a></section>
@endforelse
</div>
@if($orders->hasPages())<nav class="orders-pagination" aria-label="Halaman pesanan">@if($orders->previousPageUrl())<a class="d-button" href="{{ $orders->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $orders->currentPage() }} dari {{ $orders->lastPage() }}</span>@if($orders->nextPageUrl())<a class="d-button" href="{{ $orders->nextPageUrl() }}">Berikutnya</a>@endif</nav>@endif
@endsection
