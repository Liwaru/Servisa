<?php

namespace Tests\Feature;

use App\Models\Servis;
use App\Models\User;
use App\Services\CallLocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MechanicCallTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private int $vehicle;

    private int $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['servisa.geocoding.cache_store' => 'array']);
        Http::preventStrayRequests();
        $this->customer = User::factory()->create(['level' => 1]);
        $this->vehicle = DB::table('kendaraan')->insertGetId(['id_pelanggan' => $this->customer->id_user, 'jenis_kendaraan' => 'mobil', 'merk' => 'Toyota', 'model' => 'Avanza', 'no_polisi' => 'BP MAP TEST'], 'id_kendaraan');
        $this->service = DB::table('layanan')->insertGetId(['nama_layanan' => 'Layanan Peta', 'harga' => 100000, 'jenis_kendaraan' => 'mobil', 'status' => 'aktif', 'kategori' => 'servis'], 'id_layanan');
    }

    private function point(float $km = 0): array
    {
        return ['latitude' => config('servisa.workshop.latitude') + rad2deg($km / 6371), 'longitude' => config('servisa.workshop.longitude')];
    }

    private function payload(array $changes = []): array
    {
        return array_replace(['id_kendaraan' => $this->vehicle, 'layanan' => [$this->service], 'jenis_servis' => 'panggilan', 'location_confirmed' => '1', 'tanggal_servis' => now('Asia/Jakarta')->addDay()->format('Y-m-d\TH:i'), 'alamat_lokasi' => 'Alamat dari pin Batam', 'detail_alamat' => 'Pagar hitam di samping toko', 'keluhan' => 'Mesin sulit menyala'], $this->point(), $changes);
    }

    private function book(array $changes = [])
    {
        return $this->actingAs($this->customer)->postJson('/dashboard/pelanggan/pesan-servis', $this->payload($changes));
    }

    public function test_profile_location_saves_only_authenticated_user(): void
    {
        $other = User::factory()->create(['level' => 1, 'alamat' => 'Rahasia']);
        $this->actingAs($this->customer)->patchJson('/dashboard/pelanggan/profil/lokasi', $this->point() + ['alamat' => 'Batam Centre', 'detail_alamat' => 'Blok C', 'id_user' => $other->id_user, 'level' => 3])->assertOk();
        $this->assertDatabaseHas('users', ['id_user' => $this->customer->id_user, 'latitude' => 1.13, 'longitude' => 104.055, 'alamat' => 'Batam Centre', 'detail_alamat' => 'Blok C', 'level' => 1]);
        $this->assertNull($other->fresh()->latitude);
        $this->assertSame('Rahasia', $other->fresh()->alamat);
        $this->actingAs($this->customer->fresh())->get('/dashboard/pelanggan/profil')->assertOk()->assertSee('Lokasi Utama')->assertSee('Batam Centre')->assertSee('Blok C')->assertSee('Ubah Lokasi');
    }

    public function test_profile_coordinate_validation(): void
    {
        foreach ([['latitude' => 91], ['longitude' => 181], ['latitude' => null], ['longitude' => 'x'], ['alamat' => '']] as $invalid) {
            $this->actingAs($this->customer)->patchJson('/dashboard/pelanggan/profil/lokasi', array_replace($this->point() + ['alamat' => 'Batam'], $invalid))->assertUnprocessable();
        }
        $this->assertNull($this->customer->fresh()->latitude);
    }

    public function test_call_requires_pin_and_address_and_rejects_outside_service_area(): void
    {
        foreach ([['latitude' => null], ['longitude' => null], ['latitude' => 91], ['longitude' => -181], ['alamat_lokasi' => ''], ['latitude' => -6.2, 'longitude' => 106.8], $this->point(15.01)] as $invalid) {
            $this->book($invalid)->assertUnprocessable();
        }
        $this->assertDatabaseCount('servis', 0);
    }

    public function test_fee_tier_boundaries_and_haversine_distance(): void
    {
        $locations = app(CallLocationService::class);
        foreach ([[0, 20000], [3, 20000], [3.00001, 30000], [5, 30000], [5.00001, 50000], [10, 50000], [10.00001, 75000], [15, 75000]] as [$distance, $fee]) {
            $this->assertSame($fee, $locations->fee($distance));
        }
        $point = $this->point(4);
        $this->assertEqualsWithDelta(4, $locations->distance($point['latitude'], $point['longitude']), 0.00001);
        $this->expectException(ValidationException::class);
        $locations->fee(15.00001);
    }

    public function test_backend_fee_preview_all_tiers_and_no_geocode_on_initial_profile(): void
    {
        foreach ([[2, 20000], [4, 30000], [7, 50000], [12, 75000]] as [$distance, $fee]) {
            $this->actingAs($this->customer)->postJson('/dashboard/pelanggan/lokasi/preview', $this->point($distance))->assertOk()->assertJsonPath('jarak_km', $distance)->assertJsonPath('biaya_panggilan', $fee);
        }
        Http::assertNothingSent();
    }

    public function test_location_snapshot_trusted_pricing_and_pending_admin_approval(): void
    {
        $this->customer->update($this->point() + ['alamat' => 'Alamat Utama', 'detail_alamat' => 'Rumah']);
        $this->book($this->point(4) + ['distance_km' => 0, 'jarak_km' => 0, 'biaya_panggilan' => 1, 'total_biaya' => 1, 'status_servis' => 'diterima'])->assertRedirect();
        $order = Servis::sole();
        $this->assertSame('4.00', $order->jarak_km);
        $this->assertSame('30000.00', $order->biaya_panggilan);
        $this->assertSame('130000.00', $order->total_biaya);
        $this->assertSame('Alamat dari pin Batam — Pagar hitam di samping toko', $order->alamat_lokasi);
        $this->assertEqualsWithDelta($this->point(4)['latitude'], (float) $order->latitude, 0.0000001);
        $this->assertSame('menunggu', $order->status_servis);
        $this->assertSame('belum_dibayar', $order->status_pembayaran);
        $this->assertDatabaseCount('penugasan_mekanik', 0);
        $this->assertDatabaseCount('pembayaran', 0);
        $this->assertSame('Alamat Utama', $this->customer->fresh()->alamat);
        $this->customer->update($this->point(1) + ['alamat' => 'Profil baru']);
        config(['servisa.call_fee_tiers' => [15 => 999999]]);
        $this->assertSame('4.00', $order->fresh()->jarak_km);
        $this->assertSame('30000.00', $order->fresh()->biaya_panggilan);
        $this->assertSame('Alamat dari pin Batam — Pagar hitam di samping toko', $order->fresh()->alamat_lokasi);
        $this->actingAs($this->customer)->get('/dashboard/pelanggan/pesanan/'.$order->id_servis)->assertOk()->assertSee('Panggilan Mekanik')->assertSee('4,00 km')->assertSee('Rp 30.000')->assertSee('data-location-readonly', false);
    }

    public function test_workshop_ignores_all_location_and_fee_input(): void
    {
        $this->book(['jenis_servis' => 'bengkel', 'latitude' => 'invalid', 'longitude' => 999, 'biaya_panggilan' => 99999])->assertRedirect();
        $order = Servis::sole();
        $this->assertNull($order->latitude);
        $this->assertNull($order->longitude);
        $this->assertNull($order->jarak_km);
        $this->assertNull($order->alamat_lokasi);
        $this->assertSame('0.00', $order->biaya_panggilan);
        $this->assertSame('100000.00', $order->total_biaya);
    }

    public function test_default_location_and_missing_location_choices(): void
    {
        $this->actingAs($this->customer)->get('/dashboard/pelanggan/pesan-servis')->assertSee('Lengkapi Lokasi Utama')->assertSee('Atur Lokasi Sekarang')->assertSee('Pilih Lokasi Khusus untuk Pesanan Ini');
        $this->customer->update($this->point() + ['alamat' => 'Alamat utama default', 'detail_alamat' => 'Blok D']);
        $this->actingAs($this->customer->fresh())->get('/dashboard/pelanggan/pesan-servis')->assertSee('Gunakan Lokasi Utama')->assertSee('Pilih Lokasi Lain')->assertSee('Alamat utama default')->assertSee('Blok D')->assertSee('value="1.1300000"', false);
    }

    public function test_active_limit_two_and_completed_cancelled_exclusion(): void
    {
        $this->book()->assertRedirect();
        $first = Servis::sole();
        $this->book()->assertRedirect();
        $this->book()->assertUnprocessable()->assertJsonValidationErrors('booking');
        $this->assertDatabaseCount('servis', 2);
        $first->status_servis = 'selesai';
        $first->save();
        $this->book()->assertRedirect();
        $first = Servis::where('status_servis', 'menunggu')->first();
        $first->status_servis = 'dibatalkan';
        $first->save();
        $this->book()->assertRedirect();
    }

    public function test_phone_number_required_without_otp(): void
    {
        $this->customer->update(['no_hp' => '']);
        $this->book()->assertUnprocessable()->assertJsonValidationErrors('no_hp');
        $this->assertDatabaseCount('servis', 0);
    }

    public function test_reverse_geocoding_cached_identified_and_globally_limited(): void
    {
        Http::fake(['*' => Http::response(['display_name' => 'Batam Centre, Indonesia'])]);
        $this->actingAs($this->customer)->postJson('/dashboard/pelanggan/lokasi/preview', $this->point() + ['geocode' => true])->assertOk()->assertJsonPath('alamat', 'Batam Centre, Indonesia');
        $this->postJson('/dashboard/pelanggan/lokasi/preview', $this->point() + ['geocode' => true])->assertOk()->assertJsonPath('alamat', 'Batam Centre, Indonesia');
        $other = User::factory()->create(['level' => 1]);
        // Keep the shared gate active even when Windows filesystem I/O takes >1.1s.
        // The first call must have created it; production timing stays unchanged.
        $cache = Cache::store('array');
        $this->assertNotNull($cache->get('servisa:nominatim:next'));
        $cache->put('servisa:nominatim:next', microtime(true) + 60, 60);
        $this->actingAs($other)->postJson('/dashboard/pelanggan/lokasi/preview', $this->point(1) + ['geocode' => true])->assertOk()->assertJsonPath('alamat', null);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->hasHeader('User-Agent', config('servisa.geocoding.user_agent')) && $request['format'] === 'jsonv2' && isset($request['lat'], $request['lon']));
    }

    public function test_geocoder_failure_still_returns_valid_quote_for_manual_address(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $this->actingAs($this->customer)->postJson('/dashboard/pelanggan/lokasi/preview', $this->point() + ['geocode' => true])->assertOk()->assertJsonPath('alamat', null)->assertJsonPath('biaya_panggilan', 20000);
        $this->book(['alamat_lokasi' => 'Alamat manual setelah geocoding gagal'])->assertRedirect();
    }

    public function test_location_routes_auth_roles_and_request_throttle(): void
    {
        $this->postJson('/dashboard/pelanggan/lokasi/preview', $this->point())->assertUnauthorized();
        $this->patchJson('/dashboard/pelanggan/profil/lokasi', $this->point())->assertUnauthorized();
        foreach ([2, 3, 4] as $role) {
            $this->actingAs(User::factory()->create(['level' => $role]))->postJson('/dashboard/pelanggan/lokasi/preview', $this->point())->assertForbidden();
            $this->patchJson('/dashboard/pelanggan/profil/lokasi', $this->point())->assertForbidden();
        }
        $this->actingAs($this->customer);
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/dashboard/pelanggan/lokasi/preview', $this->point())->assertOk();
        }
        $this->postJson('/dashboard/pelanggan/lokasi/preview', $this->point())->assertStatus(429);
    }
}
