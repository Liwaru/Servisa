<?php

namespace App\Services;

use App\Support\OrderDisplay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class OwnerReportService
{
    public const TITLES = ['pendapatan' => 'Laporan Pendapatan', 'pelanggan' => 'Laporan Pelanggan', 'servis' => 'Laporan Servis'];

    private const SERVICE_DATE = 'COALESCE(s.tanggal_servis, s.created_at)';

    private function serviceBase(): Builder
    {
        return DB::table('servis as s')->join('users as u', 'u.id_user', '=', 's.id_pelanggan')
            ->join('kendaraan as k', 'k.id_kendaraan', '=', 's.id_kendaraan')->where('u.level', 1)->where('u.data_origin', 'operational')->where('s.data_origin', 'operational');
    }

    private function revenueBase(): Builder
    {
        return $this->serviceBase()->join('pembayaran as p', 'p.id_servis', '=', 's.id_servis')
            ->whereIn('p.metode', ['cash', 'midtrans'])->where('p.status', 'berhasil')->where('s.status_pembayaran', 'sudah_dibayar')
            ->where('s.status_servis', '!=', 'dibatalkan')->where('p.is_simulation', false)
            ->whereNotNull('p.tanggal_bayar')->where('p.jumlah', '>', 0)
            ->where(fn ($q) => $q->where(fn ($legacy) => $legacy->whereNull('p.midtrans_order_id')->where('p.metode', '!=', 'midtrans'))
                ->orWhereNotNull('p.verified_at'));
    }

    private function search(Builder $query, array $columns, string $search): Builder
    {
        if ($search !== '') {
            $query->where(function ($q) use ($columns, $search) {
                foreach ($columns as $column) {
                    $q->orWhere($column, 'like', '%'.$search.'%');
                }
            });
        }

        return $query;
    }

    public function base(string $type, OwnerReportFilter $filter): Builder
    {
        if ($type === 'pelanggan') {
            $query = DB::table('users as u')->where('u.level', 1)->where('u.data_origin', 'operational')
                ->where('u.created_at', '<', $filter->end->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s'));

            return $this->search($query, ['u.nama_lengkap', 'u.username', 'u.no_hp', 'u.email'], $filter->search);
        }
        $query = $type === 'pendapatan' ? $this->revenueBase() : $this->serviceBase();
        $filter->scope($query, $type === 'pendapatan' ? 'p.tanggal_bayar' : DB::raw(self::SERVICE_DATE));

        return $this->search($query, ['s.kode_servis', 'u.nama_lengkap', 'u.username', 'k.merk', 'k.model', 'k.no_polisi'], $filter->search);
    }

    public function summary(string $type, OwnerReportFilter $filter): array
    {
        $q = $this->base($type, $filter);
        if ($type === 'pendapatan') {
            $r = $q->selectRaw("COALESCE(SUM(p.jumlah),0) total, COUNT(*) count, COALESCE(AVG(p.jumlah),0) average, COALESCE(SUM(CASE WHEN p.metode='cash' THEN p.jumlah ELSE 0 END),0) cash, COALESCE(SUM(CASE WHEN p.metode='midtrans' THEN p.jumlah ELSE 0 END),0) midtrans")->first();

            return ['Total Pendapatan' => (float) $r->total, 'Transaksi Berhasil' => $r->count, 'Rata-rata Transaksi' => (float) $r->average, 'Cash' => (float) $r->cash, 'Midtrans' => (float) $r->midtrans];
        }
        if ($type === 'servis') {
            $r = $q->selectRaw("COUNT(*) total, SUM(CASE WHEN s.status_servis IN ('selesai_servis','selesai') THEN 1 ELSE 0 END) completed, SUM(CASE WHEN s.status_servis NOT IN ('selesai_servis','selesai','dibatalkan') THEN 1 ELSE 0 END) active, SUM(CASE WHEN s.status_servis='dibatalkan' THEN 1 ELSE 0 END) cancelled, SUM(CASE WHEN s.jenis_servis='bengkel' THEN 1 ELSE 0 END) workshop, SUM(CASE WHEN s.jenis_servis='panggilan' THEN 1 ELSE 0 END) callout")->first();

            return ['Total Servis' => (int) $r->total, 'Servis Selesai' => (int) $r->completed, 'Servis Aktif' => (int) $r->active, 'Servis Dibatalkan' => (int) $r->cancelled, 'Bengkel' => (int) $r->workshop, 'Panggilan' => (int) $r->callout];
        }
        $services = $filter->scope($this->serviceBase(), DB::raw(self::SERVICE_DATE))->whereIn('u.id_user', (clone $q)->select('u.id_user'));

        return ['Total Pelanggan Terdaftar' => (clone $q)->count(), 'Pelanggan Aktif' => (clone $services)->distinct()->count('u.id_user'),
            'Pelanggan Baru' => $filter->scope(clone $q, 'u.created_at')->count(), 'Total Servis Pelanggan' => $services->count()];
    }

    public function rows(string $type, OwnerReportFilter $f): Builder
    {
        $q = $this->base($type, $f);
        if ($type === 'pelanggan') {
            $services = $f->scope(DB::table('servis as s')->where('s.data_origin', 'operational'), DB::raw(self::SERVICE_DATE))->selectRaw('s.id_pelanggan, COUNT(*) service_count, MAX('.self::SERVICE_DATE.') last_service')->groupBy('s.id_pelanggan');
            $paid = $f->scope($this->revenueBase(), 'p.tanggal_bayar')->selectRaw('s.id_pelanggan, SUM(p.jumlah) paid_total')->groupBy('s.id_pelanggan');
            $vehicles = DB::table('kendaraan')->selectRaw('id_pelanggan, COUNT(*) vehicle_count')->groupBy('id_pelanggan');

            return $q->leftJoinSub($services, 'sc', 'sc.id_pelanggan', '=', 'u.id_user')->leftJoinSub($paid, 'pc', 'pc.id_pelanggan', '=', 'u.id_user')
                ->leftJoinSub($vehicles, 'vc', 'vc.id_pelanggan', '=', 'u.id_user')
                ->selectRaw("u.id_user, COALESCE(NULLIF(u.nama_lengkap,''),u.username) customer, u.username, u.no_hp, u.email, COALESCE(vc.vehicle_count,0) vehicle_count, COALESCE(sc.service_count,0) service_count, COALESCE(pc.paid_total,0) paid_total, sc.last_service")
                ->orderBy('u.id_user', 'desc');
        }
        $q->selectRaw("s.id_servis, s.kode_servis, COALESCE(NULLIF(u.nama_lengkap,''),u.username) customer, k.merk, k.model, k.no_polisi");
        if ($type === 'pendapatan') {
            return $q->addSelect(['p.tanggal_bayar', 'p.metode', 'p.payment_channel', 'p.jumlah', 'p.status'])->orderByDesc('p.tanggal_bayar')->orderByDesc('p.id_pembayaran');
        }
        $latest = DB::table('penugasan_mekanik')->selectRaw('id_servis, MAX(id_penugasan) latest_id')->groupBy('id_servis');

        return $q->leftJoinSub($latest, 'latest', 'latest.id_servis', '=', 's.id_servis')
            ->leftJoin('penugasan_mekanik as pm', 'pm.id_penugasan', '=', 'latest.latest_id')->leftJoin('users as m', 'm.id_user', '=', 'pm.id_mekanik')
            ->selectRaw(self::SERVICE_DATE." service_date, COALESCE(NULLIF(m.nama_lengkap,''),m.username) mechanic")
            ->addSelect(['s.jenis_servis', 's.status_servis', 's.status_pembayaran', 's.total_biaya'])->orderByRaw(self::SERVICE_DATE.' DESC')->orderByDesc('s.id_servis');
    }

    private function bucketExpression(string $column, string $group): string
    {
        // Stored application timestamps are UTC; bucket boundaries use WIB without MySQL timezone tables.
        if (DB::getDriverName() === 'sqlite') {
            $day = "date($column, '+7 hours')";

            return match ($group) {
                'weekly' => "date($day, '-' || ((CAST(strftime('%w',$day) AS INTEGER)+6)%7) || ' days')",
                'monthly' => "strftime('%Y-%m-01',$day)", 'yearly' => "strftime('%Y-01-01',$day)", default => $day,
            };
        }
        $day = "DATE(DATE_ADD($column, INTERVAL 7 HOUR))";

        return match ($group) {
            'weekly' => "DATE_SUB($day, INTERVAL WEEKDAY($day) DAY)",
            'monthly' => "DATE_FORMAT($day,'%Y-%m-01')", 'yearly' => "DATE_FORMAT($day,'%Y-01-01')", default => $day,
        };
    }

    private function buckets(Builder $q, string $date, string $metric, OwnerReportFilter $f): array
    {
        return $q->selectRaw($this->bucketExpression($date, $f->group).' bucket, '.$metric.' value')->groupBy('bucket')->pluck('value', 'bucket')->all();
    }

    public function chart(string $type, OwnerReportFilter $f): array
    {
        $q = $this->base($type, $f);
        if ($type === 'pendapatan') {
            $series = ['Pendapatan' => $this->buckets($q, 'p.tanggal_bayar', 'SUM(p.jumlah)', $f)];
        } elseif ($type === 'servis') {
            $series = ['Total Servis' => $this->buckets(clone $q, self::SERVICE_DATE, 'COUNT(*)', $f), 'Servis Selesai' => $this->buckets($q->whereIn('s.status_servis', ['selesai_servis', 'selesai']), self::SERVICE_DATE, 'COUNT(*)', $f)];
        } else {
            $active = $f->scope($this->serviceBase(), DB::raw(self::SERVICE_DATE))->whereIn('u.id_user', (clone $q)->select('u.id_user'));
            $series = ['Pelanggan Baru' => $this->buckets($f->scope($q, 'u.created_at'), 'u.created_at', 'COUNT(*)', $f), 'Pelanggan Aktif' => $this->buckets($active, self::SERVICE_DATE, 'COUNT(DISTINCT u.id_user)', $f)];
        }
        $cursor = match ($f->group) {
            'weekly' => $f->start->startOfWeek(), 'monthly' => $f->start->startOfMonth(), 'yearly' => $f->start->startOfYear(), default => $f->start
        };
        $labels = [];
        $keys = [];
        while ($cursor <= $f->end) {
            $keys[] = $cursor->toDateString();
            $labels[] = $cursor->locale('id')->translatedFormat(match ($f->group) {
                'monthly' => 'M Y', 'yearly' => 'Y', default => 'j M Y'
            });
            $cursor = match ($f->group) {
                'weekly' => $cursor->addWeek(), 'monthly' => $cursor->addMonth(), 'yearly' => $cursor->addYear(), default => $cursor->addDay()
            };
        }
        $out = [];
        foreach ($series as $name => $values) {
            $out[] = ['name' => $name, 'values' => array_map(fn ($key) => (float) ($values[$key] ?? 0), $keys)];
        }

        return ['labels' => $labels, 'keys' => $keys, 'series' => $out, 'money' => $type === 'pendapatan'];
    }

    public function columns(string $type): array
    {
        return match ($type) {
            'pendapatan' => ['Tanggal Pembayaran', 'Kode Servis', 'Pelanggan', 'Kendaraan', 'Metode', 'Channel', 'Total', 'Status'],
            'pelanggan' => ['Nama Pelanggan', 'Username / No HP', 'Email', 'Kendaraan', 'Servis Periode', 'Transaksi Lunas (Rp)', 'Servis Terakhir Periode'],
            default => ['Tanggal Servis', 'Kode Servis', 'Pelanggan', 'Kendaraan', 'Jenis Servis', 'Mekanik', 'Status Servis', 'Status Pembayaran', 'Total Biaya'],
        };
    }

    public function cells(string $type, object $r): array
    {
        $date = fn ($value) => $value ? CarbonImmutable::parse($value, 'UTC')->setTimezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y H:i').' WIB' : '—';
        if ($type === 'pelanggan') {
            return [$r->customer, $r->username.' / '.$r->no_hp, $r->email ?: '—', (int) $r->vehicle_count, (int) $r->service_count, (float) $r->paid_total, $date($r->last_service)];
        }
        $common = [$r->kode_servis, $r->customer, $r->merk.' '.$r->model.' / '.$r->no_polisi];

        return $type === 'pendapatan' ? [$date($r->tanggal_bayar), ...$common, strtoupper($r->metode), $r->payment_channel ?: '—', (float) $r->jumlah, 'Berhasil']
            : [$date($r->service_date), ...$common, OrderDisplay::kind($r->jenis_servis), $r->mechanic ?: 'Belum ditugaskan', OrderDisplay::status($r->status_servis), OrderDisplay::payment($r->status_pembayaran), (float) $r->total_biaya];
    }

    public function moneyColumn(string $type): int
    {
        return ['pendapatan' => 6, 'pelanggan' => 5, 'servis' => 8][$type];
    }

    public function moneyMetric(string $label): bool
    {
        return in_array($label, ['Total Pendapatan', 'Rata-rata Transaksi', 'Cash', 'Midtrans'], true);
    }
}
