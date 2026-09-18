<?php

namespace Tests\Feature;

use App\Models\Notifikasi;
use App\Models\PenugasanMekanik;
use App\Models\Servis;
use App\Models\User;
use App\Services\AdminServiceManagementService;
use App\Services\MechanicTaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MechanicTaskTest extends TestCase
{
    use RefreshDatabase;

    private User $mechanic;

    private User $customer;

    private User $admin;

    private int $vehicle;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mechanic = User::factory()->create(['level' => 2, 'status_akun' => 'aktif', 'nama_lengkap' => 'Teknisi Kerja']);
        $this->customer = User::factory()->create(['level' => 1, 'nama_lengkap' => 'Pemilik Kendaraan']);
        $this->admin = User::factory()->create(['level' => 3]);
        $this->vehicle = DB::table('kendaraan')->insertGetId(['id_pelanggan' => $this->customer->id_user, 'jenis_kendaraan' => 'mobil', 'merk' => 'Toyota', 'model' => 'Avanza', 'no_polisi' => 'BP 4040 TEST'], 'id_kendaraan');
    }

    private function task(string $kind = 'panggilan', string $status = 'mekanik_ditugaskan', string $assignmentStatus = 'ditugaskan', ?User $mechanic = null): PenugasanMekanik
    {
        $order = Servis::forceCreate(['kode_servis' => 'MECH-'.++$this->sequence, 'id_pelanggan' => $this->customer->id_user, 'id_kendaraan' => $this->vehicle, 'jenis_servis' => $kind, 'status_servis' => $status, 'status_pembayaran' => 'belum_dibayar', 'keluhan' => 'Mesin bergetar', 'total_biaya' => 170000, 'biaya_panggilan' => 20000, 'latitude' => 1.13, 'longitude' => 104.055, 'jarak_km' => 0, 'alamat_lokasi' => 'Alamat tersimpan dan patokan gerbang', 'tanggal_servis' => now()->addDay()]);

        $order->detailServis()->make()->forceFill(['jumlah' => 1, 'harga_satuan' => 150000, 'subtotal' => 150000, 'keterangan' => 'Layanan snapshot'])->save();

        return PenugasanMekanik::forceCreate(['id_servis' => $order->id_servis, 'id_mekanik' => ($mechanic ?? $this->mechanic)->id_user, 'id_admin' => $this->admin->id_user, 'status' => $assignmentStatus, 'tanggal_ditugaskan' => now()]);
    }

    private function url(PenugasanMekanik $task): string
    {
        return '/dashboard/mekanik/tugas/'.$task->id_penugasan;
    }

    public static function forbiddenRoles(): array
    {
        return [[1], [3], [4]];
    }

    #[DataProvider('forbiddenRoles')]
    public function test_other_roles_cannot_access_any_mechanic_route(int $role): void
    {
        $task = $this->task();
        $this->actingAs(User::factory()->create(['level' => $role]));
        $this->get('/dashboard/mekanik')->assertForbidden();
        $this->get('/dashboard/mekanik/tugas')->assertForbidden();
        $this->get($this->url($task))->assertForbidden();
        $this->post($this->url($task).'/accept')->assertForbidden();
        $this->patch($this->url($task), ['target' => 'menuju_lokasi'])->assertForbidden();
    }

    public function test_guest_inactive_and_foreign_mechanic_are_denied(): void
    {
        $task = $this->task();
        $this->get('/dashboard/mekanik')->assertRedirect('/login');
        $other = User::factory()->create(['level' => 2, 'status_akun' => 'aktif']);
        $this->actingAs($other)->get('/dashboard/mekanik')->assertOk()->assertSee('Tidak Ada Tugas')->assertDontSee($task->servis->kode_servis);
        $this->get($this->url($task))->assertNotFound();
        $this->post($this->url($task).'/accept')->assertNotFound();
        $this->patch($this->url($task), ['target' => 'menuju_lokasi'])->assertNotFound();
        $other->forceFill(['status_akun' => 'nonaktif'])->save();
        $this->get('/dashboard/mekanik')->assertForbidden();
    }

    public function test_accept_records_distinct_acceptance_once_and_keeps_assignment_notification(): void
    {
        $task = $this->task('bengkel', 'diterima');
        $task->delete();
        app(AdminServiceManagementService::class)->assign($this->admin, $task->id_servis, $this->mechanic->id_user);
        $task = PenugasanMekanik::where('id_servis', $task->id_servis)->firstOrFail();
        $this->actingAs($this->mechanic)->get($this->url($task))->assertOk()->assertSee('Terima Tugas')->assertDontSee('name="target"', false);
        $this->post($this->url($task).'/accept')->assertRedirect($this->url($task));
        $this->assertSame('diterima', $task->fresh()->status);
        $this->assertSame('mekanik_ditugaskan', $task->servis->fresh()->status_servis);
        $this->assertSame(2, $task->servis->riwayatStatus()->count());
        $event = $task->servis->riwayatStatus()->orderByDesc('id_riwayat')->first();
        $this->assertSame('Tugas diterima oleh mekanik.', $event->catatan);
        $this->assertSame($this->mechanic->id_user, $event->id_user);
        $this->postJson($this->url($task).'/accept')->assertUnprocessable();
        $this->assertSame(2, $task->servis->riwayatStatus()->count());
        $this->assertDatabaseCount('notifikasi', 1);
    }

    public static function validTransitions(): array
    {
        return [['panggilan', 'mekanik_ditugaskan', 'menuju_lokasi'], ['panggilan', 'menuju_lokasi', 'tiba_di_lokasi'], ['panggilan', 'tiba_di_lokasi', 'pemeriksaan'], ['bengkel', 'mekanik_ditugaskan', 'pemeriksaan'], ['panggilan', 'pemeriksaan', 'dalam_perbaikan'], ['bengkel', 'dalam_perbaikan', 'selesai_servis']];
    }

    #[DataProvider('validTransitions')]
    public function test_valid_transition_timeline_actor_notification_customer_reflection_and_retry(string $kind, string $from, string $target): void
    {
        $task = $this->task($kind, $from, 'diterima');
        $task->servis->forceFill(['hasil_pemeriksaan' => 'Busi perlu diganti', 'catatan_mekanik' => 'Busi diganti dan diuji'])->save();
        $before = $task->servis->getAttributes();
        $this->actingAs($this->mechanic)->patch($this->url($task), ['target' => $target, 'total_biaya' => 1, 'status_pembayaran' => 'sudah_dibayar'])->assertRedirect();
        $order = $task->servis->fresh();
        $this->assertSame($target, $order->status_servis);
        $this->assertSame($before['total_biaya'], $order->getAttributes()['total_biaya']);
        $this->assertSame('belum_dibayar', $order->status_pembayaran);
        $this->assertSame($this->mechanic->id_user, $order->riwayatStatus()->first()->id_user);
        $this->assertDatabaseHas('notifikasi', ['id_user' => $this->customer->id_user, 'tipe' => $target]);
        $this->patchJson($this->url($task), ['target' => $target])->assertUnprocessable();
        $this->assertSame(1, $order->riwayatStatus()->count());
        $this->assertSame($target === 'selesai_servis' ? 2 : 1, Notifikasi::count());
        if ($target === 'selesai_servis') {
            $this->assertSame('selesai', $task->fresh()->status);
            $this->assertNotNull($task->fresh()->tanggal_selesai);
            $this->assertNotNull($order->tanggal_selesai);
            $this->assertDatabaseCount('pembayaran', 0);
            $this->get($this->url($task))->assertOk()->assertDontSee('name="target"', false);
        }
        $this->actingAs($this->customer)->get('/dashboard')->assertOk()->assertViewHas('activeOrder', fn ($active) => $active['statusKey'] === $target && $active['mechanic'] === 'Teknisi Kerja');
        $this->get('/dashboard/pelanggan/pesanan/'.$order->id_servis)->assertOk()->assertSee('Busi perlu diganti')->assertSee('Busi diganti dan diuji')->assertSee(MechanicTaskService::ACTIONS[$target][1]);
    }

    public static function invalidTransitions(): array
    {
        return [['panggilan', 'mekanik_ditugaskan', 'ditugaskan', 'menuju_lokasi'], ['panggilan', 'mekanik_ditugaskan', 'diterima', 'tiba_di_lokasi'], ['panggilan', 'mekanik_ditugaskan', 'diterima', 'pemeriksaan'], ['panggilan', 'mekanik_ditugaskan', 'diterima', 'dalam_perbaikan'], ['bengkel', 'mekanik_ditugaskan', 'diterima', 'menuju_lokasi'], ['bengkel', 'mekanik_ditugaskan', 'diterima', 'tiba_di_lokasi'], ['bengkel', 'pemeriksaan', 'diterima', 'selesai_servis'], ['panggilan', 'dibatalkan', 'diterima', 'menuju_lokasi'], ['panggilan', 'selesai', 'selesai', 'pemeriksaan'], ['panggilan', 'selesai_servis', 'selesai', 'selesai']];
    }

    #[DataProvider('invalidTransitions')]
    public function test_skip_transit_before_accept_and_closed_transitions_are_rejected(string $kind, string $from, string $assignment, string $target): void
    {
        $task = $this->task($kind, $from, $assignment);
        $this->actingAs($this->mechanic)->patchJson($this->url($task), ['target' => $target])->assertUnprocessable();
        $this->assertSame($from, $task->servis->fresh()->status_servis);
        $this->assertDatabaseCount('riwayat_status', 0);
        $this->assertDatabaseCount('notifikasi', 0);
    }

    public function test_inspection_required_and_notes_required_with_atomic_validation_and_escaped_input(): void
    {
        $task = $this->task('bengkel', 'pemeriksaan', 'diterima');
        $this->actingAs($this->mechanic);
        $this->patchJson($this->url($task), ['target' => 'dalam_perbaikan', 'hasil_pemeriksaan' => '   '])->assertUnprocessable()->assertJsonValidationErrors('hasil_pemeriksaan');
        $this->patch($this->url($task), ['target' => 'catatan', 'expected_status' => 'pemeriksaan', 'hasil_pemeriksaan' => '<script>test</script>', 'catatan_mekanik' => 'Draft'])->assertRedirect();
        $this->get($this->url($task))->assertOk()->assertSee('&lt;script&gt;test&lt;/script&gt;', false)->assertDontSee('<script>test</script>', false);
        $this->assertDatabaseCount('riwayat_status', 0);
        $this->patch($this->url($task), ['target' => 'dalam_perbaikan'])->assertRedirect();
        $this->patchJson($this->url($task), ['target' => 'selesai_servis', 'catatan_mekanik' => ' '])->assertUnprocessable()->assertJsonValidationErrors('catatan_mekanik');
        $this->assertSame('Draft', $task->servis->fresh()->catatan_mekanik);
        $this->patchJson($this->url($task), ['target' => 'catatan', 'expected_status' => 'pemeriksaan', 'hasil_pemeriksaan' => 'stale'])->assertUnprocessable();
        $this->patchJson($this->url($task), ['target' => 'catatan', 'expected_status' => 'dalam_perbaikan', 'catatan_mekanik' => str_repeat('a', 5001)])->assertUnprocessable();
    }

    public function test_stats_filters_search_pagination_and_completed_history_are_owned(): void
    {
        $pending = $this->task();
        $active = $this->task('bengkel', 'pemeriksaan', 'diterima');
        $done = $this->task('bengkel', 'selesai_servis', 'selesai');
        $done->forceFill(['tanggal_selesai' => now()])->save();
        $other = User::factory()->create(['level' => 2]);
        $foreign = $this->task('bengkel', 'pemeriksaan', 'diterima', $other);
        $this->actingAs($this->mechanic);
        $r = $this->get('/dashboard/mekanik')->assertOk()->assertDontSee($foreign->servis->kode_servis);
        $this->assertSame([2, 1, 1, 1], array_column($r->viewData('stats'), 2));
        foreach (['perlu_diterima' => $pending, 'aktif' => $active, 'selesai' => $done] as $filter => $expected) {
            $this->get('/dashboard/mekanik/tugas?filter='.$filter)->assertOk()->assertViewHas('tasks', fn ($tasks) => $tasks->count() === 1 && $tasks->first()->id_penugasan === $expected->id_penugasan);
        }
        foreach ([$pending->servis->kode_servis, 'Pemilik Kendaraan', 'Avanza', 'BP 4040 TEST'] as $term) {
            $this->get('/dashboard/mekanik/tugas?q='.urlencode($term))->assertOk()->assertSee($pending->servis->kode_servis);
        }
        $this->get($this->url($done))->assertOk()->assertDontSee('name="target"', false)->assertDontSee('Terima Tugas');
        for ($i = 0; $i < 12; $i++) {
            $this->task();
        }
        $r = $this->get('/dashboard/mekanik/tugas?filter=perlu_diterima&q=Avanza')->assertOk();
        $this->assertCount(12, $r->viewData('tasks'));
        parse_str(parse_url($r->viewData('tasks')->nextPageUrl(), PHP_URL_QUERY), $query);
        $this->assertSame(['filter' => 'perlu_diterima', 'q' => 'Avanza', 'page' => '2'], $query);
    }

    public function test_map_uses_readonly_saved_coordinates_and_sparepart_is_readonly(): void
    {
        $task = $this->task();
        $part = DB::table('sparepart')->insertGetId(['nama_sparepart' => 'Filter Aktual', 'harga' => 150000, 'stok' => 4, 'jenis_kendaraan' => 'mobil', 'status' => 'aktif'], 'id_sparepart');
        DB::table('detail_servis')->insert(['id_servis' => $task->id_servis, 'id_sparepart' => $part, 'jumlah' => 1, 'harga_satuan' => 150000, 'subtotal' => 150000]);
        $this->actingAs($this->mechanic)->get($this->url($task))->assertOk()->assertSee('data-location-readonly', false)->assertSee('1.1300000')->assertSee('104.0550000')->assertSee('Alamat tersimpan dan patokan gerbang')->assertSee('Filter Aktual')->assertSee('Rp 170.000')->assertSee('noopener noreferrer', false)->assertDontSee('name="id_sparepart"', false)->assertDontSee('data-location-picker', false);
    }

    public function test_superseded_assignment_is_not_visible_or_mutable(): void
    {
        $task = $this->task();
        PenugasanMekanik::forceCreate(['id_servis' => $task->id_servis, 'id_mekanik' => User::factory()->create(['level' => 2])->id_user, 'id_admin' => $this->admin->id_user, 'tanggal_ditugaskan' => now(), 'status' => 'ditugaskan']);
        $this->actingAs($this->mechanic)->get($this->url($task))->assertNotFound();
        $this->post($this->url($task).'/accept')->assertNotFound();
        $this->get('/dashboard/mekanik')->assertDontSee($task->servis->kode_servis);
    }

    public function test_transaction_rollback_keeps_order_assignment_timeline_and_notifications_consistent(): void
    {
        $task = $this->task('bengkel', 'dalam_perbaikan', 'diterima');
        $task->servis->forceFill(['hasil_pemeriksaan' => 'Inspeksi', 'catatan_mekanik' => 'Tindakan'])->save();
        DB::beginTransaction();
        app(MechanicTaskService::class)->update($this->mechanic, $task->id_penugasan, 'selesai_servis', []);
        DB::rollBack();
        $this->assertSame('dalam_perbaikan', $task->servis->fresh()->status_servis);
        $this->assertSame('diterima', $task->fresh()->status);
        $this->assertDatabaseCount('notifikasi', 0);
        $this->assertDatabaseCount('riwayat_status', 0);
    }
}
