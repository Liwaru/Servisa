<?php

namespace App\Http\Controllers;

use App\Models\Notifikasi;
use App\Services\CustomerDashboardData;
use App\Services\CustomerNotificationService;
use App\Services\CustomerOrderService;
use App\Services\CustomerPaymentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerAccountController extends Controller
{
    public function listing(Request $request, array $data, string $section)
    {
        $orders = $request->user()->servis()->with(['kendaraan' => fn ($q) => $q->where('id_pelanggan', $request->user()->id_user), 'detailServis.layanan', 'penugasanMekanik.mekanik', 'pembayaran.attempts']);
        if ($section === 'pembayaran') {
            $data['bills'] = (clone $orders)->where('status_pembayaran', 'belum_dibayar')->where('status_servis', '!=', 'dibatalkan')->orderByDesc('id_servis')->paginate(10, ['*'], 'tagihan')->withQueryString();
            $data['payments'] = (clone $orders)->whereHas('pembayaran')->orderByDesc('id_servis')->paginate(10, ['*'], 'riwayat')->withQueryString();
        } elseif ($section === 'riwayat') {
            $request->validate(['status' => ['nullable', Rule::in(['selesai', 'dibatalkan'])], 'periode' => ['nullable', Rule::in(['semua', 'bulan', 'tiga-bulan', 'tahun'])]]);
            $data['historyStatus'] = $request->input('status', 'selesai');
            $data['period'] = $request->input('periode', 'semua');
            $orders->where('status_servis', $data['historyStatus']);
            $start = match ($data['period']) {
                'bulan' => now()->startOfMonth(), 'tiga-bulan' => now()->subMonthsNoOverflow(3)->startOfDay(),
                'tahun' => now()->startOfYear(), default => null,
            };
            if ($start) {
                $orders->whereRaw('COALESCE(tanggal_selesai, updated_at, created_at) >= ?', [$start])->whereRaw('COALESCE(tanggal_selesai, updated_at, created_at) <= ?', [now()]);
            }
            if ($data['query'] !== '') {
                $search = '%'.$data['query'].'%';
                $orders->where(fn ($q) => $q->where('kode_servis', 'like', $search)->orWhereHas('kendaraan', fn ($v) => $v->where('id_pelanggan', $request->user()->id_user)->where(fn ($v) => $v->where('merk', 'like', $search)->orWhere('model', 'like', $search)->orWhere('no_polisi', 'like', $search))));
            }
            $data['history'] = $orders->orderByRaw('COALESCE(tanggal_selesai, updated_at, created_at) DESC')->orderByDesc('id_servis')->paginate(10)->withQueryString();
        } else {
            $data['items'] = Notifikasi::where('id_user', $request->user()->id_user)->orderByDesc('created_at')->orderByDesc('id_notifikasi')->paginate(15);
        }

        return view('customer.'.$section, $data);
    }

    public function payment(Request $request, CustomerOrderService $orders, int $servis)
    {
        $data = app(CustomerDashboardController::class)->viewData($request, app(CustomerDashboardData::class), 'pembayaran');

        return view('customer.payment-detail', [...$data, 'order' => $orders->detail($request->user(), $servis)]);
    }

    public function pay(Request $request, CustomerPaymentService $payments, int $servis)
    {
        $input = $request->validate(['channel' => ['required', Rule::in(['cash'])], 'confirmation' => ['accepted']]);
        $payments->pay($request->user(), $servis, $input['channel']);

        return redirect()->route('dashboard.pelanggan.payments.show', $servis)->with('success', 'Pembayaran tunai menunggu konfirmasi admin.');
    }

    public function invoice(Request $request, CustomerOrderService $orders, int $servis)
    {
        $order = $orders->detail($request->user(), $servis);
        abort_unless($order->status_pembayaran === 'sudah_dibayar' && $order->pembayaran?->invoiceAvailable(), 404);

        return response()->view('customer.invoice', ['order' => $order, 'customer' => $request->user()])->header('Cache-Control', 'private, no-store');
    }

    public function open(Request $request, CustomerNotificationService $notifications, int $notifikasi)
    {
        $item = $notifications->markAsRead($request->user(), $notifikasi);
        // Only application-owned destinations can be followed, never an external stored URL.
        $url = preg_match('~^/dashboard/pelanggan/(pesanan|pembayaran)/[0-9]+$~D', $item->url) ? $item->url : '/dashboard/pelanggan/notifikasi';

        return redirect($url);
    }

    public function readAll(Request $request, CustomerNotificationService $notifications)
    {
        $notifications->markAllAsRead($request->user());

        return redirect()->route('dashboard.pelanggan.section', 'notifikasi')->with('success', 'Semua notifikasi telah dibaca.');
    }
}
