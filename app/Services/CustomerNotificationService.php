<?php

namespace App\Services;

use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\RiwayatStatus;
use App\Models\User;
use App\Support\OrderDisplay;

class CustomerNotificationService
{
    public function create(int $user, string $key, string $title, string $message, string $type, string $url, $time = null): Notifikasi
    {
        return Notifikasi::firstOrCreate(['event_key' => $key], [
            'id_user' => $user, 'judul' => $title, 'pesan' => $message, 'tipe' => $type,
            'url' => $url, 'created_at' => $time ?? now(), 'updated_at' => $time ?? now(),
        ]);
    }

    public function status(RiwayatStatus $event): void
    {
        $order = $event->servis;
        if (! $order) {
            return;
        }
        $title = match ($event->status) {
            'menunggu' => 'Pesanan Dibuat', 'diterima' => 'Pesanan Diterima',
            'mekanik_ditugaskan' => 'Mekanik Ditugaskan', 'menuju_lokasi' => 'Mekanik sedang dalam perjalanan',
            'tiba_di_lokasi' => 'Mekanik telah tiba di lokasi', 'pemeriksaan' => 'Pemeriksaan Kendaraan',
            'dalam_perbaikan' => 'Servis kendaraan sedang berlangsung', 'selesai_servis' => 'Servis kendaraan telah selesai',
            'selesai' => 'Pesanan servis selesai', 'dibatalkan' => 'Pesanan servis dibatalkan',
            default => null,
        };
        if ($title === null) {
            return;
        }
        // Early rejection has no assignment; cancelling assigned work is a cancellation.
        if ($event->status === 'dibatalkan' && $event->id_user !== null && (int) $event->id_user !== (int) $order->id_pelanggan
            && ! $order->penugasanMekanik()->exists()) {
            $title = 'Pesanan ditolak';
        }
        $this->create($order->id_pelanggan, "servis:{$order->id_servis}:{$event->status}", $title,
            $event->catatan ?: $order->kode_servis.' — '.$title, $event->status,
            '/dashboard/pelanggan/pesanan/'.$order->id_servis, $event->waktu);
        if (in_array($event->status, ['selesai_servis', 'selesai']) && $order->status_pembayaran === 'belum_dibayar') {
            $this->create($order->id_pelanggan, "servis:{$order->id_servis}:tagihan", 'Pembayaran tersedia',
                'Tagihan '.$order->kode_servis.' siap dibayar.', 'tagihan', '/dashboard/pelanggan/pembayaran/'.$order->id_servis, $event->waktu);
        }
    }

    public function payment(Pembayaran $payment): void
    {
        if ($payment->midtrans_order_id && ! $payment->verified_at) {
            return;
        }
        if ($payment->status !== 'berhasil' || ! $payment->servis) {
            return;
        }
        $this->create($payment->servis->id_pelanggan, 'payment:'.$payment->id_pembayaran,
            ($payment->midtrans_order_id || ($payment->metode === 'cash' && $payment->id_penerima && ! $payment->is_simulation)) ? 'Pembayaran Berhasil' : 'Pembayaran berhasil',
            ($payment->midtrans_order_id || ($payment->metode === 'cash' && $payment->id_penerima && ! $payment->is_simulation)) ? 'Pembayaran untuk pesanan '.$payment->servis->kode_servis.' telah dikonfirmasi.' : OrderDisplay::money($payment->jumlah).' · '.strtoupper($payment->payment_channel ?: $payment->metode),
            'pembayaran', '/dashboard/pelanggan/pembayaran/'.$payment->id_servis, $payment->tanggal_bayar);
    }

    public function markAsRead(User $user, int $id): Notifikasi
    {
        $notification = Notifikasi::where('id_user', $user->id_user)->findOrFail($id);
        Notifikasi::whereKey($id)->whereNull('dibaca_at')->update(['dibaca_at' => now()]);

        return $notification;
    }

    public function markAllAsRead(User $user): void
    {
        Notifikasi::where('id_user', $user->id_user)->whereNull('dibaca_at')->update(['dibaca_at' => now()]);
    }

    public function unreadCount(User $user): int
    {
        return Notifikasi::where('id_user', $user->id_user)->whereNull('dibaca_at')->count();
    }

    public function latest(User $user, int $limit = 5)
    {
        return Notifikasi::where('id_user', $user->id_user)->orderByDesc('created_at')->orderByDesc('id_notifikasi')->limit($limit)->get();
    }
}
