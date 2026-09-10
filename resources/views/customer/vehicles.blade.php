@extends('layouts.customer')
@section('title', 'Kendaraan Saya')
@section('content')
@php($fieldValue = fn ($key, $default = null) => is_scalar(old($key, $default)) ? old($key, $default) : '')
<section class="d-panel">
    <header class="d-panel-heading"><h1>Kendaraan Saya</h1><a href="{{ route('dashboard.pelanggan.section', 'kendaraan') }}#vehicle-form">+ Tambah Kendaraan</a></header>
    @if(session('success'))<p role="status">{{ session('success') }}</p>@endif
    <div class="d-vehicle-list">
        @forelse($allVehicles as $vehicle)
        <article class="d-vehicle">
            <span class="d-brand-badge"><x-vehicle-brand-logo :brand="$vehicle->merk" :vehicle-type="$vehicle->jenis_kendaraan" :size="32" /></span>
            <div><h3>{{ $vehicle->merk }} {{ $vehicle->model }}</h3><p>{{ $vehicle->no_polisi }}</p><p>{{ $vehicle->tahun }} @if($vehicle->warna) · {{ $vehicle->warna }}@endif</p><p><x-vehicle-icon :type="$vehicle->jenis_kendaraan" :size="16" /> {{ ucfirst($vehicle->jenis_kendaraan) }}</p></div>
            <a class="d-vehicle-mini" href="{{ route('dashboard.pelanggan.section', ['section' => 'kendaraan', 'edit' => $vehicle->id_kendaraan]) }}#vehicle-form" aria-label="Edit {{ $vehicle->merk }} {{ $vehicle->model }} {{ $vehicle->no_polisi }}">Edit</a>
        </article>
        @empty<div class="d-empty"><h3>Belum Ada Kendaraan</h3><p>Tambahkan kendaraan Anda untuk memulai.</p></div>@endforelse
    </div>
    <nav class="vehicle-pages" aria-label="Halaman kendaraan">@if($allVehicles->previousPageUrl())<a href="{{ $allVehicles->previousPageUrl() }}">Sebelumnya</a>@endif @if($allVehicles->nextPageUrl())<a href="{{ $allVehicles->nextPageUrl() }}">Berikutnya</a>@endif</nav>
</section>
<section class="d-panel vehicle-form-panel" id="vehicle-form">
    <h2>{{ $editingVehicle ? 'Edit Kendaraan' : 'Tambah Kendaraan' }}</h2>
    @if($errors->any())<div role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ $editingVehicle ? route('dashboard.pelanggan.vehicles.update', $editingVehicle->id_kendaraan) : route('dashboard.pelanggan.vehicles.store') }}" class="vehicle-form" data-vehicle-form>
        @csrf
        @if($editingVehicle) @method('PATCH') @endif
        @php($formType = $fieldValue('jenis_kendaraan', $editingVehicle?->jenis_kendaraan ?? 'mobil'))
        @php($formBrand = $fieldValue('merk', $editingVehicle?->merk ?? ''))
        <fieldset><legend>Jenis kendaraan</legend>@foreach(['mobil' => 'Mobil', 'motor' => 'Motor'] as $type => $label)<label><input type="radio" name="jenis_kendaraan" value="{{ $type }}" @checked($formType === $type) required><x-vehicle-icon :type="$type" :size="20" /> {{ $label }}</label>@endforeach</fieldset>
        <div class="vehicle-preview" aria-live="polite"><span data-brand-preview><x-vehicle-brand-logo :brand="$formBrand" :vehicle-type="$formType" /></span><span data-brand-text>{{ $formBrand ?: 'Merek kendaraan' }}</span><span data-type-preview><x-vehicle-icon :type="$formType" /></span></div>
        <label>Merek<input name="merk" value="{{ $formBrand }}" maxlength="50" required autocomplete="off"></label>
        <label>Model<input name="model" value="{{ $fieldValue('model', $editingVehicle?->model) }}" maxlength="50" required></label>
        <label>No polisi<input name="no_polisi" value="{{ $fieldValue('no_polisi', $editingVehicle?->no_polisi) }}" maxlength="15" required></label>
        <label>Tahun<input name="tahun" type="number" value="{{ $fieldValue('tahun', $editingVehicle?->tahun) }}" min="1900" max="{{ now()->year + 1 }}"></label>
        <label>Warna<input name="warna" value="{{ $fieldValue('warna', $editingVehicle?->warna) }}" maxlength="30"></label>
        <div><button class="d-button" type="submit">{{ $editingVehicle ? 'Simpan Perubahan' : 'Tambah Kendaraan' }}</button>@if($editingVehicle) <a href="{{ route('dashboard.pelanggan.section', 'kendaraan') }}">Batal</a>@endif</div>
        <script type="application/json" data-vehicle-icon-map>@json(\App\Support\VehicleIcons::mapping())</script>
        @foreach(\App\Support\VehicleIcons::mapping()['brands'] as $brand => $slug)<template data-brand-template="{{ $brand }}"><x-vehicle-brand-logo :brand="$brand" /></template>@endforeach
        @foreach(\App\Support\VehicleIcons::mapping()['types'] as $type => $icon)<template data-type-template="{{ $type }}"><x-vehicle-icon :type="$type" :size="40" /></template>@endforeach
    </form>
</section>
<script defer src="{{ asset('js/vehicle-form.js') }}?v={{ filemtime(public_path('js/vehicle-form.js')) }}"></script>
@endsection
