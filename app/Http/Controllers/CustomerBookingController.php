<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreServisRequest;
use App\Services\ServisBookingService;
use Illuminate\Http\RedirectResponse;

class CustomerBookingController extends Controller
{
    public function store(StoreServisRequest $request, ServisBookingService $booking): RedirectResponse
    {
        $order = $booking->book($request->user(), $request->validated());

        return redirect()->to(route('dashboard.pelanggan.section', 'pesanan').'#pesanan-'.$order->id_servis)
            ->with('success', 'Pesanan '.$order->kode_servis.' berhasil dibuat.');
    }
}
