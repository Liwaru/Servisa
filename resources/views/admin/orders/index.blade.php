@extends('layouts.admin')
@section('title', 'Kelola Pesanan')
@section('content')
@php($display = \App\Support\OrderDisplay::class)
<section class="d-panel orders-intro"><p class="admin-eyebrow">OPERASIONAL SERVISA</p><h1>Kelola Pesanan</h1><p>Tinjau booking, konfirmasi pesanan, dan tentukan mekanik yang tersedia.</p>
<form class="orders-filters admin-filters" method="GET" action="{{ route('dashboard.admin.orders.index') }}">
<label>Status<select name="status">@foreach(['semua'=>'Semua','menunggu'=>'Menunggu','perlu_mekanik'=>'Perlu Mekanik','berlangsung'=>'Berlangsung','selesai'=>'Selesai','dibatalkan'=>'Dibatalkan'] as $value=>$label)<option value="{{ $value }}" @selected($filter === $value)>{{ $label }}</option>@endforeach</select></label>
<label>Cari pesanan<input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="Kode, pelanggan, telepon, atau kendaraan"></label><button class="d-button" type="submit"><x-dashboard-icon name="search" />Cari</button><a href="{{ route('dashboard.admin.orders.index') }}">Reset</a>
</form></section>
<p>{{ $orders->total() }} pesanan ditemukan</p>
<div class="orders-list">
@forelse($orders as $order)
<article class="d-panel orders-card"><header><h2>{{ $order->kode_servis }}</h2><span class="orders-badge" data-status="{{ $order->status_servis }}">{{ $display::status($order->status_servis) }}</span></header>
<dl class="orders-facts"><div><dt>Pelanggan</dt><dd>{{ $order->pelanggan?->display_name ?? '-' }}</dd><dd>{{ $order->pelanggan?->no_hp ?? '-' }}</dd></div><div><dt>Kendaraan</dt><dd>{{ $order->kendaraan?->merk }} {{ $order->kendaraan?->model }}</dd><dd>{{ $order->kendaraan?->no_polisi ?? '-' }}</dd></div><div><dt>Jenis & Jadwal</dt><dd>{{ $display::kind($order->jenis_servis) }}</dd><dd>{{ $display::date($order->tanggal_servis) }}</dd></div><div><dt>Total & Pembayaran</dt><dd>{{ $display::money($order->total_biaya) }}</dd><dd>{{ $display::payment($order->status_pembayaran) }}</dd></div></dl>
@if($order->jenis_servis === 'panggilan')<p class="orders-text"><x-dashboard-icon name="map-pin" /> {{ $order->alamat_lokasi ?: 'Alamat belum tersedia' }}</p>@endif
<footer><span>{{ $order->status_servis === 'diterima' ? 'Menunggu penugasan mekanik' : $display::status($order->status_servis) }}</span><a class="d-button" href="{{ route('dashboard.admin.orders.show', $order->id_servis) }}">Lihat Detail<x-dashboard-icon name="arrow-right" /></a></footer></article>
@empty<section class="d-panel d-empty"><h2>Tidak ada pesanan</h2><p>Coba status atau kata pencarian lain.</p></section>@endforelse
</div>
<nav class="orders-pagination" aria-label="Halaman pesanan">@if($orders->previousPageUrl())<a class="d-button" href="{{ $orders->previousPageUrl() }}">Sebelumnya</a>@endif<span>Halaman {{ $orders->currentPage() }} dari {{ $orders->lastPage() }}</span>@if($orders->nextPageUrl())<a class="d-button" href="{{ $orders->nextPageUrl() }}">Berikutnya</a>@endif</nav>
@endsection
