@extends('layouts.customer')
@section('title', $sectionTitle)
@section('content')
<section class="d-panel d-placeholder">
    <span class="d-stat-icon"><x-dashboard-icon :name="$activePage === 'profil' ? 'user' : 'clipboard-list'" /></span>
    <h1>{{ $sectionTitle }}</h1>
    @if($activePage === 'profil')
        <p>{{ $displayName }} · Pelanggan</p><p>Username: {{ auth()->user()->username }}</p>
        <p>Nama lengkap: {{ auth()->user()->nama_lengkap ?: 'Belum diisi' }}</p>
        <p>No HP: {{ auth()->user()->no_hp }}</p>
        <p>Email: {{ auth()->user()->email ?: 'Belum diisi' }}</p>
        <p>Alamat: {{ auth()->user()->alamat ?: 'Belum diisi' }}</p>
        <p>Status akun: {{ ucfirst(auth()->user()->status_akun) }}</p>
        @php($photoUrl = auth()->user()->profile_photo_url)
        @if($photoUrl)
            <img src="{{ $photoUrl }}" alt="Foto profil {{ $displayName }}" width="64" height="64">
        @else
            <span class="d-avatar" aria-label="Avatar {{ $displayName }}">{{ $initials }}</span>
        @endif
        <p>Form pengubahan profil belum tersedia.</p>
    @elseif($activePage === 'pencarian')
        <p>Hasil katalog layanan untuk “{{ $query }}”. Pencarian status pesanan belum tersedia.</p>
        <div class="d-search-results">@forelse($searchResults as $service)<a class="d-service" href="{{ route('dashboard.pelanggan.section', ['section' => 'pesan-servis', 'layanan' => $service['slug']]) }}"><x-dashboard-icon :name="$service['icon']" />{{ $service['name'] }}</a>@empty<p>Tidak ada layanan yang cocok. <a href="https://wa.me/6282388486205">Hubungi bantuan Servisa</a>.</p>@endforelse</div>
    @else
        <p>Fitur {{ strtolower($sectionTitle) }} sedang disiapkan.</p><p>Halaman ini belum memproses pesanan, perubahan kendaraan, atau pembayaran.</p>
    @endif
    <a class="d-button" href="{{ route('dashboard') }}">Kembali ke Beranda</a>
</section>
@if($activePage === 'profil')
<link rel="stylesheet" href="{{ asset('css/location-map.css') }}">
<section class="d-panel location-profile"><h2><x-dashboard-icon name="map-pin" />Lokasi Utama</h2>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
<form method="POST" action="{{ route('dashboard.pelanggan.location.update') }}">@csrf @method('PATCH')
@include('customer.partials.location-picker', ['locationContext' => 'profile'])
</form></section>
@vite('resources/js/location-map.js')
@endif
@endsection
