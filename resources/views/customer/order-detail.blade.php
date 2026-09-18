@extends('layouts.customer')
@section('title', 'Detail Pesanan')
@section('content')

<link rel="stylesheet" href="{{ asset('css/customer-orders.css') }}?v={{ filemtime(public_path('css/customer-orders.css')) }}">
<a class="orders-back" href="{{ route('dashboard.pelanggan.section', 'pesanan') }}">Kembali ke Pesanan Saya</a>
<section class="d-panel orders-card orders-intro">
    <header><div><p>Detail Pesanan</p><h1>{{ $order->kode_servis }}</h1></div><span class="orders-badge" data-status="{{ $order->status_servis }}">{{ \App\Support\OrderDisplay::status($order->status_servis) }}</span></header>
    @if(session('success'))<p class="orders-feedback" role="status">{{ session('success') }}</p>@endif
    @error('cancel')<p class="orders-error" role="alert">{{ $message }}</p>@enderror
    <dl class="orders-facts"><div><dt>Dibuat</dt><dd>{{ \App\Support\OrderDisplay::date($order->created_at) }}</dd></div><div><dt>Jadwal Servis</dt><dd>{{ \App\Support\OrderDisplay::date($order->tanggal_servis) }}</dd></div><div><dt>Jenis Servis</dt><dd>{{ \App\Support\OrderDisplay::kind($order->jenis_servis) }}</dd></div><div><dt>Status Pembayaran</dt><dd>{{ \App\Support\OrderDisplay::payment($order->status_pembayaran) }}</dd></div></dl>
</section>
<section class="d-panel orders-section"><h2>Hasil Pemeriksaan</h2><p class="orders-text">{{ $order->hasil_pemeriksaan ?: '-' }}</p><h2>Catatan Mekanik</h2><p class="orders-text">{{ $order->catatan_mekanik ?: '-' }}</p></section>
<div class="orders-detail-grid">
<div>
<section class="d-panel orders-section"><h2><x-dashboard-icon name="car-front" />Kendaraan</h2>
@if($vehicle = $order->kendaraan)
<div class="orders-vehicle"><x-vehicle-brand-logo :brand="$vehicle->merk" :vehicle-type="$vehicle->jenis_kendaraan" :size="40" /><div><h3>{{ $vehicle->merk }} {{ $vehicle->model }}</h3><p>{{ $vehicle->no_polisi }}</p><p>{{ $vehicle->tahun ?: '-' }} · {{ $vehicle->warna ?: '-' }}</p><p><x-vehicle-icon :type="$vehicle->jenis_kendaraan" :size="20" /> {{ ucfirst($vehicle->jenis_kendaraan) }}</p></div></div>
@else<p>Kendaraan tidak tersedia.</p>@endif
</section>
<section class="d-panel orders-section"><h2><x-dashboard-icon name="wrench" />Layanan & Sparepart</h2>
@forelse($order->detailServis as $detail)
<article class="orders-line"><h3>{{ $detail->nama_sparepart_snapshot ?? $detail->layanan?->nama_layanan ?? $detail->sparepart?->nama_sparepart ?? $detail->keterangan ?? 'Detail Servis' }}</h3>@if($detail->layanan && $detail->sparepart)<p>{{ $detail->sparepart->nama_sparepart }}</p>@endif<p>{{ $detail->keterangan ?: '-' }}</p><div class="orders-cost"><span>{{ $detail->jumlah }} × {{ \App\Support\OrderDisplay::money($detail->harga_satuan) }}</span><strong>{{ \App\Support\OrderDisplay::money($detail->subtotal) }}</strong></div></article>
@empty<p>Belum ada rincian layanan.</p>@endforelse
<div class="orders-cost"><span>Subtotal Layanan/Sparepart</span><strong>{{ \App\Support\OrderDisplay::money($order->detailServis->sum('subtotal')) }}</strong></div><div class="orders-cost"><span>Biaya Panggilan</span><strong>{{ \App\Support\OrderDisplay::money($order->biaya_panggilan) }}</strong></div><div class="orders-cost orders-total"><span>Total</span><strong>{{ \App\Support\OrderDisplay::money($order->total_biaya) }}</strong></div>
</section>
<section class="d-panel orders-section"><h2><x-dashboard-icon name="clipboard-list" />Keluhan Kendaraan</h2><p class="orders-text">{{ $order->keluhan ?: '-' }}</p></section>
<section class="d-panel orders-section"><h2><x-dashboard-icon name="map-pin" />Lokasi Servis</h2><p class="orders-text">{{ $order->jenis_servis === 'bengkel' ? 'Servisa Workshop' : ($order->alamat_lokasi ?: '-') }}</p>
@if($order->jenis_servis === 'panggilan')
<p>Jarak: {{ $order->jarak_km !== null ? number_format($order->jarak_km, 2, ',', '.').' km' : 'Belum tersedia untuk pesanan lama' }}</p>
<p>Biaya Panggilan: {{ \App\Support\OrderDisplay::money($order->biaya_panggilan) }}</p>
@if($order->latitude !== null && $order->longitude !== null)
<link rel="stylesheet" href="{{ asset('css/location-map.css') }}">
<div class="location-readonly" data-location-readonly data-latitude="{{ $order->latitude }}" data-longitude="{{ $order->longitude }}" data-tile-url="{{ config('servisa.map_tile_url') }}"><div class="location-map" data-map role="region" aria-label="Peta lokasi pesanan"></div><p data-map-message role="status"></p></div>
@vite('resources/js/location-map.js')
@endif
@endif
</section>
<section class="d-panel orders-section"><h2><x-dashboard-icon name="user-cog" />Mekanik</h2>
@forelse($order->penugasanMekanik as $assignment)<article class="orders-line"><h3>{{ $assignment->mekanik?->display_name ?? 'Mekanik tidak tersedia' }}</h3><p>Ditugaskan: {{ \App\Support\OrderDisplay::date($assignment->tanggal_ditugaskan) }}</p><p>Status: {{ ['ditugaskan' => 'Ditugaskan', 'diterima' => 'Diterima', 'selesai' => 'Selesai'][$assignment->status] ?? 'Status Belum Tersedia' }}</p></article>@empty<p>Belum Ada Mekanik Ditugaskan</p>@endforelse
</section>
</div>
<div>
<section class="d-panel orders-section"><h2><x-dashboard-icon name="history" />Riwayat Status</h2><ol class="orders-timeline">
@forelse($order->riwayatStatus as $event)<li><span class="orders-event-icon"><x-dashboard-icon :name="$event->status === 'dibatalkan' ? 'x' : 'circle-check'" /></span><div><h3>{{ \App\Support\OrderDisplay::status($event->status) }}</h3><p class="orders-text">{{ $event->catatan ?: '-' }}</p><time datetime="{{ $event->waktu?->toIso8601String() }}">{{ \App\Support\OrderDisplay::date($event->waktu) }}</time></div></li>@empty<li>Belum ada riwayat status.</li>@endforelse
</ol></section>
<section class="d-panel orders-section"><h2><x-dashboard-icon name="credit-card" />Pembayaran</h2>
@if($payment = $order->pembayaran)
<dl class="orders-payment"><div><dt>Metode</dt><dd>{{ ['cash' => 'Tunai', 'qris' => 'QRIS', 'e_wallet' => 'Dompet Digital', 'midtrans' => 'Midtrans Sandbox'][$payment->metode] ?? 'Tidak tersedia' }}</dd></div><div><dt>Kanal</dt><dd>{{ ['cash' => 'Tunai', 'qris' => 'QRIS', 'gopay' => 'GoPay', 'dana' => 'DANA', 'ovo' => 'OVO', 'shopeepay' => 'ShopeePay'][$payment->payment_channel] ?? $payment->payment_channel ?? '-' }}</dd></div><div><dt>Jumlah</dt><dd>{{ \App\Support\OrderDisplay::money($payment->jumlah) }}</dd></div><div><dt>Status</dt><dd>{{ \App\Support\OrderDisplay::payment($payment->status) }}</dd></div><div><dt>Tanggal Bayar</dt><dd>{{ \App\Support\OrderDisplay::date($payment->tanggal_bayar) }}</dd></div></dl>
@else<p>Belum Ada Pembayaran</p>@endif
@if(\App\Services\CustomerPaymentService::eligible($order))<a class="d-button" href="{{ route('dashboard.pelanggan.payments.show', $order->id_servis) }}">Bayar Sekarang</a>@endif
@if($order->status_pembayaran === 'sudah_dibayar' && $order->pembayaran?->invoiceAvailable())<a class="d-button" href="{{ route('dashboard.pelanggan.payments.invoice', $order->id_servis) }}">Lihat Invoice</a>@endif
</section>
@if($order->status_servis === 'menunggu')
<section class="d-panel orders-section"><h2>Kelola Pesanan</h2><p>Pesanan dapat dibatalkan selama masih menunggu konfirmasi.</p><button class="orders-cancel-button" type="button" data-cancel-open aria-haspopup="dialog" aria-controls="cancel-order-modal">Batalkan Pesanan</button></section>
@endif
</div>
</div>
@if($order->status_servis === 'menunggu')
<dialog id="cancel-order-modal" class="orders-dialog" aria-labelledby="cancel-order-title" aria-describedby="cancel-order-description"><h2 id="cancel-order-title">Batalkan pesanan ini?</h2><p id="cancel-order-description">Tindakan ini tidak dapat dibatalkan.</p><form method="POST" action="{{ route('dashboard.pelanggan.orders.cancel', $order->id_servis) }}" data-cancel-form>@csrf<div class="orders-dialog-actions"><button class="d-button" type="button" data-cancel-close autofocus>Kembali</button><button class="orders-cancel-button" type="submit">Ya, Batalkan</button></div></form></dialog>
<script type="module" src="{{ asset('js/customer-orders.js') }}?v={{ filemtime(public_path('js/customer-orders.js')) }}"></script>
@endif
@include('customer.partials.sparepart-summary')
@endsection
