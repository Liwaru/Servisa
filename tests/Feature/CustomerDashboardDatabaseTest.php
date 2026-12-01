<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CustomerDashboardData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerDashboardDatabaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 9, 9)->setTime(5, 0));
    }

    private function vehicle(User $user, string $plate = 'BP 1000 OWN'): int
    {
        return DB::table('kendaraan')->insertGetId([
            'id_pelanggan' => $user->id_user, 'jenis_kendaraan' => 'mobil', 'merk' => 'Toyota',
            'model' => 'Uji Database', 'no_polisi' => $plate, 'tahun' => '2023', 'warna' => 'Hitam',
            'created_at' => now(), 'updated_at' => now(),
        ], 'id_kendaraan');
    }

    private function order(User $user, int $vehicle, string $code, string $status, ?string $date = '2026-09-09 04:00:00'): int
    {
        return DB::table('servis')->insertGetId(['data_origin' => 'operational',
            'kode_servis' => $code, 'id_pelanggan' => $user->id_user, 'id_kendaraan' => $vehicle,
            'jenis_servis' => 'panggilan', 'keluhan' => 'Keluhan '.$code, 'tanggal_servis' => $date,
            'alamat_lokasi' => 'Alamat '.$code, 'status_servis' => $status, 'total_biaya' => 123456,
            'status_pembayaran' => $status === 'selesai' ? 'sudah_dibayar' : 'belum_dibayar',
            'tanggal_selesai' => $status === 'selesai' ? '2026-09-08 08:00:00' : null,
            'created_at' => now(), 'updated_at' => now(),
        ], 'id_servis');
    }

    private function detail(int $order, string $name): void
    {
        $id = DB::table('layanan')->insertGetId([
            'nama_layanan' => $name, 'kategori' => 'servis', 'jenis_kendaraan' => 'mobil', 'harga' => 123456, 'status' => 'aktif',
        ], 'id_layanan');
        DB::table('detail_servis')->insert([
            'id_servis' => $order, 'id_layanan' => $id, 'jumlah' => 1, 'harga_satuan' => 123456, 'subtotal' => 123456,
        ]);
    }

    private function event(int $order, User $user, string $status, string $time = '2026-09-09 04:30:00'): void
    {
        \App\Models\RiwayatStatus::forceCreate([
            'id_servis' => $order, 'id_user' => $user->id_user, 'status' => $status, 'catatan' => 'Catatan '.$order.' '.$status, 'waktu' => $time,
        ]);
    }

    private function payment(int $order, string $status, int $amount, ?string $date = null): void
    {
        \App\Models\Pembayaran::forceCreate([
            'id_servis' => $order, 'metode' => 'qris', 'payment_channel' => 'qris',
            'jumlah' => $amount, 'status' => $status, 'tanggal_bayar' => $date,
        ]);
    }

    public function test_customer_scoping_real_aggregates_history_and_notifications(): void
    {
        $owner = User::factory()->create(['data_origin' => 'operational', 'username' => 'pemilik_data', 'level' => 1]);
        $other = User::factory()->create(['data_origin' => 'operational', 'level' => 1]);
        $vehicle = $this->vehicle($owner);
        $this->vehicle($owner, 'BP 2000 OWN');
        $foreign = $this->vehicle($other, 'BP 9999 SECRET');
        $active = $this->order($owner, $vehicle, 'OWN-ACTIVE', 'menuju_lokasi');
        $done = $this->order($owner, $vehicle, 'OWN-DONE', 'selesai', '2026-09-08 06:00:00');
        $this->order($owner, $vehicle, 'OWN-NEXT', 'menunggu', '2026-09-10 08:00:00');
        $later = $this->order($owner, $vehicle, 'OWN-LATER', 'menunggu', '2026-09-12 08:00:00');
        $this->order($owner, $vehicle, 'OWN-CANCEL', 'dibatalkan', '2026-09-09 05:30:00');
        $this->order($owner, $vehicle, 'OWN-FUTURE-DONE', 'selesai', '2026-09-09 05:15:00');
        $secret = $this->order($other, $foreign, 'SECRET-ORDER', 'menuju_lokasi');
        $this->detail($active, 'Diagnosa aktual pelanggan');
        $this->detail($done, 'Perawatan selesai aktual');
        $this->payment($done, 'berhasil', 123456, '2026-08-10 08:00:00');
        $this->payment($active, 'menunggu', 700000);
        $this->payment($later, 'gagal', 800000);
        $this->payment($secret, 'berhasil', 999999, '2026-09-09 04:59:00');
        $this->event($active, $owner, 'menuju_lokasi');
        $this->event($secret, $other, 'menuju_lokasi', '2026-09-09 04:59:00');

        $response = $this->actingAs($owner)->get('/dashboard')->assertOk()
            ->assertSee('Halo, pemilik_data!')->assertSee('OWN-ACTIVE')->assertSee('Diagnosa aktual pelanggan')
            ->assertSee('Perawatan selesai aktual')->assertSee('Catatan '.$active.' menuju_lokasi')
            ->assertDontSee('SECRET-ORDER')->assertDontSee('BP 9999 SECRET')->assertDontSee('Catatan '.$secret.' menuju_lokasi')
            ->assertDontSee('Rp 999.999')->assertDontSee('Mode pratinjau')->assertDontSee('data contoh');
        $stats = $response->viewData('stats');
        $this->assertSame(['3', '2', '10 Sep 2026', 'Rp 123.456'], array_column($stats, 'value'));
        $this->assertSame('15:00 WIB', $stats[2]['caption']);
        $this->assertSame('Total pembayaran', $stats[3]['caption']);
        $this->assertSame('OWN-ACTIVE', $response->viewData('activeOrder')['code']);
        $this->assertContains('OWN-DONE', array_column($response->viewData('serviceHistory'), 'code'));
        $this->assertSame('Mekanik sedang dalam perjalanan', $response->viewData('notifications')[0]['title']);
        $this->assertSame('30 menit yang lalu', $response->viewData('notifications')[0]['time']);
    }

    public function test_empty_customer_never_receives_another_customers_data(): void
    {
        $owner = User::factory()->create(['data_origin' => 'operational', 'level' => 1]);
        $other = User::factory()->create(['data_origin' => 'operational', 'level' => 1]);
        $id = $this->order($other, $this->vehicle($other, 'BP 8888 PRIVATE'), 'PRIVATE-ONLY', 'selesai');
        $this->payment($id, 'berhasil', 500000, '2026-09-09 04:00:00');
        $this->event($id, $other, 'selesai');
        $response = $this->actingAs($owner)->get('/dashboard')->assertOk()
            ->assertSee('Belum Ada Servis Aktif')->assertSee('Belum Ada Kendaraan')->assertSee('Belum Ada Riwayat Servis')
            ->assertSee('Belum Ada Notifikasi')->assertSee('Belum ada jadwal')->assertSee('Rp 0')
            ->assertDontSee('PRIVATE-ONLY')->assertDontSee('BP 8888 PRIVATE')->assertDontSee('Mode pratinjau');
        $this->assertSame(['0', '0', 'Belum Ada', 'Rp 0'], array_column($response->viewData('stats'), 'value'));
        $this->assertNull($response->viewData('activeOrder'));
    }

    public static function timelineCases(): array
    {
        return [
            ['menunggu', 0], ['diterima', 0], ['mekanik_ditugaskan', 1], ['menuju_lokasi', 2],
            ['tiba_di_lokasi', 3], ['pemeriksaan', 4], ['dalam_perbaikan', 4], ['selesai_servis', 4],
        ];
    }

    #[DataProvider('timelineCases')]
    public function test_timeline_follows_each_real_active_status(string $status, int $step): void
    {
        $user = User::factory()->create(['data_origin' => 'operational', 'level' => 1]);
        $id = $this->order($user, $this->vehicle($user), 'TIMELINE', $status);
        $this->event($id, $user, 'menunggu', '2026-09-09 03:00:00');
        if ($step > 1) {
            $this->event($id, $user, 'mekanik_ditugaskan', '2026-09-09 03:30:00');
        }
        $this->event($id, $user, $status);
        $response = $this->actingAs($user)->get('/dashboard')->assertOk();
        $active = $response->viewData('activeOrder');
        $this->assertSame($step, $active['currentStep']);
        $this->assertSame('current', $active['stepStates'][$step]);
        if ($step > 0) {
            $this->assertSame('completed', $active['stepStates'][0]);
        }
        $this->assertSame('upcoming', $active['stepStates'][5]);
        $this->assertSame(6, substr_count($response->getContent(), 'class="d-step-icon"'));
        $this->assertSame(1, substr_count($response->getContent(), 'aria-current="step"'));
        if ($step === 4) {
            $this->assertSame('upcoming', $active['stepStates'][2], 'Missing travel history must not be fabricated.');
        }
    }

    public function test_latest_vehicles_catalog_limits_and_service_title_are_database_driven(): void
    {
        $user = User::factory()->create(['data_origin' => 'operational', 'level' => 1]);
        $old = $this->vehicle($user, 'BP 1001 OLD');
        $this->vehicle($user, 'BP 1002 NEW');
        $this->vehicle($user, 'BP 1003 NEW');
        $id = $this->order($user, $old, 'MULTI', 'pemeriksaan');
        foreach (range(1, 8) as $i) {
            $this->detail($id, 'Layanan DB '.$i);
        }
        DB::table('layanan')->where('nama_layanan', 'Layanan DB 1')->update(['status' => 'nonaktif']);
        $data = app(CustomerDashboardData::class)->get($user);
        $this->assertSame(['BP 1003 NEW', 'BP 1002 NEW'], array_column($data['vehicles'], 'plate'));
        $this->assertCount(6, $data['services']);
        $this->assertSame('Layanan DB 2', $data['services'][0]['name']);
        $this->assertSame('Layanan DB 1 + 7 layanan lainnya', $data['activeOrder']['service']);
    }

    public function test_successful_payment_events_are_merged_by_time(): void
    {
        $user = User::factory()->create(['data_origin' => 'operational', 'level' => 1]);
        $id = $this->order($user, $this->vehicle($user), 'PAID', 'selesai');
        $this->event($id, $user, 'selesai', '2026-09-09 04:00:00');
        $this->payment($id, 'berhasil', 123456, '2026-09-09 04:59:00');
        $data = app(CustomerDashboardData::class)->get($user);
        $this->assertSame('Pembayaran berhasil', $data['notifications'][0]['title']);
        $this->assertSame('Rp 123.456 · QRIS', $data['notifications'][0]['description']);
        $this->assertSame('Pesanan servis selesai', $data['notifications'][1]['title']);
    }

    public function test_nullable_schedule_and_workshop_address_are_safe(): void
    {
        $user = User::factory()->create(['data_origin' => 'operational', 'level' => 1]);
        $id = $this->order($user, $this->vehicle($user), 'UNSCHEDULED', 'menunggu', null);
        DB::table('servis')->where('id_servis', $id)->update(['jenis_servis' => 'bengkel', 'alamat_lokasi' => null]);
        $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('Servisa Workshop')
            ->assertSee('Belum dijadwalkan')->assertSee('Jam belum tersedia');
    }

    private function dashboardNodes(string $html, string $query): array
    {
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $nodes = (new \DOMXPath($document))->query($query);

        return array_map(fn ($node) => trim(preg_replace('/\s+/u', ' ', $node->textContent)), iterator_to_array($nodes));
    }

    public function test_html_updates_after_database_values_change_in_the_same_account(): void
    {
        $user = User::factory()->create(['data_origin' => 'operational', 'level' => 1]);
        $this->actingAs($user);
        $statPath = '//article[@class="d-stat"]//strong';
        $empty = $this->get('/dashboard')->assertOk();
        $this->assertSame(['0', '0', 'Belum Ada', 'Rp 0'], $this->dashboardNodes($empty->getContent(), $statPath));
        $vehicle = $this->vehicle($user, 'BP 3001 UJI');
        $this->vehicle($user, 'BP 3002 UJI');
        $this->vehicle($user, 'BP 3003 UJI');
        $id = $this->order($user, $vehicle, 'AUDIT-AWAL', 'menunggu', '2026-09-10 01:00:00');
        $this->detail($id, 'Layanan Audit Awal');
        $this->payment($id, 'menunggu', 287500);
        $mechanic = User::factory()->create(['data_origin' => 'operational', 'level' => 2, 'username' => 'teknisi_audit_awal']);
        $admin = User::factory()->create(['data_origin' => 'operational', 'level' => 3]);
        DB::table('penugasan_mekanik')->insert([
            'id_servis' => $id, 'id_mekanik' => $mechanic->id_user, 'id_admin' => $admin->id_user,
            'tanggal_ditugaskan' => now(), 'status' => 'ditugaskan',
        ]);
        $this->event($id, $user, 'menunggu');
        $first = $this->get('/dashboard')->assertOk()->assertSee('AUDIT-AWAL')->assertSee('Layanan Audit Awal');
        $this->assertSame(['1', '3', '10 Sep 2026', 'Rp 0'], $this->dashboardNodes($first->getContent(), $statPath));

        DB::table('kendaraan')->where('id_kendaraan', $vehicle)->update([
            'merk' => 'Suzuki', 'model' => 'Ertiga Audit', 'no_polisi' => 'BP 7654 UJI',
            'tahun' => '2025', 'warna' => 'Biru Audit', 'created_at' => now()->addMinute(),
        ]);
        DB::table('layanan')->update(['nama_layanan' => 'Diagnosa Audit Berubah']);
        DB::table('servis')->where('id_servis', $id)->update([
            'kode_servis' => 'AUDIT-BERUBAH', 'tanggal_servis' => '2026-09-11 02:15:00',
            'alamat_lokasi' => 'Alamat Audit Berubah', 'status_servis' => 'dalam_perbaikan', 'total_biaya' => 287500,
        ]);
        DB::table('users')->where('id_user', $mechanic->id_user)->update(['username' => 'teknisi_audit_baru']);
        $this->event($id, $user, 'dalam_perbaikan', '2026-09-09 04:59:00');
        $changed = $this->get('/dashboard')->assertOk()->assertSee('AUDIT-BERUBAH')
            ->assertSee('Suzuki Ertiga Audit')->assertSee('BP 7654 UJI')->assertSee('2025')->assertSee('Biru Audit')
            ->assertSee('Diagnosa Audit Berubah')->assertSee('Alamat Audit Berubah')->assertSee('teknisi_audit_baru')
            ->assertSee('09:15 WIB')->assertSee('Servis Berlangsung')
            ->assertDontSee('AUDIT-AWAL')->assertDontSee('Layanan Audit Awal')->assertDontSee('teknisi_audit_awal');
        $this->assertSame(['1', '3', '11 Sep 2026', 'Rp 0'], $this->dashboardNodes($changed->getContent(), $statPath));
        $this->assertSame(['Servis Berlangsung'], $this->dashboardNodes($changed->getContent(), '//ol[@class="d-timeline"]/li[@aria-current="step"]/span[last()]'));

        DB::table('servis')->where('id_servis', $id)->update([
            'status_servis' => 'selesai', 'status_pembayaran' => 'sudah_dibayar',
            'tanggal_servis' => '2026-09-09 02:15:00', 'tanggal_selesai' => '2026-09-09 04:59:00',
        ]);
        DB::table('pembayaran')->where('id_servis', $id)->update(['status' => 'berhasil', 'tanggal_bayar' => '2026-09-09 04:59:00']);
        $done = $this->get('/dashboard')->assertOk()->assertSee('Belum Ada Servis Aktif');
        $this->assertSame(['0', '3', 'Belum Ada', 'Rp 287.500'], $this->dashboardNodes($done->getContent(), $statPath));
        $this->assertSame(['Diagnosa Audit Berubah'], $this->dashboardNodes($done->getContent(), '//article[@class="d-history-row"]//h3'));
        $this->assertSame(['Rp 287.500'], $this->dashboardNodes($done->getContent(), '//article[@class="d-history-row"]/strong'));
        $this->assertSame(['9 Sep 2026'], $this->dashboardNodes($done->getContent(), '//span[@class="d-history-date"]'));
        DB::table('pembayaran')->where('id_servis', $id)->update(['jumlah' => 612300]);
        $newAmount = $this->get('/dashboard')->assertOk();
        $this->assertSame(['0', '3', 'Belum Ada', 'Rp 612.300'], $this->dashboardNodes($newAmount->getContent(), $statPath));
    }

    public function test_sidebar_badge_counts_unread_persisted_notifications(): void
    {
        $user = User::factory()->create(['data_origin' => 'operational', 'level' => 1]);
        $other = User::factory()->create(['data_origin' => 'operational', 'level' => 1]);
        $foreign = $this->order($other, $this->vehicle($other, 'BP 9998 PRIVATE'), 'PRIVATE-BADGE', 'menunggu');
        $this->event($foreign, $other, 'menunggu');
        $id = $this->order($user, $this->vehicle($user), 'BADGE-TEST', 'menunggu');
        $this->actingAs($user);
        foreach (range(0, 4) as $count) {
            if ($count > 0) {
                app(\App\Services\CustomerNotificationService::class)->create($user->id_user, 'badge:'.$count, 'Pesanan Dibuat', 'Pembaruan '.$count, 'menunggu', '/dashboard/pelanggan/pesanan/'.$id);
            }
            $response = $this->get('/dashboard')->assertOk()->assertDontSee('Catatan '.$foreign.' menunggu');
            $html = $response->getContent();
            $visible = min($count, 3);
            $this->assertCount($visible, $this->dashboardNodes($html, '//article[@class="d-notification"]'));
            $this->assertSame($count ? [(string) $count] : [], $this->dashboardNodes($html, '//aside//span[@class="d-count"]'));
            if ($visible) {
                $response->assertSee($count.' notifikasi belum dibaca');
            }
        }
        app(\App\Services\CustomerNotificationService::class)->markAllAsRead($user);
        $empty = $this->get('/dashboard')->assertOk();
        $this->assertSame([], $this->dashboardNodes($empty->getContent(), '//aside//span[@class="d-count"]'));
    }

    public function test_query_count_is_bounded_when_history_grows(): void
    {
        $user = User::factory()->create(['data_origin' => 'operational', 'level' => 1]);
        $vehicle = $this->vehicle($user);
        $id = $this->order($user, $vehicle, 'ACTIVE', 'pemeriksaan');
        $this->detail($id, 'Pemeriksaan DB');
        $this->event($id, $user, 'pemeriksaan');
        Model::preventLazyLoading();
        try {
            foreach ([2, 20] as $size) {
                for ($i = 0; $i < $size; $i++) {
                    $done = $this->order($user, $vehicle, 'DONE-'.$size.'-'.$i, 'selesai');
                    $this->detail($done, 'Layanan '.$size.'-'.$i);
                    $this->event($done, $user, 'selesai');
                }
                DB::enableQueryLog();
                DB::flushQueryLog();
                $data = app(CustomerDashboardData::class)->get($user);
                $counts[] = count(DB::getQueryLog());
                DB::disableQueryLog();
                $this->assertCount(2, $data['serviceHistory']);
                $this->assertCount(3, $data['notifications']);
            }
            $this->assertSame($counts[0], $counts[1]);
            $this->assertLessThanOrEqual(22, $counts[1]);
        } finally {
            Model::preventLazyLoading(false);
            DB::disableQueryLog();
        }
    }
}
