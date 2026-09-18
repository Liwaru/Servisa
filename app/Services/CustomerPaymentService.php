<?php

namespace App\Services;

use App\Models\Servis;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerPaymentService
{
    public static function eligible(Servis $order): bool
    {
        return in_array($order->status_servis, ['selesai_servis', 'selesai']) && $order->status_pembayaran === 'belum_dibayar';
    }

    public function pay(User $user, int $id, string $channel): void
    {
        abort_unless((int) $user->level === 1, 403);
        if ($channel !== 'cash') {
            throw ValidationException::withMessages(['payment' => 'Pembayaran elektronik wajib melalui Midtrans Sandbox.']);
        }
        DB::transaction(function () use ($user, $id) {
            $order = $user->servis()->whereKey($id)->lockForUpdate()->firstOrFail();
            $payment = $order->pembayaran()->lockForUpdate()->first();
            if (! self::eligible($order) || $payment?->status === 'berhasil') {
                throw ValidationException::withMessages(['payment' => 'Pembayaran sudah lunas atau servis belum selesai.']);
            }
            if ($payment?->status === 'menunggu' && $payment->metode === 'cash') {
                throw ValidationException::withMessages(['payment' => 'Pembayaran tunai sedang menunggu konfirmasi petugas.']);
            }
            if ($payment && $payment->attempts()->where('status', '!=', 'gagal')->exists()) {
                throw ValidationException::withMessages(['payment' => 'Transaksi Midtrans masih aktif. Periksa status sebelum memilih tunai.']);
            }
            $payment ??= $order->pembayaran()->make();
            $payment->forceFill([
                'metode' => 'cash', 'payment_channel' => 'cash', 'jumlah' => $order->total_biaya,
                'status' => 'menunggu', 'tanggal_bayar' => null, 'id_penerima' => null,
                'is_simulation' => false, 'midtrans_order_id' => null, 'verified_at' => null,
            ])->save();
        }, 3);
    }
}
