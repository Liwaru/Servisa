<?php

namespace App\Services;

use App\Models\Servis;
use Illuminate\Validation\ValidationException;

class ServiceTotalService
{
    // Caller holds the service row lock, so all detail mutations and finalization serialize.
    public function recalculateLocked(Servis $order): void
    {
        $cents = ServisBookingService::cents((string) $order->biaya_panggilan);
        foreach ($order->detailServis()->get(['subtotal']) as $line) {
            $cents += ServisBookingService::cents((string) $line->subtotal);
        }
        if ($cents < 0 || $cents > 999999999999) {
            throw ValidationException::withMessages(['sparepart' => 'Total biaya melebihi batas yang dapat disimpan.']);
        }
        $order->total_biaya = intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
        $order->save();
    }
}
