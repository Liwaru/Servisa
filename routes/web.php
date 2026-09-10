<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerBookingController;
use App\Http\Controllers\CustomerDashboardController;
use App\Http\Controllers\CustomerLocationController;
use App\Http\Controllers\CustomerProfileController;
use App\Http\Controllers\CustomerVehicleController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'landing')->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.attempt');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1')->name('register.store');
    Route::view('/lupa-password', 'auth.forgot-password')->name('password.request');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::get('/dashboard', [CustomerDashboardController::class, 'index'])
    ->middleware(['auth', 'level:1'])->name('dashboard');

Route::middleware(['auth'])->prefix('dashboard')->name('dashboard.')->group(function (): void {
    Route::post('/pelanggan/lokasi/preview', [CustomerLocationController::class, 'preview'])->middleware(['level:1', 'throttle:30,1'])->name('pelanggan.location.preview');
    Route::patch('/pelanggan/profil/lokasi', [CustomerProfileController::class, 'updateLocation'])->middleware(['level:1', 'throttle:20,1'])->name('pelanggan.location.update');
    Route::get('/pelanggan/pesanan/{servis}', [CustomerDashboardController::class, 'order'])->whereNumber('servis')->middleware('level:1')->name('pelanggan.orders.show');
    Route::post('/pelanggan/pesanan/{servis}/cancel', [CustomerDashboardController::class, 'cancelOrder'])->whereNumber('servis')->middleware('level:1')->name('pelanggan.orders.cancel');
    Route::post('/pelanggan/pesan-servis', [CustomerBookingController::class, 'store'])->middleware('level:1')->name('pelanggan.booking.store');
    Route::post('/pelanggan/kendaraan', [CustomerVehicleController::class, 'store'])->middleware('level:1')->name('pelanggan.vehicles.store');
    Route::patch('/pelanggan/kendaraan/{kendaraan}', [CustomerVehicleController::class, 'update'])->whereNumber('kendaraan')->middleware('level:1')->name('pelanggan.vehicles.update');
    Route::patch('/pelanggan/profil', [CustomerProfileController::class, 'update'])->middleware('level:1')->name('pelanggan.profile.update');
    Route::get('/pelanggan/profil/foto', [CustomerProfileController::class, 'photo'])->middleware('level:1')->name('pelanggan.profile.photo');
    Route::get('/pelanggan', [CustomerDashboardController::class, 'index'])->middleware('level:1')->name('pelanggan');
    Route::get('/pelanggan/{section}', [CustomerDashboardController::class, 'section'])
        ->where('section', 'pesan-servis|pesanan|kendaraan|pembayaran|riwayat|notifikasi|profil|pencarian')
        ->middleware('level:1')->name('pelanggan.section');
    Route::view('/mekanik', 'dashboard', ['role' => 'Mekanik'])->middleware('level:2')->name('mekanik');
    Route::view('/admin', 'dashboard', ['role' => 'Admin'])->middleware('level:3')->name('admin');
    Route::view('/pemilik', 'dashboard', ['role' => 'Pemilik'])->middleware('level:4')->name('pemilik');
});
