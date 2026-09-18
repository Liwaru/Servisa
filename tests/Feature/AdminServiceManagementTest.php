<?php

namespace Tests\Feature;

use App\Models\PenugasanMekanik;
use App\Models\RiwayatStatus;
use App\Models\Servis;
use App\Models\User;
use App\Services\AdminServiceManagementService;
use App\Services\CustomerDashboardData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminServiceManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    private User $mechanic;

    private int $vehicle;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->admin = User::factory()->create(['level' => 3, 'nama_lengkap' => 'Admin Operasional']);
        $this->customer = User::factory()->create(['level' => 1, 'nama_lengkap' => 'Pelanggan Booking', 'username' => 'customer_lookup', 'no_hp' => '081234567890']);
        $this->mechanic = User::factory()->create(['level' => 2, 'status_akun' => 'aktif', 'nama_lengkap' => 'Mekanik Andi']);
        $this->vehicle = DB::table('kendaraan')->insertGetId(['id_pelanggan' => $this->customer->id_user, 'jenis_kendaraan' => 'mobil', 'merk' => 'Toyota', 'model' => 'Avanza', 'no_polisi' => 'BP ADMIN 01'], 'id_kendaraan');
    }

    private function order(string $status = 'menunggu', array $extra = []): Servis
    {
        $order = new Servis;
        $order->forceFill(array_replace(['kode_servis' => 'ADMIN-TEST-'.++$this->sequence, 'id_pelanggan' => $this->customer->id_user, 'id_kendaraan' => $this->vehicle, 'jenis_servis' => 'bengkel', 'keluhan' => 'Mesin sulit menyala', 'tanggal_servis' => now()->addDay(), 'status_servis' => $status, 'status_pembayaran' => 'belum_dibayar', 'total_biaya' => 150000, 'biaya_panggilan' => 0], $extra))->save();

        return $order;
    }

    private function url(Servis $order, string $action = ''): string
    {
        return '/dashboard/admin/pesanan/'.$order->id_servis.($action ? '/'.$action : '');
    }

    private function assignment(Servis $order, string $status = 'ditugaskan'): void
    {
        $order->penugasanMekanik()->make()->forceFill(['id_mekanik' => $this->mechanic->id_user, 'id_admin' => $this->admin->id_user, 'status' => $status, 'tanggal_ditugaskan' => now()])->save();
    }

    public static function roles(): array
    {
        return [[1], [2], [4]];
    }

    #[DataProvider('roles')]
    public function test_non_admin_cannot_read_or_write_any_admin_endpoint(int $level): void
    {
        $order = $this->order();
        $user = User::factory()->create(['level' => $level]);
        $this->actingAs($user)->get('/dashboard/admin')->assertForbidden();
        $this->get('/dashboard/admin/pesanan')->assertForbidden();
        $this->get($this->url($order))->assertForbidden();
        foreach (['approve', 'reject', 'assign'] as $action) {
            $this->postJson($this->url($order, $action), ['alasan' => 'Tidak valid', 'id_mekanik' => $user->id_user])->assertForbidden();
        }
        $this->assertSame('menunggu', $order->fresh()->status_servis);
        $this->assertDatabaseCount('riwayat_status', 0);
        $this->assertDatabaseCount('penugasan_mekanik', 0);
    }

    public function test_guest_is_redirected_and_unknown_order_is_404(): void
    {
        $this->get('/dashboard/admin')->assertRedirect('/login');
        foreach (['', '/approve', '/reject', '/assign'] as $action) {
            ($action ? $this->post('/dashboard/admin/pesanan/999'.$action) : $this->get('/dashboard/admin/pesanan/999'))->assertRedirect('/login');
        }
        $this->actingAs($this->admin)->get('/dashboard/admin/pesanan/999')->assertNotFound();
        $this->postJson('/dashboard/admin/pesanan/999/approve')->assertNotFound();
    }

    public function test_list_search_pagination_and_status_priority(): void
    {
        $this->order('selesai');
        $waiting = $this->order();
        $accepted = $this->order('diterima');
        $this->actingAs($this->admin)->get('/dashboard/admin')->assertOk()->assertSeeInOrder([$waiting->kode_servis, $accepted->kode_servis])->assertSee('Pelanggan Booking')->assertSee('BP ADMIN 01')->assertSee('Belum Dibayar')->assertSee('Lihat Detail');
        foreach ([$waiting->kode_servis, 'Pelanggan Booking', 'customer_lookup', '081234567890', 'Toyota', 'Avanza', 'BP ADMIN 01'] as $term) {
            $response = $this->get('/dashboard/admin/pesanan?q='.urlencode($term).'&status=menunggu')->assertOk();
            $this->assertSame([$waiting->id_servis], $response->viewData('orders')->pluck('id_servis')->all());
        }
        for ($i = 0; $i < 17; $i++) {
            $this->order();
        }
        $response = $this->get('/dashboard/admin/pesanan?status=menunggu&q=ADMIN-TEST')->assertOk();
        $this->assertCount(15, $response->viewData('orders'));
        $this->assertStringContainsString('status=menunggu', $response->viewData('orders')->nextPageUrl());
        $this->assertStringContainsString('q=ADMIN-TEST', $response->viewData('orders')->nextPageUrl());
        $this->get('/dashboard/admin/pesanan?status=bad')->assertSessionHasErrors('status');
        $this->get('/dashboard/admin/pesanan?q[]=bad')->assertSessionHasErrors('q');
    }

    public static function filters(): array
    {
        return array_map(fn ($key, $statuses) => [$key, $statuses], array_keys(AdminServiceManagementService::FILTERS), array_values(AdminServiceManagementService::FILTERS));
    }

    #[DataProvider('filters')]
    public function test_filters(string $filter, array $statuses): void
    {
        $all = array_merge(...array_values(AdminServiceManagementService::FILTERS));
        foreach ($all as $status) {
            $this->order($status);
        }
        $response = $this->actingAs($this->admin)->get('/dashboard/admin/pesanan?status='.$filter)->assertOk();
        $this->assertEqualsCanonicalizing($filter === 'semua' ? $all : $statuses, $response->viewData('orders')->pluck('status_servis')->all());
    }

    public function test_approval_is_atomic_and_customer_reads_real_event(): void
    {
        $order = $this->order('menunggu', ['jenis_servis' => 'panggilan', 'biaya_panggilan' => 20000, 'total_biaya' => 170000, 'latitude' => 1.13, 'longitude' => 104.055, 'alamat_lokasi' => 'Batam Centre ? pagar biru', 'jarak_km' => 0]);
        $this->actingAs($this->admin)->post($this->url($order, 'approve'), ['id_admin' => $this->customer->id_user])->assertRedirect($this->url($order));
        $this->assertDatabaseHas('servis', ['id_servis' => $order->id_servis, 'status_servis' => 'diterima', 'biaya_panggilan' => 20000, 'total_biaya' => 170000, 'status_pembayaran' => 'belum_dibayar']);
        $this->assertDatabaseHas('riwayat_status', ['id_servis' => $order->id_servis, 'id_user' => $this->admin->id_user, 'status' => 'diterima', 'catatan' => 'Pesanan diterima oleh admin.']);
        $this->assertDatabaseCount('penugasan_mekanik', 0);
        $this->assertDatabaseCount('pembayaran', 0);
        $this->actingAs($this->customer)->get('/dashboard')->assertOk()->assertSee('Pesanan Diterima')->assertSee('Pesanan diterima oleh admin.');
        $this->get('/dashboard/pelanggan/pesanan/'.$order->id_servis)->assertOk()->assertSee('Pesanan diterima oleh admin.');
    }

    public static function invalidApprove(): array
    {
        return array_map(fn ($s) => [$s], ['diterima', 'mekanik_ditugaskan', 'menuju_lokasi', 'tiba_di_lokasi', 'pemeriksaan', 'dalam_perbaikan', 'selesai_servis', 'selesai', 'dibatalkan']);
    }

    #[DataProvider('invalidApprove')]
    public function test_approve_rejects_stale_or_terminal_status(string $status): void
    {
        $order = $this->order($status);
        $this->actingAs($this->admin)->postJson($this->url($order, 'approve'))->assertUnprocessable();
        $this->assertSame($status, $order->fresh()->status_servis);
        $this->assertDatabaseCount('riwayat_status', 0);
    }

    public function test_duplicate_approve_creates_only_one_event(): void
    {
        $order = $this->order();
        $this->actingAs($this->admin)->postJson($this->url($order, 'approve'))->assertRedirect();
        $this->postJson($this->url($order, 'approve'))->assertUnprocessable();
        $this->assertDatabaseCount('riwayat_status', 1);
    }

    public function test_reject_requires_reason_and_preserves_order_details_and_payment(): void
    {
        foreach (['menunggu', 'diterima'] as $status) {
            $order = $this->order($status);
            foreach (['', '   ', str_repeat('x', 1001), ['invalid']] as $reason) {
                $this->actingAs($this->admin)->postJson($this->url($order, 'reject'), ['alasan' => $reason])->assertUnprocessable();
            }
            $this->post($this->url($order, 'reject'), ['alasan' => 'Jadwal tidak tersedia.', 'id_admin' => $this->customer->id_user])->assertRedirect($this->url($order));
            $this->assertDatabaseHas('servis', ['id_servis' => $order->id_servis, 'status_servis' => 'dibatalkan', 'status_pembayaran' => 'belum_dibayar']);
            $this->assertDatabaseHas('riwayat_status', ['id_servis' => $order->id_servis, 'status' => 'dibatalkan', 'id_user' => $this->admin->id_user, 'catatan' => 'Jadwal tidak tersedia.']);
            $this->postJson($this->url($order, 'reject'), ['alasan' => 'Lagi'])->assertUnprocessable();
        }
        $this->assertDatabaseCount('servis', 2);
        $this->assertDatabaseCount('riwayat_status', 2);
        $this->assertDatabaseCount('pembayaran', 0);
    }

    public function test_paid_and_assigned_orders_cannot_be_rejected(): void
    {
        foreach (['mekanik_ditugaskan', 'dalam_perbaikan', 'selesai_servis', 'selesai', 'dibatalkan'] as $status) {
            $this->actingAs($this->admin)->postJson($this->url($this->order($status), 'reject'), ['alasan' => 'Tidak valid'])->assertUnprocessable();
        }
        $paid = $this->order('diterima', ['status_pembayaran' => 'sudah_dibayar']);
        $this->postJson($this->url($paid, 'reject'), ['alasan' => 'Tidak valid'])->assertUnprocessable();
        $assigned = $this->order('diterima');
        $this->assignment($assigned);
        $this->postJson($this->url($assigned, 'reject'), ['alasan' => 'Tidak valid'])->assertUnprocessable();
        $this->assertDatabaseCount('riwayat_status', 0);
    }

    public function test_assign_creates_real_rows_and_customer_mechanic_notification_timeline(): void
    {
        $order = $this->order('diterima');
        $this->actingAs($this->admin)->post($this->url($order, 'assign'), ['id_mekanik' => $this->mechanic->id_user, 'id_admin' => $this->customer->id_user])->assertRedirect($this->url($order));
        $this->assertDatabaseHas('penugasan_mekanik', ['id_servis' => $order->id_servis, 'id_mekanik' => $this->mechanic->id_user, 'id_admin' => $this->admin->id_user, 'status' => 'ditugaskan']);
        $this->assertNotNull(PenugasanMekanik::first()->tanggal_ditugaskan);
        $this->assertDatabaseHas('servis', ['id_servis' => $order->id_servis, 'status_servis' => 'mekanik_ditugaskan', 'status_pembayaran' => 'belum_dibayar']);
        $this->assertDatabaseHas('riwayat_status', ['status' => 'mekanik_ditugaskan', 'id_user' => $this->admin->id_user, 'catatan' => 'Mekanik Mekanik Andi ditugaskan.']);
        $this->assertDatabaseCount('pembayaran', 0);
        $this->actingAs($this->customer)->get('/dashboard')->assertOk()->assertSee('Mekanik Ditugaskan')->assertSee('Mekanik Andi')->assertSee('Mekanik Mekanik Andi ditugaskan.');
        $this->get('/dashboard/pelanggan/pesanan/'.$order->id_servis)->assertOk()->assertSee('Mekanik Andi')->assertSee('Mekanik Mekanik Andi ditugaskan.');
        $notifications = app(CustomerDashboardData::class)->getNotifications($this->customer);
        $this->assertSame('Mekanik Mekanik Andi ditugaskan.', $notifications[0]['description']);
        $this->actingAs($this->admin)->get($this->url($order))->assertOk()->assertSee('Admin Operasional')->assertDontSee('name="id_mekanik"', false)->assertDontSee('Tolak Pesanan');
    }

    public function test_assign_rejects_invalid_mechanic_or_state_and_duplicates(): void
    {
        $inactive = User::factory()->create(['level' => 2, 'status_akun' => 'nonaktif']);
        $owner = User::factory()->create(['level' => 4]);
        $order = $this->order('diterima');
        foreach ([$this->customer->id_user, $this->admin->id_user, $owner->id_user, $inactive->id_user, 99999, 0, 'bad'] as $id) {
            $this->actingAs($this->admin)->postJson($this->url($order, 'assign'), ['id_mekanik' => $id])->assertUnprocessable();
        }
        foreach (['menunggu', 'mekanik_ditugaskan', 'menuju_lokasi', 'tiba_di_lokasi', 'pemeriksaan', 'dalam_perbaikan', 'selesai_servis', 'selesai', 'dibatalkan'] as $status) {
            $this->postJson($this->url($this->order($status), 'assign'), ['id_mekanik' => $this->mechanic->id_user])->assertUnprocessable();
        }
        $this->assertDatabaseCount('penugasan_mekanik', 0);
        $this->assignment($order);
        $this->postJson($this->url($order, 'assign'), ['id_mekanik' => $this->mechanic->id_user])->assertUnprocessable();
        $this->assertDatabaseCount('penugasan_mekanik', 1);
        $this->assertDatabaseCount('riwayat_status', 0);
    }

    public function test_mechanic_capacity_ignores_finished_assignments_and_terminal_orders(): void
    {
        $this->assignment($this->order('mekanik_ditugaskan'));
        $this->assignment($this->order('pemeriksaan'), 'diterima');
        $this->assignment($this->order('diterima'), 'selesai');
        $this->assignment($this->order('selesai'));
        $this->assignment($this->order('dibatalkan'));
        $order = $this->order('diterima');
        $response = $this->actingAs($this->admin)->get($this->url($order))->assertOk();
        $this->assertSame(2, $response->viewData('mechanics')->first()->active_jobs_count);
        $this->postJson($this->url($order, 'assign'), ['id_mekanik' => $this->mechanic->id_user])->assertRedirect();
        $blocked = $this->order('diterima');
        $this->postJson($this->url($blocked, 'assign'), ['id_mekanik' => $this->mechanic->id_user])->assertUnprocessable()->assertJsonValidationErrors('id_mekanik');
        $this->assertSame('diterima', $blocked->fresh()->status_servis);
        config(['servisa.mechanic_active_job_limit' => 4]);
        $this->postJson($this->url($blocked, 'assign'), ['id_mekanik' => $this->mechanic->id_user])->assertRedirect();
    }

    public function test_detail_location_services_payment_timeline_and_mechanic_choices(): void
    {
        $order = $this->order('diterima', ['jenis_servis' => 'panggilan', 'latitude' => 1.13, 'longitude' => 104.055, 'alamat_lokasi' => 'Batam Centre ? gerbang biru', 'jarak_km' => 0, 'biaya_panggilan' => 20000]);
        $service = DB::table('layanan')->insertGetId(['nama_layanan' => 'Pemeriksaan Admin Real', 'harga' => 150000, 'kategori' => 'servis', 'jenis_kendaraan' => 'mobil', 'status' => 'aktif'], 'id_layanan');
        $order->detailServis()->make()->forceFill(['id_layanan' => $service, 'jumlah' => 1, 'harga_satuan' => 150000, 'subtotal' => 150000])->save();
        $inactive = User::factory()->create(['level' => 2, 'status_akun' => 'nonaktif']);
        $response = $this->actingAs($this->admin)->get($this->url($order))->assertOk()->assertSee('data-location-readonly', false)->assertSee('Batam Centre')->assertSee('gerbang biru')->assertSee('Pemeriksaan Admin Real')->assertSee('Mesin sulit menyala');
        $this->assertSame([$this->mechanic->id_user], $response->viewData('mechanics')->pluck('id_user')->all());
        $this->postJson($this->url($order, 'assign'), ['id_mekanik' => $this->mechanic->id_user])->assertRedirect();
        $this->assertSame('20000.00', $order->fresh()->biaya_panggilan);
        Http::assertNothingSent();
        $this->get($this->url($this->order()))->assertOk()->assertDontSee('data-location-readonly', false);
    }

    public static function badLocations(): array
    {
        return [[null, 104.055, 'Alamat'], [1.13, null, 'Alamat'], [0, 0, 'Di luar Batam'], [91, 104.055, 'Invalid'], [1.13, 104.055, '']];
    }

    #[DataProvider('badLocations')]
    public function test_invalid_call_location_cannot_be_assigned($lat, $lon, string $address): void
    {
        $order = $this->order('diterima', ['jenis_servis' => 'panggilan', 'latitude' => $lat, 'longitude' => $lon, 'alamat_lokasi' => $address]);
        $this->actingAs($this->admin)->postJson($this->url($order, 'assign'), ['id_mekanik' => $this->mechanic->id_user])->assertUnprocessable();
        $this->assertDatabaseCount('penugasan_mekanik', 0);
        $this->assertDatabaseCount('riwayat_status', 0);
        $this->assertSame('diterima', $order->fresh()->status_servis);
    }

    public function test_assignment_rolls_back_if_timeline_write_fails(): void
    {
        $order = $this->order('diterima');
        RiwayatStatus::creating(fn () => throw new \RuntimeException('Audit failure'));
        try {
            app(AdminServiceManagementService::class)->assign($this->admin, $order->id_servis, $this->mechanic->id_user);
            $this->fail('Expected failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Audit failure', $e->getMessage());
        } finally {
            RiwayatStatus::flushEventListeners();
        }
        $this->assertSame('diterima', $order->fresh()->status_servis);
        $this->assertDatabaseCount('penugasan_mekanik', 0);
        $this->assertDatabaseCount('riwayat_status', 0);
    }

    public function test_list_and_detail_eager_loading_query_counts_do_not_grow(): void
    {
        $order = $this->order('diterima');
        $this->assignment($order);
        $this->actingAs($this->admin)->get($this->url($order))->assertOk();
        $count = function ($url) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get($url)->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };
        $before = $count('/dashboard/admin/pesanan');
        $detailBefore = $count($this->url($order));
        for ($i = 0; $i < 10; $i++) {
            $new = $this->order();
            $this->assignment($new);
            $order->riwayatStatus()->make()->forceFill(['id_user' => $this->admin->id_user, 'status' => 'diterima', 'catatan' => 'Catatan '.$i, 'waktu' => now()])->save();
        }
        $after = $count('/dashboard/admin/pesanan');
        $detailAfter = $count($this->url($order));
        $this->assertSame($before,$after);
        $this->assertLessThanOrEqual($detailBefore + 1,$detailAfter);
        fwrite(STDERR,"\nAdmin query audit: list=$after, detail=$detailAfter; bounded with more rows.\n");
    }
}
