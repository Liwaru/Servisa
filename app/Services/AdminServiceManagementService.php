<?php

namespace App\Services;

use App\Models\PenugasanMekanik;
use App\Models\Servis;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AdminServiceManagementService
{
    public const FILTERS = [
        'semua' => [], 'menunggu' => ['menunggu'], 'perlu_mekanik' => ['diterima'],
        'berlangsung' => ['mekanik_ditugaskan', 'menuju_lokasi', 'tiba_di_lokasi', 'pemeriksaan', 'dalam_perbaikan', 'selesai_servis'],
        'selesai' => ['selesai'], 'dibatalkan' => ['dibatalkan'],
    ];

    public function listing(string $filter, string $search)
    {
        $query = Servis::with(['pelanggan', 'kendaraan']);
        if (self::FILTERS[$filter]) {
            $query->whereIn('status_servis', self::FILTERS[$filter]);
        }
        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $term = '%'.$search.'%';
                $query->where('kode_servis', 'like', $term)
                    ->orWhereHas('pelanggan', fn ($q) => $q->where('nama_lengkap', 'like', $term)->orWhere('username', 'like', $term)->orWhere('no_hp', 'like', $term))
                    ->orWhereHas('kendaraan', fn ($q) => $q->where('merk', 'like', $term)->orWhere('model', 'like', $term)->orWhere('no_polisi', 'like', $term));
            });
        }

        return $query->orderByRaw("CASE status_servis WHEN 'menunggu' THEN 0 WHEN 'diterima' THEN 1 WHEN 'mekanik_ditugaskan' THEN 2 WHEN 'menuju_lokasi' THEN 3 WHEN 'tiba_di_lokasi' THEN 4 WHEN 'pemeriksaan' THEN 5 WHEN 'dalam_perbaikan' THEN 6 WHEN 'selesai_servis' THEN 7 WHEN 'selesai' THEN 8 ELSE 9 END")
            ->orderBy('tanggal_servis')->orderBy('id_servis')->paginate(15)->withQueryString();
    }

    public function detail(int $id): Servis
    {
        return Servis::with(['pelanggan', 'kendaraan', 'detailServis.layanan', 'detailServis.sparepart', 'pembayaran',
            'penugasanMekanik' => fn ($q) => $q->orderByDesc('tanggal_ditugaskan')->orderByDesc('id_penugasan'),
            'penugasanMekanik.mekanik', 'riwayatStatus' => fn ($q) => $q->orderBy('waktu')->orderBy('id_riwayat'), 'riwayatStatus.user',
        ])->findOrFail($id);
    }

    public function mechanics()
    {
        return User::where('level', 2)->where('status_akun', 'aktif')
            ->withCount(['penugasanMekanik as active_jobs_count' => fn ($q) => $q->active()])
            ->orderBy('nama_lengkap')->orderBy('username')->get();
    }

    public function approve(User $admin, int $id): void
    {
        $this->authorize($admin);
        DB::transaction(function () use ($admin, $id) {
            $order = Servis::whereKey($id)->lockForUpdate()->firstOrFail();
            $this->requireStatus($order, ['menunggu']);
            $this->requireUnassigned($order);
            $this->transition($order, $admin, 'diterima', 'Pesanan diterima oleh admin.');
        }, 3);
    }

    public function reject(User $admin, int $id, string $reason): void
    {
        $this->authorize($admin);
        $reason = trim($reason);
        Validator::make(['alasan' => $reason], ['alasan' => 'required|string|max:1000'])->validate();
        DB::transaction(function () use ($admin, $id, $reason) {
            $order = Servis::whereKey($id)->lockForUpdate()->firstOrFail();
            $this->requireStatus($order, ['menunggu', 'diterima']);
            $this->requireUnassigned($order);
            if ($order->status_pembayaran !== 'belum_dibayar' || $order->pembayaran()->where('status', 'berhasil')->exists()) {
                throw ValidationException::withMessages(['action' => 'Pesanan sudah dibayar; pembatalan memerlukan proses pengembalian dana yang belum tersedia.']);
            }
            app(SparepartUsageService::class)->restoreForCancellationLocked($order);
            $this->transition($order, $admin, 'dibatalkan', $reason);
        }, 3);
    }

    public function assign(User $admin, int $id, int $mechanicId): void
    {
        $this->authorize($admin);
        DB::transaction(function () use ($admin, $id, $mechanicId) {
            // Same order lock serializes approval/cancellation/assignment on this booking.
            $order = Servis::whereKey($id)->lockForUpdate()->firstOrFail();
            $this->requireStatus($order, ['diterima']);
            $this->requireUnassigned($order);
            // Serialize capacity checks across DIFFERENT bookings for the same mechanic.
            $mechanic = User::whereKey($mechanicId)->lockForUpdate()->first();
            if (! $mechanic || $mechanic->level !== 2 || $mechanic->status_akun !== 'aktif') {
                throw ValidationException::withMessages(['id_mekanik' => 'Pilih mekanik dengan akun aktif.']);
            }
            $this->validateLocation($order);
            // Locking read sees assignments committed while waiting for the mechanic lock.
            $jobs = PenugasanMekanik::active()->where('id_mekanik', $mechanicId)->lockForUpdate()->get(['id_penugasan']);
            if ($jobs->count() >= config('servisa.mechanic_active_job_limit')) {
                throw ValidationException::withMessages(['id_mekanik' => 'Mekanik telah mencapai batas tugas aktif.']);
            }
            $order->penugasanMekanik()->make()->forceFill([
                'id_mekanik' => $mechanic->id_user, 'id_admin' => $admin->id_user,
                'tanggal_ditugaskan' => now(), 'status' => 'ditugaskan',
            ])->save();
            $this->transition($order, $admin, 'mekanik_ditugaskan', 'Mekanik '.$mechanic->display_name.' ditugaskan.');
        }, 3);
    }

    public function cancelWork(User $admin, int $id, string $reason): void
    {
        $this->authorize($admin);
        Validator::make(['alasan' => trim($reason)], ['alasan' => 'required|string|max:1000'])->validate();
        DB::transaction(function () use ($admin, $id, $reason) {
            $order = Servis::whereKey($id)->lockForUpdate()->firstOrFail();
            $this->requireStatus($order, ['mekanik_ditugaskan', 'menuju_lokasi', 'tiba_di_lokasi', 'pemeriksaan', 'dalam_perbaikan']);
            if ($order->status_pembayaran !== 'belum_dibayar' || $order->pembayaran()->where(fn ($q) => $q->where('status', 'berhasil')->orWhereHas('attempts', fn ($a) => $a->where('status', '!=', 'gagal')))->exists()) {
                throw ValidationException::withMessages(['action' => 'Servis dengan pembayaran aktif/lunas tidak dapat dibatalkan.']);
            }
            app(SparepartUsageService::class)->restoreForCancellationLocked($order);
            $this->transition($order, $admin, 'dibatalkan', trim($reason));
        }, 3);
    }

    private function authorize(User $admin): void
    {
        abort_unless($admin->level === 3, 403);
    }

    private function requireStatus(Servis $order, array $statuses): void
    {
        if (! in_array($order->status_servis, $statuses, true)) {
            throw ValidationException::withMessages(['action' => 'Status pesanan sudah berubah atau tidak mengizinkan tindakan ini. Muat ulang detail pesanan.']);
        }
    }

    private function requireUnassigned(Servis $order): void
    {
        if ($order->penugasanMekanik()->where('status', '!=', 'selesai')->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['action' => 'Pesanan sudah memiliki penugasan aktif. Penugasan ulang belum tersedia.']);
        }
    }

    public function validateLocation(Servis $order): void
    {
        if ($order->jenis_servis !== 'panggilan') {
            return;
        }
        if ($order->latitude === null || $order->longitude === null || trim((string) $order->alamat_lokasi) === '') {
            throw ValidationException::withMessages(['location' => 'Alamat dan koordinat panggilan harus lengkap sebelum penugasan.']);
        }
        // Validate current service area using existing pricing rules, without rewriting the booking quote.
        app(CallLocationService::class)->quote((float) $order->latitude, (float) $order->longitude);
    }

    private function transition(Servis $order, User $admin, string $status, string $note): void
    {
        $order->status_servis = $status;
        $order->save();
        $order->riwayatStatus()->make()->forceFill([
            'status' => $status, 'id_user' => $admin->id_user, 'catatan' => $note, 'waktu' => now(),
        ])->save();
    }
}
