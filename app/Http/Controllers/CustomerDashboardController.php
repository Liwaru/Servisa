<?php

namespace App\Http\Controllers;

use App\Models\Layanan;
use App\Services\CustomerDashboardData;
use App\Services\CustomerOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CustomerDashboardController extends Controller
{
    public function index(Request $request, CustomerDashboardData $data): View
    {
        return view('customer.dashboard', $this->viewData($request, $data, 'beranda'));
    }

    public function section(Request $request, CustomerDashboardData $data, string $section): View
    {
        $viewData = $this->viewData($request, $data, $section);
        $viewData['sectionTitle'] = collect($viewData['navigation'])->firstWhere(0, $section)[2] ?? 'Pencarian';
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $viewData['query'] = (string) $request->query('q', '');
        if (in_array($section, ['pembayaran', 'riwayat', 'notifikasi'])) {
            return app(CustomerAccountController::class)->listing($request, $viewData, $section);
        }
        if ($section === 'profil') {
            return view('customer.profile', $viewData);
        }
        if ($section === 'pesan-servis') {
            $viewData['bookingVehicles'] = $request->user()->kendaraan()->orderByDesc('id_kendaraan')->get();
            $viewData['bookingServices'] = Layanan::where('status', 'aktif')->orderBy('nama_layanan')->get();

            return view('customer.booking', $viewData);
        }
        if ($section === 'pesanan') {
            $request->validate(['status' => ['sometimes', Rule::in(array_keys(CustomerOrderService::FILTERS))]]);
            $viewData['filterStatus'] = $request->query('status', 'semua');
            $viewData['orders'] = app(CustomerOrderService::class)->listing($request->user(), $viewData['filterStatus'], $viewData['query']);

            return view('customer.orders', $viewData);
        }
        if ($section === 'kendaraan') {
            $request->validate(['edit' => ['nullable', 'integer', 'min:1']]);
            $viewData['allVehicles'] = $request->user()->kendaraan()->orderByDesc('created_at')->orderByDesc('id_kendaraan')->paginate(10);
            $viewData['editingVehicle'] = $request->filled('edit')
                ? $request->user()->kendaraan()->findOrFail($request->query('edit')) : null;

            return view('customer.vehicles', $viewData);
        }
        $viewData['searchResults'] = Layanan::where('status', 'aktif')->where('nama_layanan', 'like', '%'.$viewData['query'].'%')->orderBy('nama_layanan')->get()->map(fn ($service) => ['slug' => $service->id_layanan, 'name' => $service->nama_layanan, 'icon' => $data->serviceIcon($service->nama_layanan)]);
        $viewData['searchOrders'] = app(CustomerOrderService::class)->listing($request->user(), 'semua', $viewData['query']);

        return view('customer.section', $viewData);
    }

    public function order(Request $request, CustomerDashboardData $data, CustomerOrderService $orders, int $servis): View
    {
        $order = $orders->detail($request->user(), $servis);

        return view('customer.order-detail', [...$this->viewData($request, $data, 'pesanan'), 'order' => $order]);
    }

    public function cancelOrder(Request $request, CustomerOrderService $orders, int $servis): RedirectResponse
    {
        $orders->cancel($request->user(), $servis);

        return redirect()->route('dashboard.pelanggan.orders.show', $servis)->with('success', 'Pesanan berhasil dibatalkan.');
    }

    public function viewData(Request $request, CustomerDashboardData $data, string $active): array
    {
        $user = $request->user();
        $displayName = $user->display_name;
        $initials = mb_strtoupper(mb_substr($displayName, 0, 1));

        return [...$data->get($user), 'displayName' => $displayName, 'initials' => $initials, 'activePage' => $active];
    }
}
