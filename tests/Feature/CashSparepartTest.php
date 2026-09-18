<?php

namespace Tests\Feature;

use App\Models\DetailServis;
use App\Models\Pembayaran;
use App\Models\PenugasanMekanik;
use App\Models\Servis;
use App\Models\Sparepart;
use App\Models\User;
use App\Services\CustomerPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CashSparepartTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $mechanic;

    private User $admin;

    private Servis $order;

    private PenugasanMekanik $task;

    private Sparepart $part;

    private string $partsUrl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = User::factory()->create(['level' => 1, 'status_akun' => 'aktif']);
        $this->mechanic = User::factory()->create(['level' => 2, 'status_akun' => 'aktif']);
        $this->admin = User::factory()->create(['level' => 3, 'status_akun' => 'aktif']);
        $vehicle = DB::table('kendaraan')->insertGetId(['id_pelanggan' => $this->customer->id_user, 'jenis_kendaraan' => 'mobil', 'merk' => 'Toyota', 'model' => 'Avanza', 'no_polisi' => 'BP CASH TEST'], 'id_kendaraan');
        $this->order = Servis::forceCreate(['kode_servis' => 'CASH-PART-TEST', 'keluhan' => 'Mesin bergetar', 'id_pelanggan' => $this->customer->id_user, 'id_kendaraan' => $vehicle, 'jenis_servis' => 'panggilan', 'status_servis' => 'pemeriksaan', 'status_pembayaran' => 'belum_dibayar', 'total_biaya' => 170000, 'biaya_panggilan' => 20000, 'tanggal_servis' => now(), 'hasil_pemeriksaan' => 'Pemeriksaan selesai', 'catatan_mekanik' => 'Komponen diperbaiki']);
        DetailServis::forceCreate(['id_servis' => $this->order->id_servis, 'jumlah' => 1, 'harga_satuan' => 150000, 'subtotal' => 150000, 'keterangan' => 'Jasa snapshot']);
        $this->task = PenugasanMekanik::forceCreate(['id_servis' => $this->order->id_servis, 'id_mekanik' => $this->mechanic->id_user, 'id_admin' => $this->admin->id_user, 'status' => 'diterima', 'tanggal_ditugaskan' => now()]);
        $this->part = Sparepart::forceCreate(['nama_sparepart' => 'Filter Snapshot', 'jenis_kendaraan' => 'mobil', 'harga' => 12500, 'stok' => 5, 'status' => 'aktif']);
        $this->partsUrl = '/dashboard/mekanik/tugas/'.$this->task->id_penugasan.'/sparepart';
    }

    private function add(int $quantity = 1)
    {
        return $this->actingAs($this->mechanic)->postJson($this->partsUrl, ['id_sparepart' => $this->part->id_sparepart, 'jumlah' => $quantity, 'total_biaya' => 1]);
    }

    private function line(): DetailServis
    {
        return $this->order->detailServis()->whereNotNull('id_sparepart')->firstOrFail();
    }

    private function pending(): Pembayaran
    {
        $this->order->forceFill(['status_servis' => 'selesai_servis', 'tanggal_selesai' => now()->subHour()])->save();
        app(CustomerPaymentService::class)->pay($this->customer, $this->order->id_servis, 'cash');

        return $this->order->pembayaran()->firstOrFail();
    }

    private function confirmUrl(Pembayaran $payment): string
    {
        return '/dashboard/admin/pembayaran-tunai/'.$payment->id_pembayaran.'/confirm';
    }

    public function test_cash_confirmation_completes_payment_history_notification_and_invoice_once(): void
    {
        $this->add(2)->assertRedirect();
        $payment = $this->pending();
        $finishedAt = $this->order->tanggal_selesai->toDateTimeString();
        $this->assertSame('menunggu', $payment->status);
        $this->assertSame('belum_dibayar', $this->order->fresh()->status_pembayaran);
        $this->assertSame('selesai_servis', $this->order->fresh()->status_servis);
        $this->assertSame('195000.00', $payment->jumlah);
        $invoice = '/dashboard/pelanggan/pembayaran/'.$this->order->id_servis.'/invoice';
        $this->actingAs($this->customer)->get($invoice)->assertNotFound();
        $this->actingAs($this->admin)->get('/dashboard/admin/pembayaran-tunai')->assertOk()->assertSee('CASH-PART-TEST')->assertSee('Konfirmasi Pembayaran');
        $this->postJson($this->confirmUrl($payment))->assertRedirect();
        $this->assertSame('berhasil', $payment->fresh()->status);
        $this->assertSame($this->admin->id_user, $payment->fresh()->id_penerima);
        $this->assertNotNull($payment->fresh()->tanggal_bayar);
        $this->assertFalse($payment->fresh()->is_simulation);
        $this->assertSame('sudah_dibayar', $this->order->fresh()->status_pembayaran);
        $this->assertSame('selesai', $this->order->fresh()->status_servis);
        $this->assertSame($finishedAt, $this->order->fresh()->tanggal_selesai->toDateTimeString());
        $this->assertDatabaseHas('riwayat_status', ['id_servis' => $this->order->id_servis, 'catatan' => 'Pembayaran tunai telah dikonfirmasi dan servis telah diselesaikan.']);
        $this->assertDatabaseHas('notifikasi', ['event_key' => 'payment:'.$payment->id_pembayaran, 'judul' => 'Pembayaran Berhasil']);
        $counts = [DB::table('notifikasi')->count(), DB::table('riwayat_status')->count()];
        $this->postJson($this->confirmUrl($payment))->assertUnprocessable();
        $this->assertSame($counts, [DB::table('notifikasi')->count(), DB::table('riwayat_status')->count()]);
        $this->actingAs($this->customer)->get($invoice)->assertOk()->assertSee('Filter Snapshot')->assertSee('195.000');
        $this->actingAs(User::factory()->create(['level' => 1]))->get($invoice)->assertNotFound();
    }

    public static function nonAdminRoles(): array
    {
        return [[1], [2], [4]];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_only_admin_can_list_or_confirm_cash(int $level): void
    {
        $payment = $this->pending();
        $this->actingAs(User::factory()->create(['level' => $level]))->get('/dashboard/admin/pembayaran-tunai')->assertForbidden();
        $this->postJson($this->confirmUrl($payment))->assertForbidden();
        $this->assertSame('menunggu', $payment->fresh()->status);
    }

    public static function invalidCash(): array
    {
        return [['payment', 'metode', 'transfer'], ['payment', 'payment_channel', 'qris'], ['payment', 'midtrans_order_id', 'SANDBOX-123'], ['payment', 'jumlah', 1], ['payment', 'status', 'gagal'], ['order', 'status_servis', 'dalam_perbaikan'], ['order', 'status_pembayaran', 'sudah_dibayar']];
    }

    #[DataProvider('invalidCash')]
    public function test_invalid_or_electronic_payment_cannot_be_confirmed(string $model, string $field, mixed $value): void
    {
        $payment = $this->pending();
        ($model === 'payment' ? $payment : $this->order)->forceFill([$field => $value])->save();
        $this->actingAs($this->admin)->postJson($this->confirmUrl($payment))->assertUnprocessable();
        $this->assertNull($payment->fresh()->id_penerima);
        $this->assertDatabaseCount('riwayat_status', 0);
    }

    public function test_stock_deltas_snapshot_totals_and_shared_views(): void
    {
        $this->add(2)->assertRedirect();
        $line = $this->line();
        $this->assertSame(3, $this->part->fresh()->stok);
        $this->assertSame('195000.00', $this->order->fresh()->total_biaya);
        $this->part->forceFill(['harga' => 99000, 'nama_sparepart' => 'Master renamed'])->save();
        $this->patchJson($this->partsUrl.'/'.$line->id_detail, ['jumlah' => 4])->assertRedirect();
        $this->assertSame(1, $this->part->fresh()->stok);
        $this->assertSame('12500.00', $line->fresh()->harga_satuan);
        $this->assertSame('Filter Snapshot', $line->fresh()->nama_sparepart_snapshot);
        $this->assertSame('220000.00', $this->order->fresh()->total_biaya);
        $this->patchJson($this->partsUrl.'/'.$line->id_detail, ['jumlah' => 1])->assertRedirect();
        $this->assertSame(4, $this->part->fresh()->stok);
        $this->get('/dashboard/mekanik/tugas/'.$this->task->id_penugasan)->assertOk()->assertSee('Sparepart Digunakan')->assertSee('Filter Snapshot');
        $this->actingAs($this->customer)->get('/dashboard/pelanggan/pesanan/'.$this->order->id_servis)->assertOk()->assertSee('Sparepart Digunakan')->assertSee('Filter Snapshot');
        $this->actingAs($this->admin)->get('/dashboard/admin/pesanan/'.$this->order->id_servis)->assertOk()->assertSee('Filter Snapshot');
        $this->actingAs($this->mechanic)->deleteJson($this->partsUrl.'/'.$line->id_detail)->assertRedirect();
        $this->assertSame(5, $this->part->fresh()->stok);
        $this->assertSame('170000.00', $this->order->fresh()->total_biaya);
        $this->deleteJson($this->partsUrl.'/'.$line->id_detail)->assertNotFound();
        $this->assertSame(5, $this->part->fresh()->stok);
    }

    public function test_repeated_add_merges_without_repricing_snapshot(): void
    {
        $this->add(1)->assertRedirect();
        $this->part->forceFill(['harga' => 90000])->save();
        $this->add(2)->assertRedirect();
        $this->assertSame(3, $this->line()->jumlah);
        $this->assertSame(3, $this->line()->stok_dikurangi);
        $this->assertSame('37500.00', $this->line()->subtotal);
        $this->assertSame(1, $this->order->detailServis()->whereNotNull('id_sparepart')->count());
    }

    public static function invalidParts(): array
    {
        return [['status', 'nonaktif'], ['jenis_kendaraan', 'motor'], ['stok', 0]];
    }

    #[DataProvider('invalidParts')]
    public function test_invalid_inventory_rejected_atomically(string $field, mixed $value): void
    {
        $this->part->forceFill([$field => $value])->save();
        $stock = $this->part->stok;
        $this->add()->assertUnprocessable();
        $this->assertSame($stock, $this->part->fresh()->stok);
        $this->assertDatabaseCount('detail_servis', 1);
        $this->assertSame('170000.00', $this->order->fresh()->total_biaya);
    }

    public function test_common_part_allowed_and_quantity_validation_rolls_back(): void
    {
        $this->part->forceFill(['jenis_kendaraan' => 'semua'])->save();
        $this->add()->assertRedirect();
        foreach ([0, -1, 6, 100001] as $qty) {
            $this->patchJson($this->partsUrl.'/'.$this->line()->id_detail, ['jumlah' => $qty])->assertUnprocessable();
        }
        $this->assertSame(4, $this->part->fresh()->stok);
        $this->assertSame(1, $this->line()->jumlah);
    }

    public function test_wrong_mechanic_and_other_roles_cannot_mutate_inventory(): void
    {
        $this->actingAs(User::factory()->create(['level' => 2, 'status_akun' => 'aktif']))->postJson($this->partsUrl, ['id_sparepart' => $this->part->id_sparepart, 'jumlah' => 1])->assertNotFound();
        foreach ([1, 3, 4] as $role) {
            $this->actingAs(User::factory()->create(['level' => $role]))->postJson($this->partsUrl, ['id_sparepart' => $this->part->id_sparepart, 'jumlah' => 1])->assertForbidden();
        }
        $this->assertSame(5, $this->part->fresh()->stok);
    }

    public static function readonlyStages(): array
    {
        return [['menunggu'], ['mekanik_ditugaskan'], ['selesai_servis'], ['selesai'], ['dibatalkan']];
    }

    #[DataProvider('readonlyStages')]
    public function test_noneditable_stages_reject_all_stock_mutations(string $stage): void
    {
        $this->add()->assertRedirect();
        $line = $this->line();
        $this->order->forceFill(['status_servis' => $stage])->save();
        $this->add()->assertUnprocessable();
        $this->patchJson($this->partsUrl.'/'.$line->id_detail, ['jumlah' => 2])->assertUnprocessable();
        $this->deleteJson($this->partsUrl.'/'.$line->id_detail)->assertUnprocessable();
        $this->assertSame(4, $this->part->fresh()->stok);
    }

    public function test_unaccepted_assignment_is_not_editable(): void
    {
        $this->task->forceFill(['status' => 'ditugaskan'])->save();
        $this->add()->assertUnprocessable();
        $this->assertSame(5, $this->part->fresh()->stok);
    }

    public function test_cancellation_restores_only_tracked_stock_once_and_preserves_history(): void
    {
        DetailServis::forceCreate(['id_servis' => $this->order->id_servis, 'id_sparepart' => $this->part->id_sparepart, 'jumlah' => 9, 'harga_satuan' => 100, 'subtotal' => 900, 'keterangan' => 'Legacy untracked']);
        $this->add(2)->assertRedirect();
        $url = '/dashboard/admin/pesanan/'.$this->order->id_servis.'/cancel-work';
        $this->actingAs($this->admin)->postJson($url, ['alasan' => 'Pelanggan membatalkan pekerjaan'])->assertRedirect();
        $this->assertSame(5, $this->part->fresh()->stok);
        $this->assertSame('dibatalkan', $this->order->fresh()->status_servis);
        $this->assertDatabaseHas('notifikasi', ['event_key'=>'servis:'.$this->order->id_servis.':dibatalkan','judul'=>'Pesanan servis dibatalkan']);
        $this->assertSame(0, (int) $this->order->detailServis()->sum('stok_dikurangi'));
        $this->assertDatabaseCount('detail_servis', 3);
        $this->postJson($url, ['alasan' => 'Ulang'])->assertUnprocessable();
        $this->assertSame(5, $this->part->fresh()->stok);
        $this->assertDatabaseCount('riwayat_status', 1);
    }

    public function test_legacy_line_cannot_restore_stock_that_was_never_reserved(): void
    {
        $line = DetailServis::forceCreate(['id_servis' => $this->order->id_servis, 'id_sparepart' => $this->part->id_sparepart, 'jumlah' => 2, 'harga_satuan' => 100, 'subtotal' => 200]);
        $this->actingAs($this->mechanic)->deleteJson($this->partsUrl.'/'.$line->id_detail)->assertUnprocessable();
        $this->assertSame(5, $this->part->fresh()->stok);
    }

    public function test_finish_recalculates_from_snapshots_and_locks_lines(): void
    {
        $this->add(2)->assertRedirect();
        $this->order->forceFill(['total_biaya' => 1, 'status_servis' => 'dalam_perbaikan'])->save();
        $this->patchJson('/dashboard/mekanik/tugas/'.$this->task->id_penugasan, ['target' => 'selesai_servis', 'total_biaya' => 1])->assertRedirect();
        $this->assertSame('195000.00', $this->order->fresh()->total_biaya);
        $this->assertSame('selesai_servis', $this->order->fresh()->status_servis);
        $this->assertSame('belum_dibayar',$this->order->fresh()->status_pembayaran);
        $this->add()->assertUnprocessable();
    }
}
