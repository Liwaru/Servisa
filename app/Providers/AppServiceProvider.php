<?php

namespace App\Providers;

use App\Models\Pembayaran;
use App\Models\RiwayatStatus;
use App\Services\CustomerNotificationService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RiwayatStatus::created(fn ($event) => app(CustomerNotificationService::class)->status($event));
        Pembayaran::saved(fn ($payment) => app(CustomerNotificationService::class)->payment($payment));
    }
}
