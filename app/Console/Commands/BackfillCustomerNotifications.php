<?php

namespace App\Console\Commands;

use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\RiwayatStatus;
use App\Services\CustomerNotificationService;
use Illuminate\Console\Command;

class BackfillCustomerNotifications extends Command
{
    protected $signature = 'servisa:notifications-backfill';

    protected $description = 'Import real historical status/payment events into notifications, idempotently';

    public function handle(CustomerNotificationService $service): int
    {
        $before = Notifikasi::count();
        RiwayatStatus::with('servis')->chunkById(200, function ($events) use ($service) {
            foreach ($events as $event) {
                $service->status($event);
            }
        }, 'id_riwayat');
        Pembayaran::where('status', 'berhasil')->with('servis')->chunkById(200, function ($payments) use ($service) {
            foreach ($payments as $payment) {
                $service->payment($payment);
            }
        }, 'id_pembayaran');
        $this->info('Notifikasi sebelum: '.$before.'; sesudah: '.Notifikasi::count());

        return self::SUCCESS;
    }
}
