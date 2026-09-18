<?php

namespace Tests\Feature;

use App\Models\MidtransPaymentAttempt;
use App\Models\Servis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    private Servis $order;
    private array $gatewayStatus = [];
    private int $tokens = 0;
    private bool $creationFailure = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['midtrans.is_production' => false, 'midtrans.server_key' => 'sandbox-unit-test-server-key', 'midtrans.client_key' => 'sandbox-unit-test-client-key']);
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            if ($request->method() === 'POST' && $this->creationFailure) return Http::response([], 500);
            if ($request->method() === 'POST') return Http::response(['token' => 'test-token-'.++$this->tokens], 201);
            return Http::response($this->gatewayStatus ?: ['status_code' => '404'], $this->gatewayStatus ? 200 : 404);
        });
        $user = User::factory()->create(['level' => 1, 'nama_lengkap' => 'Nama Aktual', 'email' => null]);
        $vehicle = DB::table('kendaraan')->insertGetId(['id_pelanggan' => $user->id_user, 'jenis_kendaraan' => 'mobil', 'merk' => 'Toyota', 'model' => 'Avanza', 'no_polisi' => 'BP 1212 MID'], 'id_kendaraan');
        $this->order = Servis::forceCreate(['id_pelanggan' => $user->id_user, 'id_kendaraan' => $vehicle, 'kode_servis' => 'MIDTRANS-TEST', 'jenis_servis' => 'panggilan', 'keluhan' => 'Mesin bergetar', 'status_servis' => 'selesai_servis', 'status_pembayaran' => 'belum_dibayar', 'biaya_panggilan' => 20000, 'total_biaya' => 500000]);
        DB::table('detail_servis')->insert(['id_servis' => $this->order->id_servis, 'keterangan' => 'Perawatan Aktual', 'jumlah' => 2, 'harga_satuan' => 240000, 'subtotal' => 480000]);
        $this->actingAs($user);
    }

    private function url(string $suffix = ''): string { return '/dashboard/pelanggan/pembayaran/'.$this->order->id_servis.$suffix; }

    public function test_snap_item_name_preserves_sparepart_snapshot_after_master_rename(): void
    {
        $part = \App\Models\Sparepart::forceCreate(['nama_sparepart'=>'Master baru','jenis_kendaraan'=>'semua','harga'=>999999,'stok'=>10,'status'=>'aktif']);
        $this->order->detailServis()->first()->forceFill(['id_sparepart'=>$part->id_sparepart,'nama_sparepart_snapshot'=>'Filter historis'])->save();
        $this->createAttempt();
        Http::assertSent(fn($request)=>$request->method()==='POST' && $request['item_details'][0]['name']==='Filter historis (2 unit)' && $request['item_details'][0]['price']===480000);
    }

    private function createAttempt(): MidtransPaymentAttempt
    {
        $this->postJson($this->url('/snap'), ['gross_amount' => 1, 'status' => 'berhasil'])->assertOk()->assertJsonStructure(['token']);
        return MidtransPaymentAttempt::orderByDesc('id')->firstOrFail();
    }

    private function gatewayResult(MidtransPaymentAttempt $attempt, string $status = 'settlement', string $fraud = 'accept', string $amount = '500000.00'): array
    {
        $this->gatewayStatus = ['order_id' => $attempt->midtrans_order_id, 'transaction_id' => 'gateway-'.$attempt->id, 'payment_type' => 'qris', 'transaction_status' => $status, 'fraud_status' => $fraud, 'status_code' => '200', 'gross_amount' => $amount];
        return [...$this->gatewayStatus, 'signature_key' => hash('sha512', $attempt->midtrans_order_id.'200'.$amount.config('midtrans.server_key'))];
    }

    public function test_snap_uses_database_amount_real_items_and_reuses_pending_token_without_exposing_server_key(): void
    {
        $attempt = $this->createAttempt();
        $this->postJson($this->url('/snap'))->assertOk()->assertJson(['token' => 'test-token-1']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions' && $request['transaction_details']['gross_amount'] === 500000 && array_sum(array_column($request['item_details'], 'price')) === 500000 && $request['customer_details']['first_name'] === 'Nama Aktual' && !isset($request['customer_details']['email']) && !isset($request['enabled_payments']));
        $this->assertStringStartsWith('SERVISA-'.$this->order->id_servis.'-', $attempt->midtrans_order_id);
        $this->assertSame('menunggu', $attempt->status);
        $this->assertFalse($this->order->pembayaran->is_simulation);
        $this->get($this->url())->assertOk()->assertSee('Bayar dengan Midtrans')->assertSee('app.sandbox.midtrans.com/snap/snap.js')->assertDontSee(config('midtrans.server_key'))->assertDontSee('test-token-1')->assertDontSee('payment-demo-qr.svg')->assertDontSee('Simulasi pembayaran untuk kebutuhan demo.');
        $this->get($this->url('/invoice'))->assertNotFound();
    }

    public function test_ownership_and_unfinished_service_are_guarded(): void
    {
        $owner = $this->order->pelanggan;
        $this->actingAs(User::factory()->create(['level' => 1]));
        foreach (['/snap', '/refresh'] as $suffix) $this->postJson($this->url($suffix))->assertNotFound();
        $this->get($this->url())->assertNotFound();
        $this->get($this->url('/invoice'))->assertNotFound();
        $this->actingAs($owner);
        $this->order->forceFill(['status_servis' => 'pemeriksaan'])->save();
        $this->postJson($this->url('/snap'))->assertUnprocessable();
        Http::assertNothingSent();
    }

    public static function mappings(): array { return [['settlement','accept','berhasil'],['capture','accept','berhasil'],['capture','challenge','menunggu'],['pending','accept','menunggu'],['expire','accept','gagal'],['cancel','accept','gagal'],['deny','deny','gagal'],['failure','accept','gagal']]; }

    #[DataProvider('mappings')]
    public function test_verified_status_mapping(string $status, string $fraud, string $expected): void
    {
        $attempt = $this->createAttempt();
        $payload = $this->gatewayResult($attempt, $status, $fraud);
        $this->postJson('/payments/midtrans/notification', $payload)->assertOk();
        $order = $this->order->fresh();
        $this->assertSame($expected, $order->pembayaran->status);
        $this->assertSame($expected, $attempt->fresh()->status);
        $this->assertSame($expected === 'berhasil' ? 'sudah_dibayar' : 'belum_dibayar', $order->status_pembayaran);
        $this->assertSame($expected === 'berhasil' ? 'selesai' : 'selesai_servis', $order->status_servis);
        if ($expected === 'berhasil') {
            $this->assertNotNull($order->pembayaran->tanggal_bayar);
            $this->assertNotNull($order->pembayaran->verified_at);
            $this->assertDatabaseHas('riwayat_status', ['id_servis' => $order->id_servis, 'catatan' => 'Pembayaran berhasil dikonfirmasi.']);
            $this->assertDatabaseHas('riwayat_status', ['id_servis' => $order->id_servis, 'catatan' => 'Servis telah selesai.']);
            $this->assertDatabaseHas('notifikasi', ['judul' => 'Pembayaran Berhasil', 'pesan' => 'Pembayaran untuk pesanan MIDTRANS-TEST telah dikonfirmasi.']);
            $this->get($this->url('/invoice'))->assertOk()->assertSee('LUNAS')->assertSee('Rp 500.000')->assertSee($attempt->midtrans_order_id)->assertSee('QRIS')->assertSee('Perawatan Aktual')->assertSee('Toyota Avanza');
        } else {
            $this->assertNull($order->pembayaran->tanggal_bayar);
            $this->get($this->url('/invoice'))->assertNotFound();
        }
    }

    public function test_invalid_signature_is_rejected_without_status_call_or_mutation(): void
    {
        $attempt = $this->createAttempt();
        $body = $this->gatewayResult($attempt); $body['signature_key'] = str_repeat('a',128);
        $this->postJson('/payments/midtrans/notification', $body)->assertForbidden();
        Http::assertSentCount(1);
        $this->assertSame('menunggu', $attempt->fresh()->status);
    }

    public function test_signed_body_status_alone_cannot_mark_paid_when_verified_gateway_is_pending(): void
    {
        $attempt = $this->createAttempt(); $body = $this->gatewayResult($attempt, 'pending');
        $body['transaction_status'] = 'settlement';
        $this->postJson('/payments/midtrans/notification', $body)->assertOk();
        $this->assertSame('belum_dibayar', $this->order->fresh()->status_pembayaran);
        $this->postJson($this->url(), ['channel'=>'qris','confirmation'=>1,'status'=>'berhasil'])->assertUnprocessable();
    }

    public function test_amount_mismatch_in_notification_or_server_status_or_changed_bill_is_rejected(): void
    {
        $attempt = $this->createAttempt();
        $this->postJson('/payments/midtrans/notification', $this->gatewayResult($attempt, amount:'499999.00'))->assertUnprocessable();
        $body = $this->gatewayResult($attempt); $this->gatewayStatus['gross_amount'] = '1.00';
        $this->postJson('/payments/midtrans/notification', $body)->assertUnprocessable();
        $body = $this->gatewayResult($attempt); $this->order->forceFill(['total_biaya'=>600000])->save();
        $this->postJson('/payments/midtrans/notification', $body)->assertUnprocessable();
        $this->assertSame('menunggu', $attempt->fresh()->status);
        $this->assertDatabaseCount('riwayat_status',0);
    }

    public function test_duplicate_webhook_preserves_dates_history_notifications_and_paid_status(): void
    {
        $attempt = $this->createAttempt(); $body = $this->gatewayResult($attempt);
        $this->postJson('/payments/midtrans/notification',$body)->assertOk();
        $paid = $this->order->pembayaran()->first()->getAttributes();
        $this->travel(20)->minutes();
        $this->postJson('/payments/midtrans/notification',$body)->assertOk();
        $this->postJson('/payments/midtrans/notification',$this->gatewayResult($attempt,'pending'))->assertOk();
        $this->assertSame($paid,$this->order->pembayaran()->first()->getAttributes());
        $this->assertDatabaseCount('riwayat_status',2);
        $this->assertDatabaseCount('notifikasi',2);
        $this->assertDatabaseCount('pembayaran',1);
        $this->postJson($this->url('/snap'))->assertUnprocessable();
    }

    public function test_failed_attempt_retry_preserves_history_and_older_pending_cannot_replace_new_attempt(): void
    {
        $first = $this->createAttempt();
        $this->postJson('/payments/midtrans/notification',$this->gatewayResult($first,'expire'))->assertOk();
        $second = $this->createAttempt();
        $this->assertNotSame($first->midtrans_order_id,$second->midtrans_order_id);
        $this->assertDatabaseCount('midtrans_payment_attempts',2);
        $this->assertDatabaseCount('pembayaran',1);
        $this->postJson('/payments/midtrans/notification',$this->gatewayResult($first,'pending'))->assertOk();
        $this->assertSame($second->midtrans_order_id,$this->order->pembayaran()->first()->midtrans_order_id);
        $this->get($this->url())->assertSee($first->midtrans_order_id)->assertSee($second->midtrans_order_id)->assertDontSee('test-token-1');
        $this->postJson('/payments/midtrans/notification',$this->gatewayResult($second))->assertOk();
        $this->assertSame('gagal',$first->fresh()->status);
    }

    public function test_refresh_uses_server_api_and_missing_snap_core_status_stays_pending(): void
    {
        $attempt = $this->createAttempt();
        $this->post($this->url('/refresh'))->assertRedirect();
        $this->assertSame('menunggu',$attempt->fresh()->status);
        $this->gatewayResult($attempt);
        $this->post($this->url('/refresh'))->assertRedirect();
        $this->assertSame('sudah_dibayar',$this->order->fresh()->status_pembayaran);
    }

    public function test_production_missing_credentials_and_invalid_totals_never_create_transactions(): void
    {
        config(['midtrans.is_production'=>true]); $this->postJson($this->url('/snap'))->assertStatus(503);
        config(['midtrans.is_production'=>false,'midtrans.server_key'=>'']); $this->postJson($this->url('/snap'))->assertStatus(503);
        config(['midtrans.server_key'=>'sandbox-unit-test-server-key']);
        foreach ([0, 500000.5, 700000] as $amount) { $this->order->forceFill(['total_biaya'=>$amount])->save(); $this->postJson($this->url('/snap'))->assertUnprocessable(); }
        Http::assertNothingSent(); $this->assertDatabaseCount('midtrans_payment_attempts',0);
    }

    public function test_ambiguous_creation_is_reserved_and_cannot_trigger_double_charge_or_cash_switch(): void
    {
        $this->creationFailure = true;
        $this->postJson($this->url('/snap'))->assertStatus(502);
        $this->postJson($this->url('/snap'))->assertUnprocessable();
        $this->postJson($this->url(),['channel'=>'cash','confirmation'=>1])->assertUnprocessable();
        $this->assertDatabaseCount('midtrans_payment_attempts',1);
        Http::assertSentCount(1);
        $this->assertSame('unknown',MidtransPaymentAttempt::first()->creation_state);
    }

    public function test_cash_never_calls_midtrans_and_remains_pending(): void
    {
        $this->post($this->url(),['channel'=>'cash','confirmation'=>1])->assertRedirect();
        $this->assertSame('menunggu',$this->order->pembayaran->status);
        $this->assertNull($this->order->pembayaran->tanggal_bayar);
        $this->postJson($this->url('/snap'))->assertUnprocessable();
        Http::assertNothingSent();
    }
}
