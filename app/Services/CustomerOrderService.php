<?php

namespace App\Services;

use App\Models\Servis;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerOrderService
{
    public const FILTERS = [
        'semua' => [], 'menunggu' => ['menunggu'], 'diproses' => ['diterima', 'mekanik_ditugaskan'],
        'berlangsung' => ['menuju_lokasi', 'tiba_di_lokasi', 'pemeriksaan', 'dalam_perbaikan', 'selesai_servis'],
        'selesai' => ['selesai'], 'dibatalkan' => ['dibatalkan'],
    ];

    private function relations(User $user): array
    {
        return [
            'kendaraan' => fn ($query) => $query->where('id_pelanggan', $user->id_user),
            'detailServis.layanan', 'detailServis.sparepart', 'pembayaran.attempts',
            'penugasanMekanik' => fn ($query) => $query->orderByDesc('tanggal_ditugaskan')->orderByDesc('id_penugasan'),
            'penugasanMekanik.mekanik',
            'riwayatStatus' => fn ($query) => $query->orderBy('waktu')->orderBy('id_riwayat'),
        ];
    }

    public function listing(User $user, string $status, string $search): LengthAwarePaginator
    {
        $query = $user->servis()->with($this->relations($user));
        if (self::FILTERS[$status]) {
            $query->whereIn('status_servis', self::FILTERS[$status]);
        }
        if ($search !== '') {
            $query->where(function ($query) use ($search, $user) {
                $query->where('kode_servis', 'like', '%'.$search.'%')
                    ->orWhereHas('kendaraan', function ($vehicle) use ($search, $user) {
                        $vehicle->where('id_pelanggan', $user->id_user)->where(function ($fields) use ($search) {
                            $fields->where('merk', 'like', '%'.$search.'%')->orWhere('model', 'like', '%'.$search.'%')->orWhere('no_polisi', 'like', '%'.$search.'%');
                        });
                    });
            });
        }

        return $query->orderByDesc('created_at')->orderByDesc('id_servis')->paginate(10)->withQueryString();
    }

    public function detail(User $user, int $id): Servis
    {
        return $user->servis()->with($this->relations($user))->findOrFail($id);
    }

    public function cancel(User $user, int $id): void
    {
        abort_unless((int) $user->level === 1, 403);
        DB::transaction(function () use ($user, $id) {
            $order = $user->servis()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($order->status_servis !== 'menunggu') {
                throw ValidationException::withMessages(['cancel' => 'Pesanan hanya dapat dibatalkan saat masih menunggu konfirmasi.']);
            }
            app(SparepartUsageService::class)->restoreForCancellationLocked($order);
            $order->status_servis = 'dibatalkan';
            $order->save();
            $order->riwayatStatus()->make()->forceFill([
                'id_user' => $user->id_user, 'status' => 'dibatalkan',
                'catatan' => 'Pesanan dibatalkan oleh pelanggan.', 'waktu' => now(),
            ])->save();
        }, 3);
    }
}
