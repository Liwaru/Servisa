<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssignMechanicRequest;
use App\Http\Requests\RejectServisRequest;
use App\Services\AdminServiceManagementService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminServiceController extends Controller
{
    public function index(Request $request, AdminServiceManagementService $service)
    {
        $input = $request->validate(['status' => ['sometimes', Rule::in(array_keys(AdminServiceManagementService::FILTERS))], 'q' => ['nullable', 'string', 'max:100']]);
        $filter = $input['status'] ?? 'semua';
        $search = trim($input['q'] ?? '');

        return view('admin.orders.index', ['orders' => $service->listing($filter, $search), 'filter' => $filter, 'search' => $search]);
    }

    public function show(AdminServiceManagementService $service, int $servis)
    {
        $order = $service->detail($servis);
        $locationError = null;
        try {
            $service->validateLocation($order);
        } catch (ValidationException $exception) {
            $locationError = collect($exception->errors())->flatten()->first();
        }

        return view('admin.orders.show', ['order' => $order, 'mechanics' => $order->status_servis === 'diterima' ? $service->mechanics() : collect(), 'locationError' => $locationError]);
    }

    public function approve(Request $request, AdminServiceManagementService $service, int $servis)
    {
        $service->approve($request->user(), $servis);

        return to_route('dashboard.admin.orders.show', $servis)->with('success', 'Pesanan diterima. Silakan pilih mekanik.');
    }

    public function reject(RejectServisRequest $request, AdminServiceManagementService $service, int $servis)
    {
        $service->reject($request->user(), $servis, $request->validated('alasan'));

        return to_route('dashboard.admin.orders.show', $servis)->with('success', 'Pesanan dibatalkan. Alasan tersimpan pada riwayat status.');
    }

    public function cancelWork(RejectServisRequest $request, AdminServiceManagementService $service, int $servis)
    {
        $service->cancelWork($request->user(), $servis, $request->validated('alasan'));

        return to_route('dashboard.admin.orders.show', $servis)->with('success', 'Servis dibatalkan dan stok sparepart dikembalikan.');
    }

    public function assign(AssignMechanicRequest $request, AdminServiceManagementService $service, int $servis)
    {
        $service->assign($request->user(), $servis, (int) $request->validated('id_mekanik'));

        return to_route('dashboard.admin.orders.show', $servis)->with('success', 'Mekanik berhasil ditugaskan.');
    }
}
