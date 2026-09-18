@extends('layouts.customer')
@section('title', 'Pembayaran')
@section('content')
<div class="account-page"><header class="account-heading"><h1>Pembayaran</h1><p>Kelola tagihan dan riwayat pembayaran servis Anda.</p></header>
<h2>Tagihan Aktif</h2><div class="account-grid">@forelse($bills as $order)@include('customer.partials.account-order')@empty<div class="d-panel account-card"><h3>Tidak Ada Tagihan Aktif</h3><p>Tagihan servis yang siap dibayar akan muncul di sini.</p></div>@endforelse</div>{{ $bills->links() }}
<h2>Riwayat Pembayaran</h2><div class="account-grid">@forelse($payments as $order)<div>@include('customer.partials.account-order')<p>{{ strtoupper($order->pembayaran->payment_channel ?: $order->pembayaran->metode) }} &middot; {{ \App\Support\OrderDisplay::payment($order->pembayaran->status) }} &middot; {{ \App\Support\OrderDisplay::date($order->pembayaran->tanggal_bayar) }}</p>@if($order->pembayaran->midtrans_order_id)<p>Midtrans: {{ $order->pembayaran->midtrans_order_id }}</p><p>Dibuat: {{ \App\Support\OrderDisplay::date($order->pembayaran->created_at) }}</p>@endif</div>@empty<div class="d-panel account-card"><h3>Belum Ada Riwayat Pembayaran</h3></div>@endforelse</div>{{ $payments->links() }}</div>
@endsection
