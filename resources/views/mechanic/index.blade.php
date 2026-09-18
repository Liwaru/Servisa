@extends('layouts.mechanic')
@section('title', 'Tugas Mekanik')
@section('content')
<header class="m-heading"><p>WORKSPACE MEKANIK</p><h1>Siap untuk pekerjaan berikutnya?</h1><span>Pantau penugasan dan catat perkembangan servis Anda.</span></header>
<section class="m-stats" aria-label="Statistik pekerjaan">@foreach($stats as [$icon, $label, $value])<article class="d-panel"><span class="d-stat-icon"><x-dashboard-icon :name="$icon" /></span><div><h2>{{ $label }}</h2><strong>{{ $value }}</strong></div></article>@endforeach</section>
<section class="m-task-list"><header class="m-section-heading"><h2>Tugas Saya</h2><span>{{ $tasks->total() }} penugasan sesuai filter</span></header>
<form method="GET" class="m-filters"><label>Status tugas<select name="filter">@foreach(\App\Services\MechanicTaskService::FILTERS as $key => $label)<option value="{{ $key }}" @selected($filter === $key)>{{ $label }}</option>@endforeach</select></label><label>Cari tugas<input type="search" name="q" value="{{ $query }}" maxlength="100" placeholder="Kode, pelanggan, kendaraan, no polisi"></label><button class="d-button" type="submit"><x-dashboard-icon name="search" />Cari</button></form>
<div class="m-grid">@forelse($tasks as $task)@php($order = $task->servis)
<article class="d-panel m-task"><header><span class="m-code">{{ $order->kode_servis }}</span><span class="orders-badge" data-status="{{ $order->status_servis }}">{{ \App\Support\OrderDisplay::status($order->status_servis) }}</span></header>
<div class="m-vehicle">@if($order->kendaraan)<x-vehicle-brand-logo :brand="$order->kendaraan->merk" :vehicle-type="$order->kendaraan->jenis_kendaraan" :size="44" />@endif<div><h3>{{ $order->kendaraan?->merk }} {{ $order->kendaraan?->model }}</h3><p>{{ $order->kendaraan?->no_polisi ?? '-' }}</p></div></div>
<dl><div><dt>Pelanggan</dt><dd>{{ $order->pelanggan?->display_name ?? '-' }}</dd></div><div><dt>Jenis</dt><dd>{{ \App\Support\OrderDisplay::kind($order->jenis_servis) }}</dd></div><div><dt>Jadwal</dt><dd>{{ \App\Support\OrderDisplay::date($order->tanggal_servis) }}</dd></div><div><dt>Penugasan</dt><dd>{{ ucfirst($task->status) }}</dd></div></dl>
@if($order->jenis_servis === 'panggilan')<p class="m-address"><x-dashboard-icon name="map-pin" />{{ $order->alamat_lokasi ?: '-' }}</p>@endif
<a class="d-button" href="{{ route('dashboard.mekanik.tasks.show', $task->id_penugasan) }}">Lihat Detail<x-dashboard-icon name="arrow-right" /></a></article>
@empty<section class="d-panel m-empty"><x-dashboard-icon name="clipboard-list" /><h3>Tidak Ada Tugas</h3><p>Tugas servis yang diberikan admin akan muncul di sini.</p>@if($query || $filter !== 'semua')<a href="{{ route('dashboard.mekanik.tasks.index') }}">Lihat semua tugas</a>@endif</section>@endforelse</div>
<div class="m-pagination">{{ $tasks->links() }}</div></section>
@endsection
