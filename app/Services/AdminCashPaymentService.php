<?php

namespace App\Services;

use App\Models\Pembayaran;
use App\Models\Servis;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminCashPaymentService
{
    public function listing()
    {
        return Pembayaran::where('metode', 'cash')->where('status', 'menunggu')->with(['servis.pelanggan', 'servis.kendaraan', 'servis.penugasanMekanik.mekanik'])
            ->orderBy('created_at')->orderBy('id_pembayaran')->paginate(15);
    }

    public function confirm(User $admin, int $id): void
    {
        abort_unless($admin->level === 3 && $admin->status_akun === 'aktif', 403);
        $reference = Pembayaran::findOrFail($id);
        DB::transaction(function () use ($admin, $id, $reference) {
            $order = Servis::whereKey($reference->id_servis)->lockForUpdate()->firstOrFail();
            $payment = $order->pembayaran()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($payment->metode !== 'cash' || $payment->payment_channel !== 'cash' || $payment->status !== 'menunggu'
                || $payment->id_penerima || $payment->tanggal_bayar || $payment->midtrans_order_id
                || $order->status_servis !== 'selesai_servis' || $order->status_pembayaran !== 'belum_dibayar'
                || $payment->attempts()->where('status', '!=', 'gagal')->exists()
                || ServisBookingService::cents($payment->jumlah) !== ServisBookingService::cents($order->total_biaya)
                || ServisBookingService::cents($payment->jumlah) <= 0) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran tidak dapat dikonfirmasi: hanya tunai menunggu dengan tagihan final yang cocok. Muat ulang halaman.']);
            }
            $payment->forceFill(['status' => 'berhasil', 'id_penerima' => $admin->id_user, 'tanggal_bayar' => now(), 'is_simulation' => false])->save();
            $order->forceFill(['status_pembayaran' => 'sudah_dibayar', 'status_servis' => 'selesai', 'tanggal_selesai' => $order->tanggal_selesai ?? now()])->save();
            $order->riwayatStatus()->make()->forceFill(['id_user' => $admin->id_user, 'status' => 'selesai', 'waktu' => now(),
                'catatan' => 'Pembayaran tunai telah dikonfirmasi dan servis telah diselesaikan.'])->save();
        }, 3);
    }
}
