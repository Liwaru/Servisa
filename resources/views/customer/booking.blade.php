@extends('layouts.customer')
@section('title', 'Pesan Servis')
@section('content')
<link rel="stylesheet" href="{{ asset('css/service-booking.css') }}">
<section class="d-panel booking-heading"><h1>Pesan Servis</h1><p>Pilih perawatan yang sesuai untuk kendaraan Anda.</p></section>
@if($bookingVehicles->isEmpty())
<section class="d-panel d-empty"><x-dashboard-icon name="car-front" /><h2>Belum Ada Kendaraan</h2><p>Tambahkan kendaraan terlebih dahulu sebelum memesan servis.</p><a class="d-button" href="{{ route('dashboard.pelanggan.section', 'kendaraan') }}#vehicle-form">Tambah Kendaraan</a></section>
@else
@php
    $value = fn ($key, $default = '') => is_scalar(old($key, $default)) ? old($key, $default) : '';
    $selectedVehicle = $value('id_kendaraan', $bookingVehicles->first()->id_kendaraan);
    $selectedServices = old('layanan', request()->has('layanan') ? [request()->query('layanan')] : []);
    $selectedServices = is_array($selectedServices) ? array_filter($selectedServices, 'is_scalar') : [];
@endphp
<form method="POST" action="{{ route('dashboard.pelanggan.booking.store') }}" class="booking-form" data-booking-form>
@csrf
@if($errors->any())<div class="d-panel booking-error" role="alert"><p>Periksa kembali isian pesanan Anda.</p><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="d-panel"><h2><x-dashboard-icon name="car-front" /> 1. Pilih Kendaraan</h2><div class="booking-grid">
@foreach($bookingVehicles as $vehicle)
<label class="booking-card"><input type="radio" name="id_kendaraan" value="{{ $vehicle->id_kendaraan }}" data-type="{{ $vehicle->jenis_kendaraan }}" data-name="{{ $vehicle->merk }} {{ $vehicle->model }} · {{ $vehicle->no_polisi }}" @checked((string) $selectedVehicle === (string) $vehicle->id_kendaraan) required><x-vehicle-brand-logo :brand="$vehicle->merk" :vehicle-type="$vehicle->jenis_kendaraan" :size="32" /><span><strong>{{ $vehicle->merk }} {{ $vehicle->model }}</strong><span>{{ $vehicle->no_polisi }}</span><small>{{ $vehicle->tahun }} · {{ $vehicle->warna }}</small></span><x-vehicle-icon :type="$vehicle->jenis_kendaraan" :size="24" /></label>
@endforeach
</div>@error('id_kendaraan')<p class="booking-error">{{ $message }}</p>@enderror</section>
<section class="d-panel"><h2><x-dashboard-icon name="wrench" /> 2. Pilih Layanan</h2><p>Pilih satu atau lebih layanan. Jumlah setiap layanan: 1.</p><div class="booking-grid">
@foreach($bookingServices as $service)
<label class="booking-card" data-service-card data-type="{{ $service->jenis_kendaraan }}"><input type="checkbox" name="layanan[]" value="{{ $service->id_layanan }}" data-price="{{ \App\Services\ServisBookingService::cents($service->harga) }}" data-name="{{ $service->nama_layanan }}" @checked(in_array((string) $service->id_layanan, array_map('strval', $selectedServices), true))><x-dashboard-icon :name="app(\App\Services\CustomerDashboardData::class)->serviceIcon($service->nama_layanan)" /><span><strong>{{ $service->nama_layanan }}</strong><span>{{ $service->deskripsi }}</span><small>{{ ucfirst($service->kategori) }} · {{ ucfirst($service->jenis_kendaraan) }}</small><b>Rp {{ number_format($service->harga, 0, ',', '.') }}</b></span></label>
@endforeach
</div><p data-no-services hidden>Tidak Ada Layanan Tersedia</p>@error('layanan')<p class="booking-error">{{ $message }}</p>@enderror @foreach($errors->get('layanan.*') as $messages)@foreach($messages as $message)<p class="booking-error">{{ $message }}</p>@endforeach @endforeach
<noscript><p>Aktifkan JavaScript untuk memfilter layanan dan melihat review biaya sebelum konfirmasi.</p></noscript></section>
<section class="d-panel"><h2><x-dashboard-icon name="house" /> 3. Pilih Jenis Servis</h2><div class="booking-grid">
@foreach(['bengkel' => ['house', 'Datang ke Bengkel'], 'panggilan' => ['map-pin', 'Panggilan Mekanik']] as $type => [$icon, $label])
<label class="booking-card"><input type="radio" name="jenis_servis" value="{{ $type }}" @checked($value('jenis_servis', 'bengkel') === $type) required><x-dashboard-icon :name="$icon" /><span><strong>{{ $label }}</strong><small>{{ $type === 'bengkel' ? 'Bawa kendaraan Anda ke bengkel Servisa.' : 'Mekanik Servisa datang ke lokasi kendaraan Anda.' }}</small></span></label>
@endforeach
</div>@error('jenis_servis')<p class="booking-error">{{ $message }}</p>@enderror</section>
<section class="d-panel booking-fields"><h2><x-dashboard-icon name="calendar-days" /> 4. Jadwal & Lokasi</h2><label>Jadwal servis (WIB)<input type="datetime-local" name="tanggal_servis" value="{{ $value('tanggal_servis') }}" min="{{ now(config('servisa.booking_timezone'))->format('Y-m-d\TH:i') }}" required></label>@error('tanggal_servis')<p class="booking-error">{{ $message }}</p>@enderror
<fieldset class="call-location-fields" data-call-location hidden disabled>@include('customer.partials.location-picker', ['locationContext' => 'booking'])</fieldset></section>
<section class="d-panel booking-fields"><h2><x-dashboard-icon name="clipboard-list" /> 5. Keluhan</h2><label>Keluhan kendaraan<textarea name="keluhan" placeholder="Jelaskan keluhan kendaraan Anda..." maxlength="2000" rows="4" required>{{ $value('keluhan') }}</textarea></label>@error('keluhan')<p class="booking-error">{{ $message }}</p>@enderror</section>
<section class="d-panel booking-review"><h2><x-dashboard-icon name="clipboard-check" /> 6. Review & Konfirmasi</h2><div data-review aria-live="polite"></div><p>Biaya dihitung dari layanan terpilih dan biaya panggilan. Pesanan baru menunggu konfirmasi dan belum dibayar.</p><div class="booking-actions"><a href="{{ route('dashboard') }}">Kembali</a><button class="d-button" type="submit" data-confirm disabled>Konfirmasi Pesanan</button></div></section>
</form>
<script type="module" src="{{ asset('js/service-booking.js') }}?v={{ filemtime(public_path('js/service-booking.js')) }}"></script>
<link rel="stylesheet" href="{{ asset('css/location-map.css') }}">
@vite('resources/js/location-map.js')
@endif
@endsection
