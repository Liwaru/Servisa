<?php

namespace App\Services;

use App\Models\Layanan;
use App\Models\Pembayaran;
use App\Models\RiwayatStatus;
use App\Models\Servis;
use App\Models\User;
use Carbon\CarbonInterface;

class CustomerDashboardData
{
    private const STATUS_LABELS = [
        'menunggu' => 'Menunggu Konfirmasi', 'diterima' => 'Pesanan Diterima',
        'mekanik_ditugaskan' => 'Mekanik Ditugaskan', 'menuju_lokasi' => 'Mekanik Dalam Perjalanan',
        'tiba_di_lokasi' => 'Mekanik Tiba di Lokasi', 'pemeriksaan' => 'Pemeriksaan Kendaraan',
        'dalam_perbaikan' => 'Servis Berlangsung', 'selesai_servis' => 'Servis Selesai',
        'selesai' => 'Selesai', 'dibatalkan' => 'Dibatalkan',
    ];

    private const STEP_INDEX = [
        'menunggu' => 0, 'diterima' => 0, 'mekanik_ditugaskan' => 1,
        'menuju_lokasi' => 2, 'tiba_di_lokasi' => 3, 'pemeriksaan' => 4,
        'dalam_perbaikan' => 4, 'selesai_servis' => 4, 'selesai' => 5,
    ];

    public function get(User $user): array
    {
        return [
            'navigation' => [
                ['beranda', 'house', 'Beranda'], ['pesan-servis', 'calendar-plus', 'Pesan Servis'],
                ['pesanan', 'clipboard-list', 'Pesanan Saya'], ['kendaraan', 'car-front', 'Kendaraan Saya'],
                ['pembayaran', 'credit-card', 'Pembayaran'], ['riwayat', 'history', 'Riwayat Servis'],
                ['notifikasi', 'bell', 'Notifikasi'], ['profil', 'user', 'Profil'],
            ],
            'stats' => $this->getStats($user),
            'activeOrder' => $this->getActiveOrder($user),
            'steps' => [
                ['clipboard-check', 'Pesanan Dibuat'], ['user-cog', 'Mekanik Ditugaskan'],
                ['car-front', 'Dalam Perjalanan'], ['map-pin', 'Tiba di Lokasi'],
                ['wrench', 'Servis Berlangsung'], ['circle-check', 'Selesai'],
            ],
            'vehicles' => $this->getVehicles($user),
            'services' => $this->getPopularServices(),
            'servicesTitle' => $this->hasPopularServices() ? 'Layanan Populer' : 'Layanan Tersedia',
            'serviceHistory' => $this->getRecentHistory($user),
            'notifications' => $this->getNotifications($user),
            'unreadCount' => app(CustomerNotificationService::class)->unreadCount($user),
            'bellNotifications' => app(CustomerNotificationService::class)->latest($user),
        ];
    }

    public function getStats(User $user): array
    {
        $active = $user->servis()->active()->count();
        $vehicles = $user->kendaraan()->count();
        $next = $user->servis()->active()->where('tanggal_servis', '>=', now())
            ->orderBy('tanggal_servis')->orderBy('id_servis')->first();
        $paid = Pembayaran::whereHas('servis', fn ($q) => $q->where('id_pelanggan', $user->id_user))
            ->where('status', 'berhasil')->where('is_simulation', false)->whereHas('servis', fn ($q) => $q->where('data_origin', 'operational')->whereHas('pelanggan', fn ($customer) => $customer->where('data_origin', 'operational')))->sum('jumlah');

        return [
            ['icon' => 'wrench', 'label' => 'Servis Aktif', 'value' => (string) $active, 'caption' => $active ? 'Sedang berlangsung' : 'Tidak ada servis aktif'],
            ['icon' => 'car-front', 'label' => 'Kendaraan Saya', 'value' => (string) $vehicles, 'caption' => $vehicles ? 'Total kendaraan' : 'Belum ada kendaraan'],
            ['icon' => 'calendar-days', 'label' => 'Jadwal Berikutnya', 'value' => $next ? $this->date($next->tanggal_servis) : 'Belum Ada', 'caption' => $next ? $this->time($next->tanggal_servis) : 'Belum ada jadwal'],
            ['icon' => 'receipt-text', 'label' => 'Total Pembayaran', 'value' => $this->rupiah($paid), 'caption' => 'Total pembayaran'],
        ];
    }

    public function getActiveOrder(User $user): ?array
    {
        $order = $user->servis()->active()->with([
            'kendaraan' => fn ($q) => $q->where('id_pelanggan', $user->id_user),
            'detailServis.layanan', 'penugasanMekanik.mekanik',
            'riwayatStatus' => fn ($q) => $q->orderBy('waktu')->orderBy('id_riwayat'),
        ])->orderByRaw("CASE WHEN status_servis NOT IN ('menunggu', 'diterima', 'mekanik_ditugaskan') THEN 0 ELSE 1 END")
            ->orderByDesc('tanggal_servis')->orderByDesc('created_at')->orderByDesc('id_servis')->first();
        if (! $order) {
            return null;
        }
        $current = self::STEP_INDEX[$order->status_servis] ?? 0;
        $visited = $order->riwayatStatus->map(fn ($event) => self::STEP_INDEX[$event->status] ?? null)->filter(fn ($step) => $step !== null);
        $states = [];
        foreach (range(0, 5) as $step) {
            $states[] = $step === $current ? 'current' : ($step < $current && $visited->contains($step) ? 'completed' : 'upcoming');
        }
        $assignment = $order->penugasanMekanik->sortByDesc('tanggal_ditugaskan')->first();

        return [
            'code' => $order->kode_servis, 'service' => $this->serviceTitle($order),
            'vehicle' => $this->vehicleName($order), 'plate' => $order->kendaraan?->no_polisi ?? '-',
            'vehicleType' => $order->kendaraan?->jenis_kendaraan,
            'date' => $this->date($order->tanggal_servis), 'time' => $this->time($order->tanggal_servis),
            'address' => $order->alamat_lokasi ?: ($order->jenis_servis === 'bengkel' ? 'Servisa Workshop' : 'Lokasi belum tersedia'),
            'status' => $this->statusLabel($order->status_servis), 'statusKey' => $order->status_servis,
            'currentStep' => $current, 'stepStates' => $states,
            'mechanic' => $assignment?->mekanik?->display_name,
        ];
    }

    public function getVehicles(User $user): array
    {
        return $user->kendaraan()->orderByDesc('created_at')->orderByDesc('id_kendaraan')->limit(2)->get()
            ->map(fn ($vehicle) => [
                'brand' => mb_strtoupper($vehicle->merk), 'name' => trim($vehicle->merk.' '.$vehicle->model),
                'type' => $vehicle->jenis_kendaraan,
                'plate' => $vehicle->no_polisi,
                'detail' => collect([$vehicle->tahun, $vehicle->warna])->filter()->implode(' · '),
            ])->all();
    }

    private function popularity()
    {
        return \Illuminate\Support\Facades\DB::table('detail_servis as d')
            ->join('servis as s', 's.id_servis', '=', 'd.id_servis')
            ->join('users as u', 'u.id_user', '=', 's.id_pelanggan')
            ->join('pembayaran as p', 'p.id_servis', '=', 's.id_servis')
            ->where('p.status', 'berhasil')->where('p.is_simulation', false)
            ->where('s.data_origin', 'operational')->where('u.data_origin', 'operational')
            ->where('s.status_servis', 'selesai')->whereNotNull('d.id_layanan')
            ->selectRaw('d.id_layanan, SUM(d.jumlah) usage_count')->groupBy('d.id_layanan');
    }

    public function hasPopularServices(): bool
    {
        return Layanan::where('status', 'aktif')->whereIn('id_layanan', $this->popularity()->select('d.id_layanan'))->exists();
    }

    public function getPopularServices(): array
    {
        $query = Layanan::where('status', 'aktif')->leftJoinSub($this->popularity(), 'popularity', 'popularity.id_layanan', '=', 'layanan.id_layanan');
        if ($this->hasPopularServices()) {
            $query->where('usage_count', '>', 0);
        }

        return $query->orderByDesc('usage_count')->orderBy('layanan.id_layanan')->limit(6)->get(['layanan.*'])
            ->map(fn ($service) => ['slug' => (string) $service->id_layanan, 'icon' => $this->serviceIcon($service->nama_layanan), 'name' => $service->nama_layanan])->all();
    }

    public function getRecentHistory(User $user): array
    {
        return $user->servis()->where('status_servis', 'selesai')->with([
            'kendaraan' => fn ($q) => $q->where('id_pelanggan', $user->id_user),
            'detailServis.layanan', 'pembayaran' => fn ($q) => $q->where('status', 'berhasil'),
        ])->orderByDesc('tanggal_selesai')->orderByDesc('created_at')->orderByDesc('id_servis')->limit(2)->get()
            ->map(fn ($order) => [
                'code' => $order->kode_servis, 'service' => $this->serviceTitle($order),
                'vehicle' => $this->vehicleName($order), 'plate' => $order->kendaraan?->no_polisi ?? '-',
                'vehicleType' => $order->kendaraan?->jenis_kendaraan,
                'date' => $this->date($order->tanggal_selesai ?? $order->created_at),
                'price' => $this->rupiah($order->total_biaya), 'status' => $this->statusLabel($order->status_servis),
                'paymentMethod' => $order->pembayaran?->metode,
            ])->all();
    }

    public function getNotifications(User $user): array
    {
        return app(CustomerNotificationService::class)->latest($user, 3)->map(fn ($notification) => [
            'id' => $notification->id_notifikasi, 'icon' => $notification->icon,
            'title' => $notification->judul, 'description' => $notification->pesan,
            'time' => $notification->created_at->locale('id')->diffForHumans(),
            'success' => in_array($notification->tipe, ['pembayaran', 'selesai', 'selesai_servis']),
        ])->all();
    }

    public function serviceTitle(Servis $order): string
    {
        $names = $order->detailServis->sortBy('id_detail')->map(fn ($detail) => $detail->layanan?->nama_layanan)->filter()->unique()->values();
        if ($names->isEmpty()) {
            return 'Servis Kendaraan';
        }

        return $names->count() > 2 ? $names->first().' + '.($names->count() - 1).' layanan lainnya' : $names->implode(' & ');
    }

    private function vehicleName(Servis $order): string
    {
        return $order->kendaraan ? trim($order->kendaraan->merk.' '.$order->kendaraan->model) : 'Kendaraan tidak tersedia';
    }

    private function statusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? 'Status belum tersedia';
    }

    private function rupiah(int|float|string $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }

    private function date(?CarbonInterface $date): string
    {
        return $date?->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y') ?? 'Belum dijadwalkan';
    }

    private function time(?CarbonInterface $date): string
    {
        return $date ? $date->copy()->timezone('Asia/Jakarta')->format('H:i').' WIB' : 'Jam belum tersedia';
    }

    public function serviceIcon(string $name): string
    {
        $name = mb_strtolower($name);

        return match (true) {
            str_contains($name, 'oli') => 'droplet', str_contains($name, 'rem') => 'disc-3',
            str_contains($name, 'ban') => 'circle-dot', str_contains($name, 'kelistrikan'), str_contains($name, 'aki') => 'battery-charging',
            str_contains($name, 'tune'), str_contains($name, 'cvt') => 'settings',
            default => 'wrench',
        };
    }
}
