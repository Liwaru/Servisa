<?php

namespace App\Http\Controllers;

use App\Services\MidtransPaymentService;
use Illuminate\Http\Request;

class MidtransPaymentController extends Controller
{
    public function snap(Request $request, MidtransPaymentService $service, int $servis)
    {
        return response()->json(['token' => $service->snap($request->user(), $servis)])->header('Cache-Control', 'private, no-store');
    }

    public function refresh(Request $request, MidtransPaymentService $service, int $servis)
    {
        $service->refresh($request->user(), $servis);

        return to_route('dashboard.pelanggan.payments.show', $servis)->with('success', 'Status pembayaran diperiksa melalui Midtrans Sandbox.');
    }

    public function notification(Request $request, MidtransPaymentService $service)
    {
        $input = $request->validate(['order_id' => ['required', 'string', 'max:100'], 'status_code' => ['required', 'regex:/^[0-9]{3}$/D'], 'gross_amount' => ['required', 'regex:/^[0-9]{1,12}(\.[0-9]{1,2})?$/D'], 'signature_key' => ['required', 'string', 'regex:/^[a-f0-9]{128}$/D']]);
        $service->notify($input);

        return response()->json(['received' => true]);
    }
}
