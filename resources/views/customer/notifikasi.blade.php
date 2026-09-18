@extends('layouts.customer')
@section('title', 'Notifikasi')
@section('content')
<div class="account-page"><header class="account-heading"><h1>Notifikasi</h1><p>Pantau pembaruan terbaru pesanan Servisa Anda.</p></header>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
<form method="POST" action="{{ route('dashboard.pelanggan.notifications.readAll') }}">@csrf<button class="d-button" type="submit" @disabled(!$unreadCount)>Tandai Semua Dibaca</button></form>
<section class="d-panel account-notification-list">@forelse($items as $item)@include('customer.partials.notification')@empty<div class="account-card"><h2>Belum Ada Notifikasi</h2><p>Perkembangan servis Anda akan tampil di sini.</p></div>@endforelse</section>{{ $items->links() }}</div>
@endsection
