<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <x-favicon />
    <title>@yield('title', 'Workspace Mekanik') | Servisa</title>
    <link rel="stylesheet" href="{{ asset('css/customer-dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/customer-orders.css') }}">
    <link rel="stylesheet" href="{{ asset('css/mechanic-workspace.css') }}?v={{ filemtime(public_path('css/mechanic-workspace.css')) }}">
</head>
<body class="customer-dashboard mechanic-workspace">
<x-servisa-loader overlay preload text="Memuat Servisa..." />
<a class="d-skip" href="#mechanic-content">Langsung ke tugas</a>
<aside class="m-sidebar" aria-label="Navigasi mekanik">
    <a class="d-brand" href="{{ route('dashboard.mekanik') }}"><img src="{{ asset('images/logo-servisa.png') }}" width="44" height="44" alt=""><span><strong>SERVISA</strong><small>Workspace Mekanik</small></span></a>
    <nav><a href="{{ route('dashboard.mekanik') }}"><x-dashboard-icon name="house" />Ringkasan</a><a href="{{ route('dashboard.mekanik.tasks.index') }}"><x-dashboard-icon name="clipboard-list" />Tugas Saya</a><a href="{{ route('dashboard.mekanik.tasks.index', ['filter' => 'selesai']) }}"><x-dashboard-icon name="circle-check" />Pekerjaan Selesai</a></nav>
    <div class="m-identity"><span class="d-avatar">{{ mb_strtoupper(mb_substr(auth()->user()->display_name, 0, 1)) }}</span><div><strong>{{ auth()->user()->display_name }}</strong><small>Mekanik</small></div></div>
    <form method="POST" action="{{ route('logout') }}">@csrf<button class="d-button" type="submit"><x-dashboard-icon name="log-out" />Keluar</button></form>
</aside>
<main id="mechanic-content" class="m-main" tabindex="-1">
    @if(session('success'))<p class="orders-feedback" role="status">{{ session('success') }}</p>@endif
    @if($errors->any())<div class="m-error" role="alert"><strong>Tindakan belum berhasil</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if(auth()->user()->data_origin !== 'operational')<p class="d-panel" role="status">Data demonstrasi atau asal belum diverifikasi. Aktivitas pada akun ini belum dihitung sebagai statistik operasional.</p>@endif
@yield('content')
</main>
</body></html>
