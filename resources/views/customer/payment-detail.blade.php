@extends('layouts.customer')
@section('title', 'Detail Pembayaran')
@section('content')
<div class="account-page"><a href="{{ route('dashboard.pelanggan.section', 'pembayaran') }}">Kembali ke Pembayaran</a><header class="account-heading"><h1>Detail Pembayaran</h1><p>{{ $order->kode_servis }} &middot; {{ $order->kendaraan?->merk }} {{ $order->kendaraan?->model }} &middot; {{ $order->kendaraan?->no_polisi }}</p></header>
@if(session('success'))<p class="account-feedback" role="status">{{ session('success') }}</p>@endif
@if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<section class="d-panel account-card"><h2>Rincian Tagihan</h2>@include('customer.partials.payment-lines')
<p>Status pembayaran: {{ \App\Support\OrderDisplay::payment($order->status_pembayaran) }}</p>
@if($payment = $order->pembayaran)<p>Metode: {{ strtoupper($payment->metode) }} &middot; Channel: {{ strtoupper($payment->payment_channel ?: '-') }}</p><p>Status: {{ \App\Support\OrderDisplay::payment($payment->status) }}</p><p>Tanggal Bayar: {{ $payment->tanggal_bayar ? \App\Support\OrderDisplay::date($payment->tanggal_bayar) : '-' }}</p>@endif
@if($payment?->invoiceAvailable() && $order->status_pembayaran === 'sudah_dibayar')<a class="d-button" href="{{ route('dashboard.pelanggan.payments.invoice', $order->id_servis) }}">Lihat Invoice</a>
@elseif($payment?->status === 'menunggu' && $payment->metode === 'cash')<p role="status">Pembayaran tunai menunggu konfirmasi admin/mekanik. Status tetap belum dibayar.</p>
@elseif(\App\Services\CustomerPaymentService::eligible($order))
<section class="account-payment-form"><h2>Pembayaran <span class="orders-badge">Sandbox</span></h2><p>Pembayaran diproses melalui Midtrans Sandbox untuk kebutuhan pengembangan.</p><p>Pilih QRIS, e-wallet, atau metode yang tersedia pada layar Midtrans.</p>
@if(!app(\App\Services\MidtransGateway::class)->ready())<p role="status">Midtrans Sandbox belum dikonfigurasi. Hubungi pengelola untuk mengaktifkan pembayaran elektronik.</p>@endif
<form method="POST" action="{{ route('dashboard.pelanggan.payments.snap', $order->id_servis) }}" data-midtrans-form data-detail-url="{{ route('dashboard.pelanggan.payments.show', $order->id_servis) }}">@csrf<button class="d-button" type="submit" @disabled(!app(\App\Services\MidtransGateway::class)->ready())>Bayar dengan Midtrans</button><p data-midtrans-message role="status" aria-live="polite"></p></form>
@if(!$payment || !$payment->attempts->contains(fn ($attempt) => $attempt->status !== 'gagal'))<form method="POST" action="{{ route('dashboard.pelanggan.payments.pay', $order->id_servis) }}">@csrf<input type="hidden" name="channel" value="cash"><input type="hidden" name="confirmation" value="1"><p>Cash menunggu konfirmasi admin/petugas.</p><button class="d-button" type="submit">Pilih Pembayaran Tunai</button></form>@endif
</section>
@else<p>{{ $order->status_servis === 'dibatalkan' ? 'Pesanan dibatalkan; tidak dapat dibayar.' : 'Menunggu penyelesaian servis.' }}</p>@endif</section>
@if($payment?->midtrans_order_id)<section class="d-panel account-card"><h2>Status Gateway</h2><p>Order ID: {{ $payment->midtrans_order_id }}</p><p>Status Midtrans: {{ $payment->midtrans_transaction_status ?: 'Menunggu pemilihan metode' }}</p><form method="POST" action="{{ route('dashboard.pelanggan.payments.refresh', $order->id_servis) }}">@csrf<button class="d-button" type="submit">Cek Status Pembayaran</button></form><p>Status akhir selalu diverifikasi oleh server.</p></section>@endif
@if($payment?->attempts->isNotEmpty())<section class="d-panel account-card"><h2>Riwayat Percobaan Pembayaran</h2>@foreach($payment->attempts as $attempt)<article class="orders-line"><p>{{ $attempt->midtrans_order_id }}</p><p>Midtrans / {{ $attempt->payment_type ?: 'Belum dipilih' }} &middot; {{ \App\Support\OrderDisplay::money($attempt->jumlah) }}</p><p>{{ \App\Support\OrderDisplay::payment($attempt->status) }}</p><p>Dibuat: {{ \App\Support\OrderDisplay::date($attempt->created_at) }}</p><p>Dibayar: {{ \App\Support\OrderDisplay::date($attempt->paid_at) }}</p></article>@endforeach</section>@endif
</div>
@if(app(\App\Services\MidtransGateway::class)->ready())<script src="https://app.sandbox.midtrans.com/snap/snap.js" data-client-key="{{ config('midtrans.client_key') }}"></script>@endif
<script type="module" src="{{ asset('js/midtrans-payment.js') }}"></script>
@endsection
