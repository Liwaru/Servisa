<?php

namespace App\Http\Controllers;

use App\Services\AdminCashPaymentService;
use Illuminate\Http\Request;

class AdminCashPaymentController extends Controller
{
    public function index(AdminCashPaymentService $service)
    {
        return view('admin.payments.cash', ['payments' => $service->listing()]);
    }

    public function confirm(Request $request, AdminCashPaymentService $service, int $payment)
    {
        $service->confirm($request->user(), $payment);

        return to_route('dashboard.admin.cash.index')->with('success', 'Pembayaran tunai berhasil dikonfirmasi. Invoice pelanggan telah tersedia.');
    }
}
