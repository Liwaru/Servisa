<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class ServisaDevelopmentDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Development data hanya untuk environment local/testing.');
        }

        DB::transaction(function (): void {
            $customers = $this->users(1, 3, 'pelanggan');
            $mechanics = $this->users(2, 3, 'mekanik');
            $admin = $this->users(3, 1, 'admin')[0];
            $vehicles = [];
            foreach ([
                [0, 'mobil', 'Toyota', 'Avanza', 'BP 1234 HH', '2022', 'Putih'],
                [0, 'mobil', 'Honda', 'Brio', 'BP 5678 AA', '2021', 'Merah'],
                [1, 'mobil', 'Mitsubishi', 'Xpander', 'BP 2468 XY', '2023', 'Hitam'],
                [1, 'motor', 'Yamaha', 'NMAX', 'BP 7788 NM', '2022', 'Hitam'],
                [2, 'motor', 'Honda', 'Vario', 'BP 3344 VR', '2021', 'Putih'],
                [2, 'mobil', 'Toyota', 'Innova', 'BP 9988 IN', '2020', 'Abu-abu'],
            ] as [$owner, $type, $brand, $model, $plate, $year, $color]) {
                $existing = DB::table('kendaraan')->where('no_polisi', $plate)->first();
                if ($existing && ($existing->id_pelanggan != $customers[$owner] || $existing->merk !== $brand || $existing->model !== $model)) {
                    throw new RuntimeException("Kendaraan existing konflik: {$plate}; tidak diubah.");
                }
                $vehicles[] = $existing?->id_kendaraan ?? DB::table('kendaraan')->insertGetId([
                    'id_pelanggan' => $customers[$owner], 'jenis_kendaraan' => $type,
                    'merk' => $brand, 'model' => $model, 'no_polisi' => $plate,
                    'tahun' => $year, 'warna' => $color,
                    'created_at' => '2026-08-15 08:00:00', 'updated_at' => '2026-08-15 08:00:00',
                ], 'id_kendaraan');
            }

            // Fixed fixture dates keep reruns deterministic. Detail rows before repair are estimates.
            $cases = [
                [0, 'panggilan', 'menuju_lokasi', '2026-09-09 09:00', 'Jl. Engku Putri, Batam Centre', 75000, 0, 'Mobil sulit distarter pagi hari.', [['layanan', 'Pemeriksaan Kelistrikan Mobil', 1]], null, null],
                [1, 'bengkel', 'selesai', '2026-09-04 09:00', null, 0, 0, 'Penggantian oli berkala 40.000 km.', [['layanan', 'Ganti Oli Mobil', 1], ['sparepart', 'Oli Mesin Mobil 1 Liter', 4], ['sparepart', 'Filter Oli Mobil', 1]], ['qris', 'qris', 'berhasil'], 'Oli mesin dan filter sudah waktunya diganti.'],
                [0, 'bengkel', 'dibatalkan', '2026-09-02 10:00', null, 0, null, 'Pemeriksaan mesin; pelanggan membatalkan karena jadwal berubah.', [['layanan', 'Pemeriksaan Mesin Mobil', 1]], null, null],
                [2, 'panggilan', 'menunggu', '2026-09-12 10:00', 'Komplek Nagoya Hill, Nagoya', 100000, null, 'Mesin terasa kurang bertenaga; meminta pemeriksaan.', [['layanan', 'Pemeriksaan Mesin Mobil', 1]], null, null],
                [3, 'bengkel', 'dalam_perbaikan', '2026-09-09 08:00', null, 0, 1, 'CVT bergetar saat akselerasi dari posisi diam.', [['layanan', 'Servis CVT Motor', 1], ['sparepart', 'V-Belt Motor Matic', 1], ['sparepart', 'Oli Gardan Motor Matic', 1]], ['cash', 'cash', 'menunggu'], 'V-belt aus dan ruang CVT kotor.'],
                [4, 'panggilan', 'selesai', '2026-08-22 09:00', 'Baloi Indah, Baloi', 50000, 1, 'Rem depan berbunyi dan kurang pakem.', [['layanan', 'Servis Rem Motor', 1], ['sparepart', 'Kampas Rem Motor', 1]], ['e_wallet', 'gopay', 'berhasil'], 'Kampas rem depan tipis dan perlu diganti.'],
                [5, 'panggilan', 'mekanik_ditugaskan', '2026-09-10 10:00', 'Bengkong Laut, Bengkong', 75000, 2, 'Mesin tidak stabil saat langsam; jadwal pemeriksaan besok.', [['layanan', 'Pemeriksaan Mesin Mobil', 1]], null, null],
                [5, 'panggilan', 'selesai_servis', '2026-09-08 09:00', 'Jl. Letjen Suprapto, Batu Aji', 100000, 2, 'Ban belakang bocor terkena paku.', [['layanan', 'Tambal Ban Mobil', 1]], ['qris', 'qris', 'menunggu'], 'Kebocoran kecil akibat paku; ban masih layak pakai.'],
            ];

            foreach ($cases as $index => [$vehicle, $kind, $status, $date, $address, $fee, $mechanic, $complaint, $items, $payment, $diagnosis]) {
                $code = sprintf('SV-20260909-%03d', $index + 1);
                // Preserve complete existing orders, including later operational changes.
                if (DB::table('servis')->where('kode_servis', $code)->exists()) {
                    continue;
                }
                $owner = DB::table('kendaraan')->where('id_kendaraan', $vehicles[$vehicle])->value('id_pelanggan');
                $start = CarbonImmutable::parse($date);
                if ($start->greaterThan(CarbonImmutable::parse('2026-09-09 23:59'))) {
                    $start = CarbonImmutable::parse('2026-09-09 08:00');
                }
                $timeline = ['menunggu'];
                if ($status === 'dibatalkan') {
                    $timeline[] = 'dibatalkan';
                } elseif ($status !== 'menunggu') {
                    $flow = ['diterima', 'mekanik_ditugaskan'];
                    if ($kind === 'panggilan') {
                        array_push($flow, 'menuju_lokasi', 'tiba_di_lokasi');
                    }
                    array_push($flow, 'pemeriksaan', 'dalam_perbaikan', 'selesai_servis', 'selesai');
                    foreach ($flow as $step) {
                        $timeline[] = $step;
                        if ($step === $status) {
                            break;
                        }
                    }
                }
                $end = $start->addMinutes((count($timeline) - 1) * 25);
                $stamps = ['created_at' => $start, 'updated_at' => $end];
                $id = DB::table('servis')->insertGetId([
                    'data_origin' => 'demo', 'kode_servis' => $code, 'id_pelanggan' => $owner, 'id_kendaraan' => $vehicles[$vehicle],
                    'jenis_servis' => $kind, 'keluhan' => $complaint, 'tanggal_servis' => $date,
                    'alamat_lokasi' => $address, 'latitude' => null, 'longitude' => null,
                    'biaya_panggilan' => $fee, 'total_biaya' => 0, 'status_servis' => $status,
                    'status_pembayaran' => ($payment[2] ?? null) === 'berhasil' ? 'sudah_dibayar' : 'belum_dibayar',
                    'hasil_pemeriksaan' => $diagnosis,
                    'catatan_mekanik' => $diagnosis ? ($status === 'dalam_perbaikan' ? 'Penggantian komponen sedang dikerjakan.' : 'Pekerjaan selesai, fungsi telah diuji dan normal.') : null,
                    'tanggal_selesai' => $status === 'selesai' ? $end : null,
                ] + $stamps, 'id_servis');
                foreach ($items as [$table, $name, $qty]) {
                    $catalog = DB::table($table)->where('nama_'.$table, $name)->where('status', 'aktif')->sole();
                    $vehicleType = DB::table('kendaraan')->where('id_kendaraan', $vehicles[$vehicle])->value('jenis_kendaraan');
                    if (! in_array($catalog->jenis_kendaraan, [$vehicleType, 'semua'], true)) {
                        throw new RuntimeException("Katalog tidak sesuai kendaraan: {$name}");
                    }
                    $cents = (int) round((float) $catalog->harga * 100);
                    DB::table('detail_servis')->insert([
                        'id_servis' => $id, 'id_layanan' => $table === 'layanan' ? $catalog->id_layanan : null,
                        'id_sparepart' => $table === 'sparepart' ? $catalog->id_sparepart : null,
                        'keterangan' => ($diagnosis ? '' : 'Estimasi: ').$name,
                        'jumlah' => $qty, 'harga_satuan' => $catalog->harga, 'subtotal' => $cents * $qty / 100,
                    ] + $stamps);
                }
                $total = DB::table('detail_servis')->where('id_servis', $id)->sum('subtotal') + $fee;
                DB::table('servis')->where('id_servis', $id)->update(['total_biaya' => $total]);
                if ($mechanic !== null) {
                    $finished = in_array($status, ['selesai_servis', 'selesai'], true);
                    $repairEnd = $start->addMinutes(array_search('selesai_servis', $timeline, true) * 25);
                    DB::table('penugasan_mekanik')->insert([
                        'id_servis' => $id, 'id_mekanik' => $mechanics[$mechanic], 'id_admin' => $admin,
                        'tanggal_ditugaskan' => $start->addMinutes(50),
                        'tanggal_selesai' => $finished ? $repairEnd : null,
                        'status' => $finished ? 'selesai' : ($status === 'mekanik_ditugaskan' ? 'ditugaskan' : 'diterima'),
                    ] + $stamps);
                }
                if ($payment) {
                    DB::table('pembayaran')->insert([
                        'id_servis' => $id, 'metode' => $payment[0], 'payment_channel' => $payment[1],
                        'jumlah' => $total, 'status' => $payment[2], 'is_simulation' => true,
                        'id_penerima' => $payment[2] === 'berhasil' ? $admin : null,
                        'tanggal_bayar' => $payment[2] === 'berhasil' ? $end : null,
                        'created_at' => $end, 'updated_at' => $end,
                    ]);
                }
                foreach ($timeline as $offset => $step) {
                    $actor = match ($step) {
                        'menunggu', 'dibatalkan' => $owner,
                        'diterima', 'mekanik_ditugaskan', 'selesai' => $admin,
                        default => $mechanics[$mechanic],
                    };
                    DB::table('riwayat_status')->insert([
                        'id_servis' => $id, 'id_user' => $actor, 'status' => $step,
                        'catatan' => $step === 'dibatalkan' ? 'Pelanggan membatalkan karena perubahan jadwal; estimasi tidak ditagihkan.' : 'Status servis: '.str_replace('_', ' ', $step).'.',
                        'waktu' => $start->addMinutes($offset * 25),
                    ]);
                }
            }
        });
    }

    private function users(int $level, int $minimum, string $role): array
    {
        $ids = User::where('level', $level)->where('status_akun', 'aktif')->orderBy('id_user')->limit($minimum)->pluck('id_user')->all();
        for ($number = 1; count($ids) < $minimum; $number++) {
            $username = 'dev_'.$role.'_'.$number;
            $phone = '089900'.str_pad((string) $level, 2, '0', STR_PAD_LEFT).str_pad((string) $number, 4, '0', STR_PAD_LEFT);
            if (User::where('username', $username)->orWhere('no_hp', $phone)->exists()) {
                continue;
            }
            $user = User::unguarded(fn () => User::firstOrCreate(['username' => $username], [
                'data_origin' => 'demo',
                'no_hp' => $phone, 'level' => $level, 'status_akun' => 'aktif',
                'password' => Hash::make('ServisaDev!2026'),
            ]));
            $ids[] = $user->id_user;
        }

        return $ids;
    }
}
