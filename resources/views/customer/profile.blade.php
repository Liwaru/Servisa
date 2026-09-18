@extends('layouts.customer')
@section('title', 'Profil Saya')
@section('content')
@php
    $profileUser = auth()->user();
    $profilePhoto = $profileUser->profile_photo_url;
    $profileRole = (int) $profileUser->level === 1 ? 'Pelanggan' : '-';
    $profileStatus = filled($profileUser->status_akun) ? ucfirst(str_replace('_', ' ', $profileUser->status_akun)) : '-';
    $profileActive = $profileUser->status_akun === 'aktif';
    $joinedAt = $profileUser->created_at?->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y') ?? '-';
    $hasProfileLocation = $profileUser->latitude !== null && $profileUser->longitude !== null && filled($profileUser->alamat);
    $profileFormErrors = $errors->any() && (old('_profile_form') === 'profile' || $errors->hasAny(['nama_lengkap', 'no_hp', 'email', 'foto_profil']));
    $profileValue = fn ($key) => $profileFormErrors ? (is_scalar(old($key, $profileUser->{$key})) ? old($key, $profileUser->{$key}) : '') : $profileUser->{$key};
@endphp
<link rel="stylesheet" href="{{ asset('css/location-map.css') }}">
<link rel="stylesheet" href="{{ asset('css/customer-profile.css') }}?v={{ filemtime(public_path('css/customer-profile.css')) }}">
<div class="profile-page" data-customer-profile>
<nav class="profile-breadcrumb" aria-label="Breadcrumb"><a href="{{ route('dashboard') }}">Beranda</a><span aria-hidden="true">/</span><span aria-current="page">Profil</span></nav>
<header class="profile-heading"><h1>Profil Saya</h1><p>Kelola informasi pribadi dan lokasi utama akun Servisa Anda.</p></header>
@if(session('success'))<p class="profile-feedback" role="status"><x-dashboard-icon name="circle-check" />{{ session('success') }}</p>@endif
<section class="profile-card profile-hero" aria-label="Ringkasan profil">
    <div class="profile-avatar" aria-label="Avatar {{ $displayName }}">
        @if($profilePhoto)<img src="{{ $profilePhoto }}" alt="Foto profil {{ $displayName }}" width="96" height="96">@else<span aria-hidden="true">{{ $initials }}</span>@endif
    </div>
    <div class="profile-identity"><h2>{{ $displayName }}</h2><p class="profile-username">{{ '@'.$profileUser->username }}</p><div class="profile-badges"><span class="profile-badge"><x-dashboard-icon name="user-round" />{{ $profileRole }}</span><span class="profile-badge {{ $profileActive ? 'is-active' : 'is-inactive' }}"><span class="profile-status-dot" aria-hidden="true"></span>{{ $profileStatus }}</span></div></div>
    <a class="d-button profile-edit-trigger" href="#profile-edit" data-profile-edit-open aria-controls="profile-edit"><x-dashboard-icon name="pencil" />Edit Profil</a>
</section>
<div class="profile-info-grid">
<section class="profile-card" aria-labelledby="profile-personal-title"><header class="profile-card-heading"><span class="profile-card-icon"><x-dashboard-icon name="user" /></span><div><h2 id="profile-personal-title">Informasi Pribadi</h2><p>Kontak dan identitas Anda</p></div></header><dl class="profile-info-list">
@foreach([['user','Nama Lengkap',$profileUser->nama_lengkap],['phone','Nomor HP',$profileUser->no_hp],['mail','Email',$profileUser->email],['map-pin','Alamat',$profileUser->alamat]] as [$icon,$label,$value])
<div class="profile-info-row"><span class="profile-row-icon"><x-dashboard-icon :name="$icon" /></span><div><dt>{{ $label }}</dt><dd @if($label === 'Alamat') data-profile-personal-address @endif>{{ filled($value) ? $value : 'Belum diisi' }}</dd></div></div>
@endforeach
</dl></section>
<section class="profile-card" aria-labelledby="profile-account-title"><header class="profile-card-heading"><span class="profile-card-icon"><x-dashboard-icon name="shield-check" /></span><div><h2 id="profile-account-title">Informasi Akun</h2><p>Detail akun Servisa Anda</p></div></header><dl class="profile-info-list">
@foreach([['at-sign','Username',$profileUser->username],['shield-check','Role',$profileRole],['badge-check','Status Akun',$profileStatus],['calendar-days','Bergabung Sejak',$joinedAt]] as [$icon,$label,$value])
<div class="profile-info-row"><span class="profile-row-icon"><x-dashboard-icon :name="$icon" /></span><div><dt>{{ $label }}</dt><dd>@if($label === 'Status Akun')<span class="profile-badge {{ $profileActive ? 'is-active' : 'is-inactive' }}">{{ $value }}</span>@else{{ $value }}@endif</dd></div></div>
@endforeach
</dl></section>
</div>
<details id="profile-edit" class="profile-card profile-edit" data-profile-edit @if($profileFormErrors) open @endif>
<summary><span><x-dashboard-icon name="pencil" />Edit Informasi Pribadi</span><x-dashboard-icon name="chevron-down" /></summary>
<form class="profile-form" method="POST" action="{{ route('dashboard.pelanggan.profile.update') }}" enctype="multipart/form-data" data-profile-form>
@csrf @method('PATCH')<input type="hidden" name="_profile_form" value="profile">
<p class="profile-form-description">Perbarui informasi agar tim Servisa mudah menghubungi Anda.</p>
@if($profileFormErrors)<p class="profile-field-error" role="alert">Periksa kembali kolom yang ditandai. Perubahan belum disimpan.</p>@endif
<div class="profile-photo-editor">
    <div class="profile-avatar profile-avatar-preview"><img data-profile-photo-preview @if($profilePhoto) src="{{ $profilePhoto }}" @else hidden @endif alt="Pratinjau foto profil {{ $displayName }}" width="80" height="80"><span data-profile-photo-initial @if($profilePhoto) hidden @endif aria-hidden="true">{{ $initials }}</span></div>
    <div><div class="profile-photo-picker"><input id="profile-photo" class="profile-file-input" type="file" name="foto_profil" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" aria-describedby="profile-photo-help profile-photo-error profile-photo-client-error" @error('foto_profil') aria-invalid="true" @enderror data-profile-photo><label class="profile-secondary" for="profile-photo"><x-dashboard-icon name="camera" />Ganti Foto</label></div><p id="profile-photo-help" class="profile-hint">JPG, JPEG, PNG, atau WebP. Maksimal 2 MB.</p><p class="profile-hint" data-profile-photo-name aria-live="polite"></p><p id="profile-photo-error" class="profile-field-error">@error('foto_profil'){{ $message }}@enderror</p><p id="profile-photo-client-error" class="profile-field-error" data-profile-photo-error role="alert"></p></div>
</div>
<div class="profile-form-grid">
@foreach([['nama_lengkap','Nama Lengkap','text','name',100,true],['no_hp','Nomor HP','tel','tel',255,true],['email','Email','email','email',150,false]] as [$field,$label,$type,$autocomplete,$max,$required])
<div class="profile-field"><label for="profile-{{ $field }}">{{ $label }}@if(!$required)<span>Opsional</span>@endif</label><input id="profile-{{ $field }}" type="{{ $type }}" name="{{ $field }}" value="{{ $profileValue($field) }}" maxlength="{{ $max }}" autocomplete="{{ $autocomplete }}" @required($required) aria-describedby="profile-error-{{ $field }}" @error($field) aria-invalid="true" @enderror><p class="profile-field-error" id="profile-error-{{ $field }}">@error($field){{ $message }}@enderror</p></div>
@endforeach
<div class="profile-field profile-field-wide"><label for="profile-alamat">Alamat<span>Opsional</span></label><textarea id="profile-alamat" name="alamat" maxlength="1000" rows="3" autocomplete="street-address" aria-describedby="profile-error-alamat" @if($profileFormErrors && $errors->has('alamat')) aria-invalid="true" @endif>{{ $profileValue('alamat') }}</textarea><p class="profile-field-error" id="profile-error-alamat">@if($profileFormErrors)@error('alamat'){{ $message }}@enderror @endif</p><p class="profile-hint">Atur pin melalui Lokasi Utama jika titik lokasi Anda berubah.</p></div>
</div>
<div class="profile-form-actions"><button class="profile-secondary" type="reset" data-profile-cancel>Batal</button><button class="d-button" type="submit"><x-dashboard-icon name="check" />Simpan Perubahan</button></div>
</form>
</details>
<section class="profile-card profile-location" aria-labelledby="profile-location-title">
<header class="profile-card-heading"><span class="profile-card-icon"><x-dashboard-icon name="map-pin" /></span><div><h2 id="profile-location-title">Lokasi Utama</h2><p>Lokasi ini digunakan sebagai default untuk Panggilan Mekanik.</p></div></header>
<div class="profile-location-summary" data-profile-location-summary @unless($hasProfileLocation) hidden @endunless><div class="profile-location-address"><span class="profile-row-icon"><x-dashboard-icon name="map-pin" /></span><div><h3 data-profile-location-address>{{ $hasProfileLocation ? $profileUser->alamat : '' }}</h3><p data-profile-location-detail @unless(filled($profileUser->detail_alamat)) hidden @endunless>{{ $profileUser->detail_alamat }}</p><span class="profile-location-label">Lokasi utama tersimpan</span></div></div></div>
<div class="profile-location-empty" data-profile-location-empty @if($hasProfileLocation) hidden @endif><span class="profile-empty-icon"><x-dashboard-icon name="map-pin" /></span><div><h3>Lokasi utama belum diatur.</h3><p>Simpan titik lokasi untuk memudahkan pemesanan Panggilan Mekanik.</p></div></div>
<div data-profile-map-holder>@if($hasProfileLocation)@include('customer.partials.profile-mini-map', ['mapLatitude' => $profileUser->latitude, 'mapLongitude' => $profileUser->longitude])@endif</div>
<template data-profile-map-template>@include('customer.partials.profile-mini-map', ['mapLatitude' => '', 'mapLongitude' => ''])</template>
<p class="profile-feedback" data-profile-location-feedback role="status" hidden></p>
<form method="POST" action="{{ route('dashboard.pelanggan.location.update') }}" data-profile-location-form>@csrf @method('PATCH')
@include('customer.partials.location-picker', ['locationContext' => 'profile', 'compactProfile' => true])
</form>
</section>
</div>
@vite('resources/js/location-map.js')
<script type="module" src="{{ asset('js/customer-profile.js') }}?v={{ filemtime(public_path('js/customer-profile.js')) }}"></script>
@endsection
