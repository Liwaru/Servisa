<!DOCTYPE html>
<html lang="id">
<head>
    <x-favicon />
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Pesanan Admin') | Servisa</title>
    <link rel="stylesheet" href="{{ asset('css/customer-dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/customer-orders.css') }}">
    <link rel="stylesheet" href="{{ asset('css/admin-orders.css') }}?v={{ filemtime(public_path('css/admin-orders.css')) }}">
</head>
<body class="customer-dashboard admin-dashboard">
<x-servisa-loader overlay preload text="Memuat Servisa..." />
<a class="d-skip" href="#admin-content">Langsung ke pesanan</a>
<header class="admin-header"><a class="d-brand" href="{{ route('dashboard.admin') }}"><img src="{{ asset('images/logo-servisa.png') }}" width="44" height="44" alt=""><span><strong>SERVISA</strong><small>Admin &middot; Kelola Pesanan</small></span></a><div class="admin-account"><span>{{ auth()->user()->display_name }}</span><form method="POST" action="{{ route('logout') }}">@csrf<button class="d-button" type="submit">Keluar</button></form></div></header>
<main id="admin-content" class="admin-content" tabindex="-1">
<nav aria-label="Menu admin"><a class="d-button" href="{{ route('dashboard.admin') }}">Pesanan Servis</a> <a class="d-button" href="{{ route('dashboard.admin.cash.index') }}">Pembayaran Tunai Menunggu</a></nav>
@if(session('success'))<p class="orders-feedback" role="status">{{ session('success') }}</p>@endif
@if($errors->any())<div class="admin-errors" role="alert"><strong>Tindakan belum berhasil</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@if(auth()->user()->data_origin !== 'operational')<p class="d-panel" role="status">Data demonstrasi atau asal belum diverifikasi. Aktivitas pada akun ini belum dihitung sebagai statistik operasional.</p>@endif
@yield('content')
</main>
</body></html>
