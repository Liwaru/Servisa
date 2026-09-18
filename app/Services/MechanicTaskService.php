<?php

namespace App\Services;

use App\Models\PenugasanMekanik;
use App\Models\Servis;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MechanicTaskService
{
    public const FILTERS = ['semua' => 'Semua', 'perlu_diterima' => 'Perlu Diterima', 'aktif' => 'Aktif', 'selesai' => 'Selesai'];

    public const ACTIONS = [
        'menuju_lokasi' => ['Mulai Perjalanan', 'Mekanik sedang menuju lokasi.'],
        'tiba_di_lokasi' => ['Saya Sudah Tiba', 'Mekanik telah tiba di lokasi.'],
        'pemeriksaan' => ['Mulai Pemeriksaan', 'Pemeriksaan kendaraan dimulai.'],
        'dalam_perbaikan' => ['Mulai Servis', 'Servis kendaraan sedang berlangsung.'],
        'selesai_servis' => ['Selesaikan Servis', 'Servis kendaraan telah selesai.'],
    ];

    public function owned(User $user)
    {
        abort_unless($user->level === 2 && $user->status_akun === 'aktif', 403);

        // A superseded assignment must not expose the current customer's work to a former mechanic.
        return PenugasanMekanik::where('id_mekanik', $user->id_user)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('penugasan_mekanik as newer')
            ->whereColumn('newer.id_servis', 'penugasan_mekanik.id_servis')->whereColumn('newer.id_penugasan', '>', 'penugasan_mekanik.id_penugasan'));
    }

    public function listing(User $user, string $filter, string $search)
    {
        $query = $this->owned($user)->with(['servis.pelanggan', 'servis.kendaraan']);
        if ($filter === 'perlu_diterima') {
            $query->where('status', 'ditugaskan')->whereHas('servis', fn ($q) => $q->where('status_servis', 'mekanik_ditugaskan'));
        }
        if ($filter === 'aktif') {
            $query->where('status', 'diterima')->whereHas('servis', fn ($q) => $q->whereNotIn('status_servis', ['selesai_servis', 'selesai', 'dibatalkan']));
        }
        if ($filter === 'selesai') {
            $query->where('status', 'selesai');
        }
        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->whereHas('servis', fn ($q) => $q->where(fn ($q) => $q->where('kode_servis', 'like', $term)
                ->orWhereHas('pelanggan', fn ($p) => $p->where('nama_lengkap', 'like', $term)->orWhere('username', 'like', $term))
                ->orWhereHas('kendaraan', fn ($v) => $v->where('merk', 'like', $term)->orWhere('model', 'like', $term)->orWhere('no_polisi', 'like', $term))));
        }

        return $query->orderByRaw("CASE WHEN status != 'selesai' AND EXISTS (SELECT 1 FROM servis WHERE servis.id_servis = penugasan_mekanik.id_servis AND servis.status_servis NOT IN ('selesai_servis', 'selesai', 'dibatalkan')) THEN 0 ELSE 1 END")
            ->orderByDesc('tanggal_ditugaskan')->orderByDesc('id_penugasan')->paginate(12)->withQueryString();
    }

    public function stats(User $user): array
    {
        $query = $this->owned($user);
        $active = (clone $query)->where('status', '!=', 'selesai')->whereHas('servis', fn ($q) => $q->whereNotIn('status_servis', ['selesai_servis', 'selesai', 'dibatalkan']));
        $start = now('Asia/Jakarta')->startOfDay()->setTimezone(config('app.timezone'));
        $end = now('Asia/Jakarta')->endOfDay()->setTimezone(config('app.timezone'));

        return [
            ['clipboard-list', 'Tugas Aktif', (clone $active)->count()],
            ['calendar-days', 'Menunggu Diterima', (clone $active)->where('status', 'ditugaskan')->count()],
            ['wrench', 'Sedang Berjalan', (clone $active)->where('status', 'diterima')->count()],
            ['circle-check', 'Selesai Hari Ini', (clone $query)->where('status', 'selesai')->whereBetween('tanggal_selesai', [$start, $end])->count()],
        ];
    }

    public function detail(User $user, int $id): PenugasanMekanik
    {
        return $this->owned($user)->with(['servis.pelanggan', 'servis.kendaraan', 'servis.detailServis.layanan', 'servis.detailServis.sparepart',
            'servis.riwayatStatus' => fn ($q) => $q->orderBy('waktu')->orderBy('id_riwayat'), 'servis.riwayatStatus.user',
        ])->findOrFail($id);
    }

    public static function next(PenugasanMekanik $task): ?string
    {
        if ($task->status !== 'diterima') {
            return null;
        }

        return match ($task->servis->status_servis) {
            'mekanik_ditugaskan' => $task->servis->jenis_servis === 'bengkel' ? 'pemeriksaan' : 'menuju_lokasi',
            'menuju_lokasi' => $task->servis->jenis_servis === 'panggilan' ? 'tiba_di_lokasi' : null,
            'tiba_di_lokasi' => $task->servis->jenis_servis === 'panggilan' ? 'pemeriksaan' : null,
            'pemeriksaan' => 'dalam_perbaikan', 'dalam_perbaikan' => 'selesai_servis', default => null,
        };
    }

    private function locked(User $user, int $id, callable $callback): void
    {
        $reference = $this->owned($user)->findOrFail($id);
        DB::transaction(function () use ($user, $id, $reference, $callback) {
            // Same lock order as admin assignment: service, mechanic, assignment.
            $order = Servis::whereKey($reference->id_servis)->lockForUpdate()->firstOrFail();
            $mechanic = User::whereKey($user->id_user)->lockForUpdate()->firstOrFail();
            $task = $this->owned($mechanic)->whereKey($id)->lockForUpdate()->firstOrFail();
            $task->setRelation('servis', $order);
            if (in_array($order->status_servis, ['selesai_servis', 'selesai', 'dibatalkan']) || $task->status === 'selesai') {
                $this->invalid('Tugas sudah ditutup atau dibatalkan dan hanya dapat dilihat.');
            }
            $callback($task, $order);
        }, 3);
    }

    public function accept(User $user, int $id): void
    {
        $this->locked($user, $id, function ($task, $order) use ($user) {
            if ($task->status !== 'ditugaskan' || $order->status_servis !== 'mekanik_ditugaskan') {
                $this->invalid('Tugas sudah diterima atau status penugasan telah berubah.');
            }
            $task->forceFill(['status' => 'diterima'])->save();
            // Separate acceptance event, not a replay of the admin assignment note.
            $this->timeline($order, $user, 'Tugas diterima oleh mekanik.');
        });
    }

    public function update(User $user, int $id, string $target, array $input): void
    {
        $this->locked($user, $id, function ($task, $order) use ($user, $target, $input) {
            if ($task->status !== 'diterima') {
                $this->invalid('Terima tugas sebelum memperbarui pekerjaan.');
            }
            if ($target === 'catatan') {
                if (! in_array($order->status_servis, ['pemeriksaan', 'dalam_perbaikan']) || ($input['expected_status'] ?? null) !== $order->status_servis) {
                    $this->invalid('Tahap servis telah berubah. Muat ulang sebelum menyimpan catatan.');
                }
            } elseif (self::next($task) !== $target) {
                $this->invalid('Urutan status tidak valid atau tindakan ini sudah diproses.');
            }
            $fields = Validator::make($input, ['hasil_pemeriksaan' => ['sometimes', 'nullable', 'string', 'max:5000'], 'catatan_mekanik' => ['sometimes', 'nullable', 'string', 'max:5000']])->validate();
            if ($fields && ! in_array($order->status_servis, ['pemeriksaan', 'dalam_perbaikan'])) {
                $this->invalid('Catatan hanya dapat diisi selama pemeriksaan/perbaikan.');
            }
            foreach ($fields as $key => $value) {
                $order->{$key} = trim((string) $value) ?: null;
            }
            if (in_array($target, ['dalam_perbaikan', 'selesai_servis']) && ! filled($order->hasil_pemeriksaan)) {
                throw ValidationException::withMessages(['hasil_pemeriksaan' => 'Hasil pemeriksaan wajib diisi sebelum melanjutkan.']);
            }
            if ($target === 'selesai_servis' && ! filled($order->catatan_mekanik)) {
                throw ValidationException::withMessages(['catatan_mekanik' => 'Catatan tindakan dan kondisi kendaraan wajib diisi sebelum selesai.']);
            }
            if ($target !== 'catatan') {
                $order->status_servis = $target;
            }
            if ($target === 'selesai_servis') {
                app(ServiceTotalService::class)->recalculateLocked($order);
                $order->tanggal_selesai = now();
                $task->forceFill(['status' => 'selesai', 'tanggal_selesai' => now()])->save();
            }
            $order->save();
            if ($target !== 'catatan') {
                $this->timeline($order, $user, self::ACTIONS[$target][1]);
            }
        });
    }

    private function timeline(Servis $order, User $user, string $note): void
    {
        $order->riwayatStatus()->make()->forceFill(['id_user' => $user->id_user, 'status' => $order->status_servis, 'catatan' => $note, 'waktu' => now()])->save();
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['action' => $message]);
    }
}
