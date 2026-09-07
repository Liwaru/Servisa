@extends('layouts.customer')
@section('title', $sectionTitle)
@section('content')
<section class="d-panel d-placeholder">
    <span class="d-stat-icon"><x-dashboard-icon :name="$activePage === 'profil' ? 'user' : 'clipboard-list'" /></span>
    <h1>{{ $sectionTitle }}</h1>
    @if($activePage === 'profil')
        <p>{{ $displayName }} · Pelanggan</p><p>Username: {{ auth()->user()->username }}</p>
        <p>Pengubahan profil belum tersedia.</p>
    @elseif($activePage === 'pencarian')
        <p>Hasil katalog contoh untuk “{{ $query }}”. Pencarian status pesanan belum tersedia.</p>
        <div class="d-search-results">@forelse($searchResults as $service)<a class="d-service" href="{{ route('dashboard.pelanggan.section', ['section' => 'pesan-servis', 'layanan' => $service['slug']]) }}"><x-dashboard-icon :name="$service['icon']" />{{ $service['name'] }}</a>@empty<p>Tidak ada layanan yang cocok. <a href="https://wa.me/6282388486205">Hubungi bantuan Servisa</a>.</p>@endforelse</div>
    @else
        <p>Fitur {{ strtolower($sectionTitle) }} sedang disiapkan.</p><p>Halaman ini belum memproses pesanan, perubahan kendaraan, atau pembayaran. Data di dashboard masih berupa contoh.</p>
    @endif
    <a class="d-button" href="{{ route('dashboard') }}">Kembali ke Beranda</a>
</section>
@endsection
