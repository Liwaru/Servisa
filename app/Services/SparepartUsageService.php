<?php

namespace App\Services;

use App\Models\Servis;
use App\Models\Sparepart;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SparepartUsageService
{
    public function change(User $user, int $taskId, ?int $lineId, ?int $partId, int $quantity): void
    {
        Validator::make(['jumlah' => $quantity], ['jumlah' => $lineId && $quantity === 0 ? 'integer|in:0' : 'integer|min:1|max:100000'])->validate();
        $tasks = app(MechanicTaskService::class);
        $reference = $tasks->owned($user)->findOrFail($taskId);
        DB::transaction(function () use ($user, $taskId, $lineId, $partId, $quantity, $tasks, $reference) {
            $order = Servis::whereKey($reference->id_servis)->lockForUpdate()->firstOrFail();
            $mechanic = User::whereKey($user->id_user)->lockForUpdate()->firstOrFail();
            $task = $tasks->owned($mechanic)->whereKey($taskId)->lockForUpdate()->firstOrFail();
            if ($task->status !== 'diterima' || ! in_array($order->status_servis, ['pemeriksaan', 'dalam_perbaikan']) || $order->status_pembayaran !== 'belum_dibayar') {
                $this->invalid('Sparepart hanya dapat diubah selama pemeriksaan atau perbaikan tugas yang sudah diterima.');
            }
            if ($order->pembayaran()->where(fn ($q) => $q->where('status', 'berhasil')->orWhereHas('attempts', fn ($a) => $a->where('status', '!=', 'gagal')))->exists()) {
                $this->invalid('Transaksi pembayaran sudah aktif; rincian tidak dapat diubah.');
            }
            $line = $lineId ? $order->detailServis()->whereKey($lineId)->lockForUpdate()->firstOrFail() : null;
            if ($line && (! $line->id_sparepart || $line->id_layanan || ! $line->nama_sparepart_snapshot || $line->stok_dikurangi !== $line->jumlah)) {
                $this->invalid('Baris arsip tidak dapat diubah melalui pengelolaan stok baru.');
            }
            $part = Sparepart::whereKey($line?->id_sparepart ?? $partId)->lockForUpdate()->firstOrFail();
            if (! $line) {
                $line = $order->detailServis()->where('id_sparepart', $part->id_sparepart)->whereNotNull('nama_sparepart_snapshot')->where('stok_dikurangi', '>', 0)->lockForUpdate()->first();
            }
            $target = $lineId ? $quantity : ($line?->jumlah ?? 0) + $quantity;
            $delta = $target - ($line?->stok_dikurangi ?? 0);
            if ($target > 0 && ($part->status !== 'aktif' || ! in_array($part->jenis_kendaraan, [$order->kendaraan->jenis_kendaraan, 'semua']))) {
                $this->invalid('Pilih sparepart aktif yang sesuai dengan jenis kendaraan.');
            }
            if ($delta > $part->stok) {
                $this->invalid('Stok sparepart tidak cukup. Muat ulang untuk melihat stok terbaru.');
            }
            $price = $line?->harga_satuan ?? $part->harga;
            $subtotal = ServisBookingService::cents((string) $price) * $target;
            if ($subtotal < 0 || $subtotal > 999999999999 || $target > 100000) {
                $this->invalid('Jumlah atau subtotal sparepart melebihi batas.');
            }
            $newStock = $part->stok - $delta;
            if ($newStock < 0 || $newStock > 2147483647) {
                $this->invalid('Nilai stok tidak valid.');
            }
            $part->stok = $newStock;
            $part->save();
            if ($target === 0) {
                $line->delete();
            } else {
                $line ??= $order->detailServis()->make();
                $line->forceFill(['id_sparepart' => $part->id_sparepart, 'jumlah' => $target, 'stok_dikurangi' => $target,
                    'nama_sparepart_snapshot' => $line->nama_sparepart_snapshot ?: $part->nama_sparepart,
                    'keterangan' => $line->keterangan ?: $part->nama_sparepart, 'harga_satuan' => $price,
                    'subtotal' => intdiv($subtotal, 100).'.'.str_pad((string) ($subtotal % 100), 2, '0', STR_PAD_LEFT)])->save();
            }
            app(ServiceTotalService::class)->recalculateLocked($order);
        }, 3);
    }

    public function restoreForCancellationLocked(Servis $order): void
    {
        // Service is already locked. Lock shared inventory in ascending ID order across orders.
        $lines = $order->detailServis()->where('stok_dikurangi', '>', 0)->orderBy('id_sparepart')->lockForUpdate()->get();
        foreach ($lines as $line) {
            $part = Sparepart::whereKey($line->id_sparepart)->lockForUpdate()->firstOrFail();
            if ($part->stok + $line->stok_dikurangi > 2147483647) {
                $this->invalid('Stok pengembalian melebihi batas.');
            }
            $part->stok += $line->stok_dikurangi;
            $part->save();
            $line->stok_dikurangi = 0;
            $line->save();
        }
        // Keep cancelled historical item/price snapshots, but release their inventory reservations.
        if ($lines->isNotEmpty()) {
            app(ServiceTotalService::class)->recalculateLocked($order);
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['sparepart' => $message]);
    }
}
