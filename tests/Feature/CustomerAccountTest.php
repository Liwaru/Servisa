<?php

namespace Tests\Feature;

use App\Models\Pembayaran;
use App\Models\RiwayatStatus;
use App\Models\Servis;
use App\Models\User;
use App\Services\CustomerNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    use RefreshDatabase;

    private function order(string $status = 'selesai_servis', ?User $user = null): Servis
    {
        $user ??= User::factory()->create(['level' => 1]);
        $vehicle = DB::table('kendaraan')->insertGetId(['id_pelanggan' => $user->id_user, 'jenis_kendaraan' => 'mobil', 'merk' => 'Toyota', 'model' => 'Avanza', 'no_polisi' => 'BP '.random_int(10000, 99999999)], 'id_kendaraan');

        return Servis::forceCreate(['id_pelanggan' => $user->id_user, 'id_kendaraan' => $vehicle, 'kode_servis' => 'TEST-'.$vehicle, 'jenis_servis' => 'bengkel', 'keluhan' => 'Mesin bergetar', 'total_biaya' => 500000, 'biaya_panggilan' => 20000, 'status_servis' => $status, 'status_pembayaran' => 'belum_dibayar', 'tanggal_selesai' => $status === 'selesai' ? now() : null, 'hasil_pemeriksaan' => 'Busi aus', 'catatan_mekanik' => 'Busi diganti']);
    }

    private function url(Servis $order): string
    {
        return '/dashboard/pelanggan/pembayaran/'.$order->id_servis;
    }

    public function test_bills_are_real_owned_and_cancelled_orders_are_not_active_bills(): void
    {
        $own = $this->order('menunggu');
        $foreign = $this->order();
        $cancelled = $this->order('dibatalkan', $own->pelanggan);
        $response = $this->actingAs($own->pelanggan)->get('/dashboard/pelanggan/pembayaran')->assertOk()->assertSee($own->kode_servis)->assertSee('Menunggu penyelesaian servis.')->assertDontSee($foreign->kode_servis)->assertDontSee($cancelled->kode_servis);
        $this->assertCount(1, $response->viewData('bills'));
    }

    public static function channels(): array
    {
        return array_map(fn ($c) => [$c], ['qris', 'gopay', 'dana', 'ovo', 'shopeepay']);
    }

    #[DataProvider('channels')]
    public function test_legacy_electronic_payment_endpoint_cannot_mark_paid(string $channel): void
    {
        $order = $this->order();
        $this->actingAs($order->pelanggan)->postJson($this->url($order), ['channel' => $channel, 'confirmation' => 1])->assertUnprocessable();
        $this->assertDatabaseCount('pembayaran', 0);
        $this->assertSame('belum_dibayar', $order->fresh()->status_pembayaran);
    }

    public static function ineligible(): array
    {
        return array_map(fn ($s) => [$s], ['menunggu', 'diterima', 'mekanik_ditugaskan', 'menuju_lokasi', 'tiba_di_lokasi', 'pemeriksaan', 'dalam_perbaikan', 'dibatalkan']);
    }

    #[DataProvider('ineligible')]
    public function test_unfinished_or_cancelled_payment_rejected(string $status): void
    {
        $order = $this->order($status);
        $this->actingAs($order->pelanggan)->postJson($this->url($order), ['channel' => 'qris', 'confirmation' => 1])->assertUnprocessable();
        $this->assertDatabaseCount('pembayaran', 0);
        $this->assertSame('belum_dibayar', $order->fresh()->status_pembayaran);
    }

    public function test_cash_remains_pending_and_cannot_be_resubmitted_or_converted(): void
    {
        $order = $this->order('selesai');
        $this->actingAs($order->pelanggan);
        $this->post($this->url($order), ['channel' => 'cash', 'confirmation' => 1])->assertRedirect();
        $order->refresh();
        $this->assertSame('belum_dibayar', $order->status_pembayaran);
        $this->assertSame('menunggu', $order->pembayaran->status);
        $this->assertNull($order->pembayaran->tanggal_bayar);
        $this->postJson($this->url($order), ['channel' => 'qris', 'confirmation' => 1])->assertUnprocessable();
        $this->get($this->url($order).'/invoice')->assertNotFound();
    }

    public function test_payment_requires_confirmation_and_known_channel(): void
    {
        $order = $this->order();
        $this->actingAs($order->pelanggan);
        $this->postJson($this->url($order), ['channel' => 'qris'])->assertUnprocessable();
        $this->postJson($this->url($order), ['channel' => 'invalid', 'confirmation' => 1])->assertUnprocessable();
        $this->assertDatabaseCount('pembayaran', 0);
    }

    public function test_invoice_contains_real_lines_and_only_owner_can_access_payment_or_invoice(): void
    {
        $order = $this->order();
        DB::table('detail_servis')->insert(['id_servis' => $order->id_servis, 'keterangan' => 'Perawatan aktual', 'jumlah' => 2, 'harga_satuan' => 240000, 'subtotal' => 480000]);
        Pembayaran::forceCreate(['id_servis' => $order->id_servis, 'metode' => 'qris', 'payment_channel' => 'qris', 'jumlah' => $order->total_biaya, 'status' => 'berhasil', 'tanggal_bayar' => now(), 'is_simulation' => true]);
        $order->forceFill(['status_pembayaran' => 'sudah_dibayar'])->save();
        $this->actingAs($order->pelanggan)->get($this->url($order).'/invoice')->assertOk()->assertSee('Perawatan aktual')->assertSee('Rp 480.000')->assertSee('Rp 20.000')->assertSee('Rp 500.000')->assertSee('LUNAS')->assertSee('Cetak Invoice');
        $this->actingAs(User::factory()->create(['level' => 1]));
        $this->get($this->url($order))->assertNotFound();
        $this->get($this->url($order).'/invoice')->assertNotFound();
        $this->postJson($this->url($order), ['channel' => 'cash', 'confirmation' => 1])->assertNotFound();
    }

    public function test_history_ownership_status_period_search_and_detail(): void
    {
        $this->travelTo(now()->setDate(2026, 9, 14)->setTime(12, 0));
        $done = $this->order('selesai');
        $user = $done->pelanggan;
        $old = $this->order('selesai', $user);
        $old->forceFill(['tanggal_selesai' => now()->subMonths(5)])->save();
        $active = $this->order('menunggu', $user);
        $foreign = $this->order('selesai');
        $cancelled = $this->order('dibatalkan', $user);
        $this->actingAs($user);
        $response = $this->get('/dashboard/pelanggan/riwayat')->assertOk()->assertSee($done->kode_servis)->assertSee($old->kode_servis)->assertDontSee($foreign->kode_servis);
        $this->assertSame([$done->id_servis, $old->id_servis], $response->viewData('history')->pluck('id_servis')->all());
        foreach (['bulan', 'tiga-bulan'] as $period) {
            $this->get('/dashboard/pelanggan/riwayat?periode='.$period)->assertSee($done->kode_servis)->assertDontSee($old->kode_servis);
        }
        $this->get('/dashboard/pelanggan/riwayat?periode=tahun')->assertSee($old->kode_servis);
        $this->get('/dashboard/pelanggan/riwayat?q='.$old->kode_servis)->assertSee($old->kode_servis)->assertDontSee($done->kode_servis);
        $this->get('/dashboard/pelanggan/riwayat?q=Avanza')->assertSee($done->kode_servis);
        $this->get('/dashboard/pelanggan/riwayat?status=dibatalkan')->assertSee($cancelled->kode_servis)->assertDontSee($done->kode_servis);
        $this->get('/dashboard/pelanggan/pesanan/'.$done->id_servis)->assertOk()->assertSee('Busi aus')->assertSee('Busi diganti')->assertSee('Bayar Sekarang');
    }

    public function test_notifications_events_deduplicate_and_latest_five_and_badges_are_real(): void
    {
        $order = $this->order();
        $service = app(CustomerNotificationService::class);
        foreach (['menunggu', 'diterima', 'mekanik_ditugaskan', 'menuju_lokasi', 'tiba_di_lokasi', 'pemeriksaan', 'dalam_perbaikan', 'selesai_servis', 'selesai', 'dibatalkan'] as $status) {
            $event = RiwayatStatus::forceCreate(['id_servis' => $order->id_servis, 'status' => $status, 'waktu' => now()]);
            $service->status($event);
        }
        $this->assertSame(11, $service->unreadCount($order->pelanggan));
        $this->assertCount(5, $service->latest($order->pelanggan));
        $this->assertSame('dibatalkan', $service->latest($order->pelanggan)->first()->tipe);
        $this->actingAs($order->pelanggan)->get('/dashboard')->assertOk()->assertSee('11 notifikasi belum dibaca')->assertSee('Notifikasi: 11 belum dibaca')->assertSee('Lihat Semua Notifikasi');
        $item = $service->latest($order->pelanggan)->first();
        $this->post('/dashboard/pelanggan/notifikasi/'.$item->id_notifikasi.'/open')->assertRedirect('/dashboard/pelanggan/pesanan/'.$order->id_servis);
        $this->assertNotNull($item->fresh()->dibaca_at);
        $this->get('/dashboard')->assertSee('10 notifikasi belum dibaca')->assertSee('Notifikasi: 10 belum dibaca');
        $this->post('/dashboard/pelanggan/notifikasi/read-all')->assertRedirect();
        $this->assertSame(0, $service->unreadCount($order->pelanggan));
        $this->get('/dashboard')->assertDontSee('class="d-count"', false)->assertDontSee('class="account-bell-count"', false);
    }

    public function test_notification_ownership_and_mark_all_are_isolated(): void
    {
        $own = User::factory()->create(['level' => 1]);
        $other = User::factory()->create(['level' => 1]);
        $service = app(CustomerNotificationService::class);
        $a = $service->create($own->id_user, 'own', 'Own update', 'Own message', 'menunggu', '/dashboard/pelanggan/pesanan/1');
        $b = $service->create($other->id_user, 'foreign', 'Secret update', 'Secret message', 'menunggu', '/dashboard/pelanggan/pesanan/2');
        $this->actingAs($own)->get('/dashboard/pelanggan/notifikasi')->assertOk()->assertSee('Own message')->assertDontSee('Secret message');
        $this->post('/dashboard/pelanggan/notifikasi/'.$b->id_notifikasi.'/open')->assertNotFound();
        $this->post('/dashboard/pelanggan/notifikasi/read-all')->assertRedirect();
        $this->assertNotNull($a->fresh()->dibaca_at);
        $this->assertNull($b->fresh()->dibaca_at);
    }

    public function test_reopening_notification_preserves_first_read_time(): void
    {
        $order = $this->order();
        $service = app(CustomerNotificationService::class);
        $item = $service->create($order->id_pelanggan, 'first-read', 'Update', 'Message', 'menunggu', '/dashboard/pelanggan/pesanan/'.$order->id_servis);
        $this->actingAs($order->pelanggan);
        $url = '/dashboard/pelanggan/notifikasi/'.$item->id_notifikasi.'/open';
        $this->post($url)->assertRedirect();
        $first = $item->fresh()->dibaca_at->toDateTimeString();
        $this->travel(10)->minutes();
        $this->post($url)->assertRedirect();
        $this->assertSame($first, $item->fresh()->dibaca_at->toDateTimeString());
        $this->post('/dashboard/pelanggan/notifikasi/read-all')->assertRedirect();
        $this->assertSame($first, $item->fresh()->dibaca_at->toDateTimeString());
    }

    public function test_history_pagination_preserves_filters_and_plate_search(): void
    {
        $user = User::factory()->create(['level' => 1]);
        for ($i = 0; $i < 11; $i++) {
            $order = $this->order('selesai', $user);
        }
        $this->actingAs($user);
        $response = $this->get('/dashboard/pelanggan/riwayat?status=selesai&periode=bulan&q=Avanza')->assertOk();
        $history = $response->viewData('history');
        $this->assertSame(11, $history->total());
        $this->assertCount(10, $history);
        parse_str(parse_url($history->nextPageUrl(), PHP_URL_QUERY), $query);
        $this->assertSame(['status' => 'selesai', 'periode' => 'bulan', 'q' => 'Avanza', 'page' => '2'], $query);
        $this->get($history->nextPageUrl())->assertOk()->assertViewHas('history', fn ($page) => $page->count() === 1);
        $plate = $order->kendaraan->no_polisi;
        $this->get('/dashboard/pelanggan/riwayat?q='.urlencode($plate))->assertOk()->assertViewHas('history', fn ($page) => $page->total() === 1 && $page->first()->id_servis === $order->id_servis);
    }

    public function test_backfill_is_idempotent_and_rollback_removes_notifications_with_payment(): void
    {
        $order = $this->order();
        DB::table('riwayat_status')->insert(['id_servis' => $order->id_servis, 'status' => 'menunggu', 'waktu' => now()]);
        $this->artisan('servisa:notifications-backfill')->assertSuccessful();
        $this->artisan('servisa:notifications-backfill')->assertSuccessful();
        $this->assertDatabaseCount('notifikasi', 1);
        DB::beginTransaction();
        Pembayaran::forceCreate(['id_servis' => $order->id_servis, 'metode' => 'qris', 'payment_channel' => 'qris', 'jumlah' => $order->total_biaya, 'status' => 'berhasil', 'tanggal_bayar' => now(), 'is_simulation' => true]);
        $order->forceFill(['status_pembayaran' => 'sudah_dibayar'])->save();
        DB::rollBack();
        $this->assertDatabaseCount('pembayaran', 0);
        $this->assertDatabaseCount('notifikasi', 1);
        $this->assertSame('belum_dibayar', $order->fresh()->status_pembayaran);
    }
}
