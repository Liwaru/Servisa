@extends('layouts.mechanic')
@section('title', 'Detail Tugas')
@section('content')
<a class="orders-back" href="{{ route('dashboard.mekanik.tasks.index') }}">Kembali ke Tugas Saya</a>
<header class="m-heading"><p>DETAIL TUGAS</p><h1>{{ $order->kode_servis }}</h1><span>{{ \App\Support\OrderDisplay::kind($order->jenis_servis) }}</span><p><span class="orders-badge" data-status="{{ $order->status_servis }}">{{ \App\Support\OrderDisplay::status($order->status_servis) }}</span> Penugasan: {{ ucfirst($task->status) }}</p></header>
<div class="m-detail-grid"><div>
<section class="d-panel m-card"><h2><x-dashboard-icon name="car-front" />Kendaraan & Pelanggan</h2>
<div class="m-vehicle">@if($order->kendaraan)<x-vehicle-brand-logo :brand="$order->kendaraan->merk" :vehicle-type="$order->kendaraan->jenis_kendaraan" :size="48" />@endif<div><h3>{{ $order->kendaraan?->merk }} {{ $order->kendaraan?->model }}</h3><p>{{ $order->kendaraan?->no_polisi ?? '-' }}</p><p>{{ $order->kendaraan?->tahun ?: '-' }} &middot; {{ $order->kendaraan?->warna ?: '-' }}</p></div></div>
<dl class="m-facts"><div><dt>Pelanggan</dt><dd>{{ $order->pelanggan?->display_name ?? '-' }}</dd></div><div><dt>No HP</dt><dd>{{ $order->pelanggan?->no_hp ?? '-' }}</dd></div><div><dt>Jadwal</dt><dd>{{ \App\Support\OrderDisplay::date($order->tanggal_servis) }}</dd></div></dl>
@if($phone = preg_replace('/[^0-9+]/', '', $order->pelanggan?->no_hp ?? ''))<a class="d-button" href="tel:{{ $phone }}"><x-dashboard-icon name="phone" />Hubungi Pelanggan</a>@endif
<h3>Keluhan Kendaraan</h3><p class="m-text">{{ $order->keluhan ?: '-' }}</p></section>
<section class="d-panel m-card"><h2><x-dashboard-icon name="wrench" />Layanan & Sparepart</h2>
@forelse($order->detailServis as $detail)<article class="orders-line"><h3>{{ $detail->nama_sparepart_snapshot ?? $detail->layanan?->nama_layanan ?? $detail->sparepart?->nama_sparepart ?? $detail->keterangan ?? 'Detail Servis' }}</h3>@if($detail->layanan && $detail->sparepart)<p>{{ $detail->sparepart->nama_sparepart }}</p>@endif<p>{{ $detail->keterangan ?: '-' }}</p><div class="orders-cost"><span>{{ $detail->jumlah }} &times; {{ \App\Support\OrderDisplay::money($detail->harga_satuan) }}</span><strong>{{ \App\Support\OrderDisplay::money($detail->subtotal) }}</strong></div></article>@empty<p>Belum ada rincian layanan.</p>@endforelse
<div class="orders-cost"><span>Biaya Panggilan</span><strong>{{ \App\Support\OrderDisplay::money($order->biaya_panggilan) }}</strong></div><div class="orders-cost orders-total"><span>Total</span><strong>{{ \App\Support\OrderDisplay::money($order->total_biaya) }}</strong></div><p>Pembayaran: {{ \App\Support\OrderDisplay::payment($order->status_pembayaran) }}</p></section>
@include('mechanic.spareparts')
<section class="d-panel m-card"><h2><x-dashboard-icon name="map-pin" />Lokasi Servis</h2>
@if($order->jenis_servis === 'panggilan')
<p class="m-text">{{ $order->alamat_lokasi ?: '-' }}</p><p>Jarak: {{ $order->jarak_km !== null ? number_format($order->jarak_km, 2, ',', '.').' km' : '-' }}</p><p>Biaya Panggilan: {{ \App\Support\OrderDisplay::money($order->biaya_panggilan) }}</p>
@if($order->latitude !== null && $order->longitude !== null)
<link rel="stylesheet" href="{{ asset('css/location-map.css') }}">
<div class="location-readonly" data-location-readonly data-latitude="{{ $order->latitude }}" data-longitude="{{ $order->longitude }}" data-tile-url="{{ config('servisa.map_tile_url') }}"><div class="location-map" data-map role="region" aria-label="Peta lokasi tugas"></div><p data-map-message role="status"></p></div>
@vite('resources/js/location-map.js')
<a class="d-button" href="https://www.google.com/maps/dir/?api=1&amp;destination={{ $order->latitude }},{{ $order->longitude }}" target="_blank" rel="noopener noreferrer">Buka di Maps<x-dashboard-icon name="arrow-right" /></a>
@endif
@else<p>Servisa Workshop</p>@endif</section>
</div><div>
<section class="d-panel m-card m-action-card"><h2><x-dashboard-icon name="clipboard-check" />Pekerjaan Anda</h2>
@if($task->status === 'ditugaskan' && $order->status_servis === 'mekanik_ditugaskan')
<p>Terima tugas untuk mulai menangani kendaraan ini.</p><form method="POST" action="{{ route('dashboard.mekanik.tasks.accept', $task->id_penugasan) }}">@csrf<button class="d-button" type="submit">Terima Tugas</button></form>
@elseif($next)
<form method="POST" action="{{ route('dashboard.mekanik.tasks.update', $task->id_penugasan) }}" class="m-work-form">@csrf @method('PATCH')<input type="hidden" name="expected_status" value="{{ $order->status_servis }}">
@if(in_array($order->status_servis, ['pemeriksaan', 'dalam_perbaikan']))
@php($fieldValue = fn ($key) => is_scalar(old($key, $order->{$key})) ? old($key, $order->{$key}) : '')
<label>Hasil Pemeriksaan<textarea name="hasil_pemeriksaan" rows="5" maxlength="5000" aria-describedby="inspection-help">{{ $fieldValue('hasil_pemeriksaan') }}</textarea></label><small id="inspection-help">Wajib diisi sebelum mulai servis.</small>
<label>Catatan Mekanik<textarea name="catatan_mekanik" rows="5" maxlength="5000" aria-describedby="notes-help">{{ $fieldValue('catatan_mekanik') }}</textarea></label><small id="notes-help">Tuliskan tindakan, rekomendasi, dan kondisi kendaraan. Wajib sebelum menyelesaikan servis.</small>
<button class="d-button m-secondary" name="target" value="catatan" type="submit">{{ $order->status_servis === 'pemeriksaan' ? 'Simpan Pemeriksaan' : 'Simpan Catatan' }}</button>
@endif
<button class="d-button" name="target" value="{{ $next }}" type="submit">{{ \App\Services\MechanicTaskService::ACTIONS[$next][0] }}</button></form>
@else<p>{{ $order->status_servis === 'selesai_servis' ? 'Pekerjaan mekanik selesai. Pembayaran dan penutupan transaksi ditangani melalui alur terpisah.' : 'Tugas ini hanya dapat dilihat.' }}</p>@endif
@unless($next && in_array($order->status_servis, ['pemeriksaan', 'dalam_perbaikan']))<h3>Hasil Pemeriksaan</h3><p class="m-text">{{ $order->hasil_pemeriksaan ?: '-' }}</p><h3>Catatan Mekanik</h3><p class="m-text">{{ $order->catatan_mekanik ?: '-' }}</p>@endunless
@if($task->tanggal_selesai)<p>Pekerjaan selesai: {{ \App\Support\OrderDisplay::date($task->tanggal_selesai) }}</p>@endif</section>
<section class="d-panel m-card"><h2><x-dashboard-icon name="history" />Timeline Servis</h2><ol class="orders-timeline">@forelse($order->riwayatStatus as $event)<li><span class="orders-event-icon"><x-dashboard-icon name="circle-check" /></span><div><h3>{{ \App\Support\OrderDisplay::status($event->status) }}</h3><p class="m-text">{{ $event->catatan ?: '-' }}</p><p>{{ $event->user?->display_name ?? 'Sistem' }}</p><time datetime="{{ $event->waktu?->toIso8601String() }}">{{ \App\Support\OrderDisplay::date($event->waktu) }}</time></div></li>@empty<li>Belum ada riwayat status.</li>@endforelse</ol></section>
</div></div>
@endsection
