@extends('layouts.admin')
@section('title','Pembayaran Tunai Menunggu')
@section('content')
<header class="admin-heading"><h1>Pembayaran Tunai Menunggu</h1><p>Konfirmasi hanya setelah uang tunai diterima dan jumlah sesuai tagihan final.</p></header>
@forelse($payments as $payment)
@php($order=$payment->servis)
<article class="d-panel orders-section"><h2>{{ $order->kode_servis }}</h2><p>{{ $order->pelanggan->display_name }} &middot; {{ $order->kendaraan->merk }} {{ $order->kendaraan->model }} / {{ $order->kendaraan->no_polisi }}</p><p>Mekanik: {{ $order->penugasanMekanik->sortByDesc('id_penugasan')->first()?->mekanik?->display_name ?? 'Belum ditugaskan' }}</p><p>Diajukan: {{ \App\Support\OrderDisplay::date($payment->created_at) }} &middot; Menunggu</p><strong>{{ \App\Support\OrderDisplay::money($payment->jumlah) }}</strong><p><a class="d-button" href="{{ route('dashboard.admin.orders.show',$order->id_servis) }}">Detail Servis</a></p>
@if($order->status_servis === 'selesai_servis' && $order->status_pembayaran === 'belum_dibayar')<form method="POST" action="{{ route('dashboard.admin.cash.confirm',$payment->id_pembayaran) }}">@csrf<button class="d-button" type="submit">Konfirmasi Pembayaran</button></form>@else<p>Belum dapat dikonfirmasi pada status servis ini.</p>@endif</article>
@empty<section class="d-panel orders-section"><p>Tidak ada pembayaran tunai menunggu.</p></section>@endforelse
<nav aria-label="Halaman pembayaran">@if($payments->previousPageUrl())<a href="{{ $payments->previousPageUrl() }}">Sebelumnya</a>@endif Halaman {{ $payments->currentPage() }} dari {{ $payments->lastPage() }} @if($payments->nextPageUrl())<a href="{{ $payments->nextPageUrl() }}">Berikutnya</a>@endif</nav>
@endsection
