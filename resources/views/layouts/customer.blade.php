<!DOCTYPE html>
<html lang="id">
<head>
    <x-favicon />
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#071e38">
    @if($activePage === 'beranda')
    <link rel="preload" as="image" href="{{ asset('images/dashboard-hero-banner.png') }}" data-servisa-critical onload="this.dataset.ready='true'" onerror="this.dataset.ready='true'">
    @endif
    <title>@yield('title', 'Dashboard Pelanggan') | Servisa</title>
    <link rel="stylesheet" href="{{ asset('css/customer-dashboard.css') }}?v={{ filemtime(public_path('css/customer-dashboard.css')) }}">
    <script defer src="{{ asset('js/customer-dashboard.js') }}?v={{ filemtime(public_path('js/customer-dashboard.js')) }}"></script>
<link rel="stylesheet" href="{{ asset('css/customer-account.css') }}?v={{ filemtime(public_path('css/customer-account.css')) }}">
</head>
<body class="customer-dashboard">
<x-servisa-loader overlay preload text="Memuat Servisa..." />
<a href="#dashboard-content" class="d-skip">Langsung ke konten</a>
<div class="d-shell">
    <button class="d-scrim" aria-label="Tutup navigasi" tabindex="-1" hidden></button>
    <aside class="d-sidebar" id="customer-navigation" aria-label="Navigasi pelanggan">
        <a class="d-brand" href="{{ route('dashboard') }}"><img src="{{ asset('images/logo-servisa.png') }}" alt="" width="46" height="46"><span><strong>SERVISA</strong><small>Servis Lebih Dekat</small></span></a>
        <button class="d-drawer-close d-icon-button" aria-label="Tutup navigasi"><x-dashboard-icon name="x" /></button>
        <nav aria-label="Menu utama">
            @foreach ($navigation as [$key, $icon, $label])
                <a class="d-nav-item {{ $activePage === $key ? 'is-active' : '' }}" href="{{ $key === 'beranda' ? route('dashboard') : route('dashboard.pelanggan.section', $key) }}" @if($activePage === $key) aria-current="page" @endif>
                    <x-dashboard-icon :name="$icon" /><span>{{ $label }}</span>
                    @if ($key === 'notifikasi' && $unreadCount > 0)<span class="d-count" aria-label="{{ $unreadCount }} notifikasi belum dibaca">{{ $unreadCount }}</span>@endif
                </a>
            @endforeach
        </nav>
        <div class="d-sidebar-bottom">
            <div class="d-help"><x-dashboard-icon name="headphones" /><h2>Butuh Bantuan?</h2><p>Hubungi tim kami untuk<br>informasi layanan</p><a href="https://wa.me/6282388486205" target="_blank" rel="noopener noreferrer">Hubungi Kami <x-dashboard-icon name="arrow-right" /></a></div>
            <p class="d-copyright">© {{ date('Y') }} Servisa<br>All rights reserved.</p>
        </div>
    </aside>
    <div class="d-main">
        <header class="d-topbar">
            <button class="d-menu-button d-icon-button" aria-label="Buka navigasi" aria-controls="customer-navigation" aria-expanded="false"><x-dashboard-icon name="menu" /></button>
            <form class="d-search" method="GET" action="{{ route('dashboard.pelanggan.section', 'pencarian') }}" role="search">
                <button type="submit" aria-label="Cari"><x-dashboard-icon name="search" /></button><input type="search" name="q" maxlength="100" aria-label="Cari layanan, status pesanan, atau bantuan" placeholder="Cari layanan, status pesanan, atau bantuan..." value="{{ $query ?? '' }}">
            </form>
            <div class="d-account-actions">
                <details class="account-bell"><summary class="d-bell d-icon-button" aria-label="Notifikasi: {{ $unreadCount }} belum dibaca"><x-dashboard-icon name="bell" />@if($unreadCount)<span class="account-bell-count">{{ $unreadCount }}</span>@endif</summary><div class="account-bell-menu">@forelse($bellNotifications as $item)@include('customer.partials.notification')@empty<p class="account-card">Belum Ada Notifikasi</p>@endforelse<a href="{{ route('dashboard.pelanggan.section', 'notifikasi') }}">Lihat Semua Notifikasi</a></div></details>
                <details class="d-profile">
                    <summary><span class="d-avatar">{{ $initials }}</span><span class="d-profile-name"><strong>{{ $displayName }}</strong><small>Pelanggan</small></span><x-dashboard-icon name="chevron-down" /></summary>
                    <div class="d-profile-menu"><a href="{{ route('dashboard.pelanggan.section', 'profil') }}"><x-dashboard-icon name="user" />Profil saya</a><form method="POST" action="{{ route('logout') }}" data-servisa-loader-text="Keluar dari akun...">@csrf<button type="submit"><x-dashboard-icon name="log-out" />Keluar</button></form></div>
                </details>
            </div>
        </header>
        <main id="dashboard-content" tabindex="-1">@if(auth()->user()->data_origin !== 'operational')<p class="d-panel" role="status">Data demonstrasi atau asal belum diverifikasi. Aktivitas pada akun ini belum dihitung sebagai statistik operasional.</p>@endif
@yield('content')</main>
    </div>
</div>
</body>
</html>
