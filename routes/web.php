<?php

use App\Http\Controllers\AdminServiceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerBookingController;
use App\Http\Controllers\CustomerDashboardController;
use App\Http\Controllers\CustomerLocationController;
use App\Http\Controllers\CustomerProfileController;
use App\Http\Controllers\CustomerVehicleController;
use Illuminate\Support\Facades\Route;

Route::post('/payments/midtrans/notification', [\App\Http\Controllers\MidtransPaymentController::class, 'notification'])->name('payments.midtrans.notification');

Route::get('/', \App\Http\Controllers\LandingController::class)->name('home');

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
    Route::middleware('level:1')->group(function (): void {
        Route::post('/pelanggan/pembayaran/{servis}/snap', [\App\Http\Controllers\MidtransPaymentController::class, 'snap'])->whereNumber('servis')->middleware('throttle:15,1')->name('pelanggan.payments.snap');
        Route::post('/pelanggan/pembayaran/{servis}/refresh', [\App\Http\Controllers\MidtransPaymentController::class, 'refresh'])->whereNumber('servis')->middleware('throttle:15,1')->name('pelanggan.payments.refresh');
        Route::get('/pelanggan/pembayaran/{servis}', [\App\Http\Controllers\CustomerAccountController::class, 'payment'])->whereNumber('servis')->name('pelanggan.payments.show');
        Route::post('/pelanggan/pembayaran/{servis}', [\App\Http\Controllers\CustomerAccountController::class, 'pay'])->whereNumber('servis')->name('pelanggan.payments.pay');
        Route::get('/pelanggan/pembayaran/{servis}/invoice', [\App\Http\Controllers\CustomerAccountController::class, 'invoice'])->whereNumber('servis')->name('pelanggan.payments.invoice');
        Route::post('/pelanggan/notifikasi/read-all', [\App\Http\Controllers\CustomerAccountController::class, 'readAll'])->name('pelanggan.notifications.readAll');
        Route::post('/pelanggan/notifikasi/{notifikasi}/open', [\App\Http\Controllers\CustomerAccountController::class, 'open'])->whereNumber('notifikasi')->name('pelanggan.notifications.open');
    });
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
    Route::get('/mekanik', [\App\Http\Controllers\MechanicTaskController::class, 'index'])->middleware('level:2')->name('mekanik');
    Route::middleware('level:2')->prefix('mekanik/tugas')->name('mekanik.tasks.')->group(function (): void {
        Route::post('/{task}/sparepart', [\App\Http\Controllers\MechanicSparepartController::class,'store'])->whereNumber('task')->name('parts.store');
        Route::patch('/{task}/sparepart/{line}', [\App\Http\Controllers\MechanicSparepartController::class,'update'])->whereNumber(['task','line'])->name('parts.update');
        Route::delete('/{task}/sparepart/{line}', [\App\Http\Controllers\MechanicSparepartController::class,'destroy'])->whereNumber(['task','line'])->name('parts.destroy');
        Route::get('/', [\App\Http\Controllers\MechanicTaskController::class, 'index'])->name('index');
        Route::get('/{task}', [\App\Http\Controllers\MechanicTaskController::class, 'show'])->whereNumber('task')->name('show');
        Route::post('/{task}/accept', [\App\Http\Controllers\MechanicTaskController::class, 'accept'])->whereNumber('task')->name('accept');
        Route::patch('/{task}', [\App\Http\Controllers\MechanicTaskController::class, 'update'])->whereNumber('task')->name('update');
    });
    Route::get('/admin', [AdminServiceController::class, 'index'])->middleware('level:3')->name('admin');
    Route::get('/admin/pembayaran-tunai', [\App\Http\Controllers\AdminCashPaymentController::class,'index'])->middleware('level:3')->name('admin.cash.index');
    Route::post('/admin/pembayaran-tunai/{payment}/confirm', [\App\Http\Controllers\AdminCashPaymentController::class,'confirm'])->whereNumber('payment')->middleware('level:3')->name('admin.cash.confirm');
    Route::middleware('level:3')->prefix('admin/pesanan')->name('admin.orders.')->group(function (): void {
        Route::get('/', [AdminServiceController::class, 'index'])->name('index');
        Route::get('/{servis}', [AdminServiceController::class, 'show'])->whereNumber('servis')->name('show');
        Route::post('/{servis}/approve', [AdminServiceController::class, 'approve'])->whereNumber('servis')->name('approve');
        Route::post('/{servis}/reject', [AdminServiceController::class, 'reject'])->whereNumber('servis')->name('reject');
        Route::post('/{servis}/cancel-work', [AdminServiceController::class, 'cancelWork'])->whereNumber('servis')->name('cancelWork');
        Route::post('/{servis}/assign', [AdminServiceController::class, 'assign'])->whereNumber('servis')->name('assign');
    });
    Route::get('/pemilik', [\App\Http\Controllers\OwnerReportController::class, 'dashboard'])->middleware('level:4')->name('pemilik');
    Route::middleware('level:4')->prefix('pemilik/laporan')->name('pemilik.reports.')->group(function (): void {
        Route::get('/{type}', [\App\Http\Controllers\OwnerReportController::class, 'report'])->where('type', 'pendapatan|pelanggan|servis')->name('show');
        Route::get('/{type}/{format}', [\App\Http\Controllers\OwnerReportController::class, 'export'])->where('type', 'pendapatan|pelanggan|servis')->where('format', 'print|xlsx|docx')->middleware('throttle:20,1')->name('export');
    });
});
