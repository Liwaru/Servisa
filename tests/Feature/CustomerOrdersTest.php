<?php

namespace Tests\Feature;

use App\Models\RiwayatStatus;
use App\Models\Servis;
use App\Models\User;
use App\Services\CustomerDashboardData;
use App\Services\CustomerOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerOrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $other;

    private int $vehicle;

    private int $foreignVehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = User::factory()->create(['level' => 1]);
        $this->other = User::factory()->create(['level' => 1]);
        $this->vehicle = $this->vehicle($this->customer, 'BP 1234 OWN');
        $this->foreignVehicle = $this->vehicle($this->other, 'BP 9999 SECRET');
    }

    private function vehicle(User $owner, string $plate): int
    {
        return DB::table('kendaraan')->insertGetId(['id_pelanggan' => $owner->id_user, 'jenis_kendaraan' => 'mobil', 'merk' => 'Toyota', 'model' => 'Avanza', 'no_polisi' => $plate, 'tahun' => '2022', 'warna' => 'Putih'], 'id_kendaraan');
    }

    private function order(string $code, string $status = 'menunggu', bool $foreign = false): Servis
    {
        $order = new Servis;
        $order->forceFill(['kode_servis' => $code, 'id_pelanggan' => ($foreign ? $this->other : $this->customer)->id_user, 'id_kendaraan' => $foreign ? $this->foreignVehicle : $this->vehicle, 'jenis_servis' => 'bengkel', 'keluhan' => 'Keluhan aktual '.$code, 'tanggal_servis' => now()->addDay(), 'status_servis' => $status, 'status_pembayaran' => 'belum_dibayar', 'total_biaya' => 500000, 'biaya_panggilan' => 0])->save();

        return $order;
    }

    private function detailUrl(Servis $order): string
    {
        return '/dashboard/pelanggan/pesanan/'.$order->id_servis;
    }

    private function richDetails(Servis $order): void
    {
        $service = DB::table('layanan')->insertGetId(['nama_layanan' => 'Pemeriksaan real', 'harga' => 300000, 'kategori' => 'servis', 'jenis_kendaraan' => 'mobil', 'status' => 'aktif'], 'id_layanan');
        $part = DB::table('sparepart')->insertGetId(['nama_sparepart' => 'Filter Oli Real', 'harga' => 100000, 'stok' => 10, 'jenis_kendaraan' => 'mobil', 'status' => 'aktif'], 'id_sparepart');
        DB::table('detail_servis')->insert([
            ['id_servis' => $order->id_servis, 'id_layanan' => $service, 'id_sparepart' => null, 'keterangan' => 'Detail pemeriksaan asli', 'jumlah' => 1, 'harga_satuan' => 300000, 'subtotal' => 300000],
            ['id_servis' => $order->id_servis, 'id_layanan' => null, 'id_sparepart' => $part, 'keterangan' => 'Dua filter asli', 'jumlah' => 2, 'harga_satuan' => 100000, 'subtotal' => 200000],
        ]);
        DB::table('riwayat_status')->insert([
            ['id_servis' => $order->id_servis, 'id_user' => $this->customer->id_user, 'status' => 'diterima', 'catatan' => 'Event kedua aktual', 'waktu' => now()],
            ['id_servis' => $order->id_servis, 'id_user' => $this->customer->id_user, 'status' => 'menunggu', 'catatan' => 'Event pertama aktual', 'waktu' => now()->subHour()],
        ]);
    }

    public function test_list_scopes_orders_and_sorts_newest_with_detail_links(): void
    {
        $this->order('OLDER');
        $new = $this->order('NEW-BOOKING');
        $this->order('PRIVATE-ORDER', 'menunggu', true);
        $this->actingAs($this->customer)->get('/dashboard/pelanggan/pesanan')->assertOk()
            ->assertSeeInOrder(['NEW-BOOKING', 'OLDER'])->assertDontSee('PRIVATE-ORDER')->assertDontSee('BP 9999 SECRET')->assertSee($this->detailUrl($new), false)->assertSee('Lihat Detail');
    }

    public static function filters(): array
    {
        return array_map(fn ($group, $statuses) => [$group, $statuses], array_keys(CustomerOrderService::FILTERS), array_values(CustomerOrderService::FILTERS));
    }

    #[DataProvider('filters')]
    public function test_status_filters(string $filter, array $matching): void
    {
        $all = array_merge(...array_values(CustomerOrderService::FILTERS));
        foreach ($all as $status) {
            $this->order('FILTER-'.$status, $status);
        }
        $response = $this->actingAs($this->customer)->get('/dashboard/pelanggan/pesanan?status='.$filter)->assertOk();
        $expected = $filter === 'semua' ? $all : $matching;
        $this->assertEqualsCanonicalizing($expected, $response->viewData('orders')->pluck('status_servis')->all());
    }

    public function test_search_code_brand_model_plate_and_scoped_or_conditions(): void
    {
        $order = $this->order('FIND-123');
        $this->order('OTHER-SECRET', 'menunggu', true);
        foreach (['FIND-123', 'Toyota', 'Avanza', 'BP 1234 OWN'] as $term) {
            $this->actingAs($this->customer)->get('/dashboard/pelanggan/pesanan?q='.urlencode($term))->assertOk()->assertSee($order->kode_servis)->assertDontSee('OTHER-SECRET');
        }
        $response = $this->get('/dashboard/pelanggan/pesanan?q=SECRET')->assertOk();
        $this->assertCount(0, $response->viewData('orders'));
        $this->get('/dashboard/pelanggan/pesanan?status=invalid')->assertSessionHasErrors('status');
        $this->get('/dashboard/pelanggan/pesanan?q[]=invalid')->assertSessionHasErrors('q');
    }

    public function test_pagination_keeps_filter_search_and_empty_state(): void
    {
        $this->actingAs($this->customer)->get('/dashboard/pelanggan/pesanan')->assertSee('Belum Ada Pesanan')->assertSee('Pesanan servis yang kamu buat akan tampil di sini.');
        foreach (range(1, 12) as $i) {
            $this->order('PAGE-'.$i);
        }
        $page = $this->get('/dashboard/pelanggan/pesanan?status=menunggu&q=PAGE')->assertOk()->viewData('orders');
        $this->assertCount(10, $page);
        $this->assertSame(12, $page->total());
        $this->assertStringContainsString('status=menunggu', $page->nextPageUrl());
        $this->assertStringContainsString('q=PAGE', $page->nextPageUrl());
        $this->assertCount(2, $this->get('/dashboard/pelanggan/pesanan?status=menunggu&q=PAGE&page=2')->viewData('orders'));
    }

    public function test_detail_real_sections_timeline_order_and_safe_null_states(): void
    {
        $order = $this->order('DETAIL-REAL');
        $this->richDetails($order);
        $this->actingAs($this->customer)->get($this->detailUrl($order))->assertOk()->assertSee('Toyota Avanza')->assertSee('BP 1234 OWN')->assertSee('2022')->assertSee('Putih')->assertSee('Pemeriksaan real')->assertSee('Filter Oli Real')->assertSee('Dua filter asli')->assertSee('Rp 500.000')->assertSee('Keluhan aktual DETAIL-REAL')->assertSee('Servisa Workshop')->assertSeeInOrder(['Event pertama aktual', 'Event kedua aktual'])->assertSee('Belum Ada Mekanik Ditugaskan')->assertSee('Belum Ada Pembayaran')->assertSee('Menunggu Konfirmasi')->assertSee('Belum Dibayar')->assertSee('Batalkan pesanan ini?')->assertDontSee('Bayar Sekarang');
        $order->forceFill(['jenis_servis' => 'panggilan', 'alamat_lokasi' => 'Lokasi input pelanggan', 'tanggal_servis' => null, 'keluhan' => ''])->save();
        $this->get($this->detailUrl($order))->assertOk()->assertSee('Lokasi input pelanggan')->assertDontSee('Servisa Workshop');
    }

    public function test_detail_mechanic_payment_and_unavailable_payment_action(): void
    {
        $order = $this->order('WITH-PAYMENT', 'selesai_servis');
        $mechanic = User::factory()->create(['level' => 2, 'nama_lengkap' => 'Mekanik Nyata']);
        $admin = User::factory()->create(['level' => 3]);
        DB::table('penugasan_mekanik')->insert(['id_servis' => $order->id_servis, 'id_mekanik' => $mechanic->id_user, 'id_admin' => $admin->id_user, 'tanggal_ditugaskan' => now(), 'status' => 'diterima']);
        DB::table('pembayaran')->insert(['id_servis' => $order->id_servis, 'metode' => 'qris', 'payment_channel' => 'qris', 'jumlah' => 500000, 'status' => 'menunggu']);
        $this->actingAs($this->customer)->get($this->detailUrl($order))->assertOk()->assertSee('Mekanik Nyata')->assertSee('QRIS')->assertSee('Menunggu Pembayaran')->assertSee('Pembayaran Belum Tersedia')->assertDontSee('data-cancel-open');
        $mechanic->forceFill(['nama_lengkap' => null])->save();
        $order->forceFill(['status_pembayaran' => 'sudah_dibayar'])->save();
        $this->get($this->detailUrl($order))->assertSee($mechanic->username)->assertDontSee('Pembayaran Belum Tersedia');
    }

    public function test_detail_and_cancel_reject_foreign_orders_and_non_customers(): void
    {
        $foreign = $this->order('FOREIGN', 'menunggu', true);
        $this->actingAs($this->customer)->get($this->detailUrl($foreign))->assertNotFound();
        $this->post($this->detailUrl($foreign).'/cancel')->assertNotFound();
        foreach ([2, 3, 4] as $role) {
            $this->actingAs(User::factory()->create(['level' => $role]))->get($this->detailUrl($foreign))->assertForbidden();
            $this->post($this->detailUrl($foreign).'/cancel')->assertForbidden();
        }
        $this->assertSame('menunggu', $foreign->fresh()->status_servis);
    }

    public function test_guests_cannot_list_view_or_cancel(): void
    {
        $order = $this->order('GUEST');
        $this->get('/dashboard/pelanggan/pesanan')->assertRedirect('/login');
        $this->get($this->detailUrl($order))->assertRedirect('/login');
        $this->post($this->detailUrl($order).'/cancel')->assertRedirect('/login');
    }

    public function test_cancel_changes_only_status_adds_one_event_and_updates_dashboard(): void
    {
        $order = $this->order('CANCEL-ME');
        $this->richDetails($order);
        $before = app(CustomerDashboardData::class)->getStats($this->customer)[0]['value'];
        $this->actingAs($this->customer)->post($this->detailUrl($order).'/cancel', ['id_pelanggan' => $this->other->id_user, 'status_pembayaran' => 'sudah_dibayar'])->assertRedirect($this->detailUrl($order))->assertSessionHas('success', 'Pesanan berhasil dibatalkan.');
        $this->assertDatabaseHas('servis', ['id_servis' => $order->id_servis, 'id_pelanggan' => $this->customer->id_user, 'status_servis' => 'dibatalkan', 'status_pembayaran' => 'belum_dibayar', 'total_biaya' => 500000]);
        $this->assertDatabaseHas('riwayat_status', ['id_servis' => $order->id_servis, 'id_user' => $this->customer->id_user, 'status' => 'dibatalkan', 'catatan' => 'Pesanan dibatalkan oleh pelanggan.']);
        $this->assertSame(3, $order->riwayatStatus()->count());
        $this->assertDatabaseCount('servis', 1);
        $this->assertDatabaseCount('detail_servis', 2);
        $this->assertSame((int) $before - 1, (int) app(CustomerDashboardData::class)->getStats($this->customer)[0]['value']);
        $this->assertSame('Pesanan dibatalkan oleh pelanggan.', app(CustomerDashboardData::class)->getNotifications($this->customer)[0]['description']);
        $this->postJson($this->detailUrl($order).'/cancel')->assertUnprocessable();
        $this->assertSame(3, $order->riwayatStatus()->count());
    }

    public function test_every_non_waiting_status_is_rejected(): void
    {
        foreach (array_merge(...array_values(CustomerOrderService::FILTERS)) as $status) {
            if ($status === 'menunggu') {
                continue;
            }
            $order = $this->order('REJECT-'.$status, $status);
            $this->actingAs($this->customer)->postJson($this->detailUrl($order).'/cancel')->assertUnprocessable()->assertJsonValidationErrors('cancel');
            $this->assertSame($status, $order->fresh()->status_servis);
        }
        $this->assertDatabaseCount('riwayat_status', 0);
    }

    public function test_cancel_rolls_back_status_if_history_write_fails(): void
    {
        $order = $this->order('ROLLBACK');
        RiwayatStatus::creating(function () {
            throw new \RuntimeException('History failure');
        });
        try {
            $this->actingAs($this->customer)->post($this->detailUrl($order).'/cancel')->assertStatus(500);
            $this->assertSame('menunggu', $order->fresh()->status_servis);
            $this->assertDatabaseCount('riwayat_status', 0);
        } finally {
            RiwayatStatus::flushEventListeners();
        }
    }

    public function test_queries_are_bounded_when_orders_and_details_grow(): void
    {
        $first = $this->order('QUERY-FIRST');
        $this->richDetails($first);
        $this->actingAs($this->customer);
        $count = function (string $url) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get($url)->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };
        $listBefore = $count('/dashboard/pelanggan/pesanan');
        $detailBefore = $count($this->detailUrl($first));
        foreach (range(1, 10) as $i) {
            $this->richDetails($this->order('QUERY-'.$i));
        }
        $this->richDetails($first);
        $listAfter = $count('/dashboard/pelanggan/pesanan');
        $detailAfter = $count($this->detailUrl($first));
        $this->assertSame($listBefore, $listAfter);
        $this->assertSame($detailBefore, $detailAfter);
        $this->assertLessThan(40, $listAfter);
        fwrite(STDOUT, "\nOrder query audit: list={$listAfter}, detail={$detailAfter}; unchanged with more rows.\n");
    }
}
