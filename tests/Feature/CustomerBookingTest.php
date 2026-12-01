<?php

namespace Tests\Feature;

use App\Models\DetailServis;
use App\Models\Servis;
use App\Models\User;
use App\Services\CustomerDashboardData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerBookingTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private int $vehicle;

    private int $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = User::factory()->create(['level' => 1, 'alamat' => 'Alamat profil pelanggan']);
        $this->vehicle = DB::table('kendaraan')->insertGetId(['id_pelanggan' => $this->customer->id_user, 'jenis_kendaraan' => 'mobil', 'merk' => 'Toyota', 'model' => 'Avanza', 'no_polisi' => 'BP 1234 OWN'], 'id_kendaraan');
        $this->service = $this->service('Mobil Aktif', 'mobil');
    }

    private function service(string $name, string $type, string $status = 'aktif'): int
    {
        return DB::table('layanan')->insertGetId(['nama_layanan' => $name, 'jenis_kendaraan' => $type, 'kategori' => 'servis', 'harga' => '150000.25', 'status' => $status], 'id_layanan');
    }

    private function payload(array $overrides = []): array
    {
        return array_replace(['id_kendaraan' => $this->vehicle, 'layanan' => [$this->service], 'jenis_servis' => 'bengkel', 'tanggal_servis' => now('Asia/Jakarta')->addDay()->format('Y-m-d\TH:i'), 'keluhan' => 'Mesin bergetar saat digunakan.'], $overrides);
    }

    private function submit(array $overrides = [])
    {
        return $this->actingAs($this->customer)->from('/dashboard/pelanggan/pesan-servis')->post('/dashboard/pelanggan/pesan-servis', $this->payload($overrides));
    }

    public function test_call_requires_explicit_location_confirmation(): void
    {
        $this->submit(['jenis_servis' => 'panggilan', 'latitude' => 1.13, 'longitude' => 104.055,
            'alamat_lokasi' => 'Alamat simulasi'])->assertSessionHasErrors('location_confirmed');
        $this->assertDatabaseCount('servis', 0);
    }

    public function test_page_scopes_vehicles_and_preserves_validation_state(): void
    {
        $other = User::factory()->create(['level' => 1]);
        DB::table('kendaraan')->insert(['id_pelanggan' => $other->id_user, 'jenis_kendaraan' => 'motor', 'merk' => 'Honda', 'model' => 'Secret', 'no_polisi' => 'BP SECRET']);
        $this->service('Inactive secret', 'mobil', 'nonaktif');
        $this->actingAs($this->customer)->get('/dashboard/pelanggan/pesan-servis')->assertOk()->assertSee('BP 1234 OWN')->assertDontSee('BP SECRET')->assertDontSee('Inactive secret')->assertSee('Alamat profil pelanggan');
        $this->submit(['keluhan' => ''])->assertSessionHasErrors('keluhan')->assertSessionHasInput('id_kendaraan', $this->vehicle)->assertSessionHasInput('layanan', [$this->service]);
    }

    public function test_booking_creates_all_rows_with_trusted_prices_and_dashboard_updates(): void
    {
        $second = $this->service('Universal', 'semua');
        $this->submit(['layanan' => [$this->service, $second], 'harga' => 1, 'total_biaya' => 1, 'id_pelanggan' => 999, 'status_servis' => 'selesai', 'status_pembayaran' => 'sudah_dibayar', 'biaya_panggilan' => 1, 'alamat_lokasi' => 'Ignored', 'latitude' => 1])->assertRedirect()->assertSessionHas('success');
        $order = Servis::sole();
        $this->assertSame($this->customer->id_user, $order->id_pelanggan);
        $this->assertSame($this->vehicle, $order->id_kendaraan);
        $this->assertSame('300000.50', $order->total_biaya);
        $this->assertSame('0.00', $order->biaya_panggilan);
        $this->assertNull($order->alamat_lokasi);
        $this->assertNull($order->latitude);
        $this->assertSame('menunggu', $order->status_servis);
        $this->assertSame('belum_dibayar', $order->status_pembayaran);
        $this->assertCount(2, $order->detailServis);
        foreach ($order->detailServis as $detail) {
            $this->assertSame(1, $detail->jumlah);
            $this->assertSame('150000.25', $detail->subtotal);
            $this->assertNull($detail->id_sparepart);
        }
        $this->assertDatabaseHas('riwayat_status', ['id_servis' => $order->id_servis, 'id_user' => $this->customer->id_user, 'status' => 'menunggu', 'catatan' => 'Pesanan servis dibuat oleh pelanggan.']);
        $this->assertDatabaseCount('riwayat_status', 1);
        $this->assertDatabaseCount('pembayaran', 0);
        $this->assertDatabaseCount('penugasan_mekanik', 0);
        $data = app(CustomerDashboardData::class)->get($this->customer);
        $this->assertSame('1', $data['stats'][0]['value']);
        $this->assertSame($order->kode_servis, $data['activeOrder']['code']);
        $this->actingAs($this->customer)->get('/dashboard/pelanggan/pesanan')->assertOk()->assertSee($order->kode_servis);
        $this->submit()->assertSessionHasNoErrors();
        $this->assertSame(2, Servis::distinct()->count('kode_servis'));
    }

    public function test_home_service_fee_address_and_timezone(): void
    {
        $this->submit(['jenis_servis' => 'panggilan', 'location_confirmed' => '1', 'alamat_lokasi' => 'Alamat pesanan berbeda', 'latitude' => config('servisa.workshop.latitude'), 'longitude' => config('servisa.workshop.longitude')])->assertSessionHasNoErrors();
        $order = Servis::sole();
        $this->assertSame('170000.25', $order->total_biaya);
        $this->assertSame('20000.00', $order->biaya_panggilan);
        $this->assertSame('Alamat pesanan berbeda', $order->alamat_lokasi);
        $this->assertSame('Alamat profil pelanggan', $this->customer->fresh()->alamat);
        $this->assertSame($this->payload()['tanggal_servis'], $order->tanggal_servis->timezone('Asia/Jakarta')->format('Y-m-d\TH:i'));
    }

    public function test_rejects_invalid_business_inputs_without_writes(): void
    {
        $other = User::factory()->create(['level' => 1]);
        $foreign = DB::table('kendaraan')->insertGetId(['id_pelanggan' => $other->id_user, 'jenis_kendaraan' => 'mobil', 'merk' => 'Honda', 'model' => 'Brio', 'no_polisi' => 'BP OTHER'], 'id_kendaraan');
        $inactive = $this->service('Inactive', 'mobil', 'nonaktif');
        $motor = $this->service('Motor', 'motor');
        foreach ([
            [['id_kendaraan' => $foreign], 'id_kendaraan'],
            [['layanan' => [$inactive]], 'layanan'],
            [['layanan' => [$motor]], 'layanan'],
            [['layanan' => []], 'layanan'],
            [['layanan' => [$this->service, $this->service]], 'layanan.0'],
            [['tanggal_servis' => now('Asia/Jakarta')->subDay()->format('Y-m-d\TH:i')], 'tanggal_servis'],
            [['tanggal_servis' => 'garbage'], 'tanggal_servis'],
            [['jenis_servis' => 'panggilan'], 'alamat_lokasi'],
            [['jenis_servis' => 'invalid'], 'jenis_servis'],
            [['keluhan' => str_repeat('a', 2001)], 'keluhan'],
        ] as [$input, $field]) {
            $this->submit($input)->assertSessionHasErrors($field);
        }
        $this->assertDatabaseCount('servis', 0);
        $this->assertDatabaseCount('detail_servis', 0);
        $this->assertDatabaseCount('riwayat_status', 0);
    }

    public function test_detail_failure_rolls_back_booking(): void
    {
        $second = $this->service('Second detail rollback', 'semua');
        $created = 0;
        DetailServis::creating(function () use (&$created) {
            if (++$created === 2) {
                throw new \RuntimeException('Simulated detail failure');
            }
        });
        try {
            $this->submit(['layanan' => [$this->service, $second]])->assertStatus(500);
            $this->assertDatabaseCount('servis', 0);
            $this->assertDatabaseCount('detail_servis', 0);
            $this->assertDatabaseCount('riwayat_status', 0);
        } finally {
            DetailServis::flushEventListeners();
        }
    }

    public function test_auth_roles_empty_state_and_order_isolation(): void
    {
        $this->get('/dashboard/pelanggan/pesan-servis')->assertRedirect('/login');
        $this->post('/dashboard/pelanggan/pesan-servis', $this->payload())->assertRedirect('/login');
        foreach ([2, 3, 4] as $role) {
            $user = User::factory()->create(['level' => $role]);
            $this->actingAs($user)->get('/dashboard/pelanggan/pesan-servis')->assertForbidden();
            $this->post('/dashboard/pelanggan/pesan-servis', $this->payload())->assertForbidden();
        }
        $this->submit()->assertSessionHasNoErrors();
        $code = Servis::sole()->kode_servis;
        $empty = User::factory()->create(['level' => 1]);
        $this->actingAs($empty)->get('/dashboard/pelanggan/pesan-servis')->assertOk()->assertSee('Belum Ada Kendaraan')->assertSee('Tambah Kendaraan');
        $this->get('/dashboard/pelanggan/pesanan')->assertOk()->assertDontSee($code);
    }
}
