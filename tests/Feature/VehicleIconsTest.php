<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\VehicleIcons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VehicleIconsTest extends TestCase
{
    use RefreshDatabase;

    private function vehicle(User $owner, array $extra = []): int
    {
        return DB::table('kendaraan')->insertGetId($extra + [
            'id_pelanggan' => $owner->id_user, 'jenis_kendaraan' => 'mobil', 'merk' => 'Toyota',
            'model' => 'Fortuner', 'no_polisi' => 'BP 9100 TEST', 'tahun' => '2022', 'warna' => 'Putih',
            'created_at' => now(), 'updated_at' => now(),
        ], 'id_kendaraan');
    }

    public function test_type_icons_exist_and_render_for_every_supported_type_and_unknown(): void
    {
        foreach (['mobil' => 'car-front', 'motor' => 'bike', 'pickup' => 'truck', 'van' => 'bus-front', 'truck' => 'truck', 'bus' => 'bus', 'unknown' => 'car-front'] as $type => $icon) {
            $this->assertSame($icon, VehicleIcons::type($type));
            $this->assertFileExists(resource_path('icons/lucide/'.$icon.'.svg'));
            $this->assertStringContainsString('lucide-'.$icon, Blade::render('<x-vehicle-icon :type="$type" />', compact('type')));
        }
    }

    public function test_verified_brands_and_aliases_render_local_icons(): void
    {
        foreach (VehicleIcons::mapping()['brands'] as $brand => $slug) {
            $this->assertSame($slug, VehicleIcons::logo($brand)['slug']);
            $html = Blade::render('<x-vehicle-brand-logo :brand="$brand" aria-label="Logo kendaraan" class="test-logo" :size="48" />', compact('brand'));
            $this->assertStringContainsString('simple-icons:'.$slug, $html);
            $this->assertStringContainsString('aria-label="Logo kendaraan"', $html);
            $this->assertStringContainsString('test-logo', $html);
            $this->assertStringNotContainsString('<img', $html);
        }
        foreach (['  TOYOTA  ' => 'toyota', 'Honda' => 'honda', 'Yamaha' => 'yamahamotorcorporation', 'Tesla' => 'tesla', 'mercedes   benz' => 'mercedes', 'Mercedes-Benz' => 'mercedes', 'vw' => 'volkswagen', 'MITSUBISHI MOTORS' => 'mitsubishi'] as $brand => $slug) {
            $this->assertSame($slug, VehicleIcons::logo($brand)['slug']);
        }
    }

    public function test_unknown_brands_and_models_are_not_guessed_as_brand_logos(): void
    {
        foreach (['Brand Tidak Ada', 'Fortuner', 'Avanza', 'Beat', 'NMAX', 'Model 3', ...VehicleIcons::mapping()['unsupported']] as $brand) {
            $this->assertNull(VehicleIcons::logo($brand));
            $html = Blade::render('<x-vehicle-brand-logo :brand="$brand" vehicle-type="motor" />', compact('brand'));
            $this->assertStringContainsString('data-brand-icon="fallback"', $html);
            $this->assertStringContainsString('lucide-bike', $html);
        }
        $this->assertSame('harley-davidson', VehicleIcons::normalize(' HARLEY   DAVIDSON '));
    }

    public function test_dashboard_and_vehicle_page_use_database_brand_type_and_edit_values(): void
    {
        $owner = User::factory()->create(['level' => 1]);
        $id = $this->vehicle($owner, ['merk' => 'Yamaha', 'model' => 'NMAX', 'jenis_kendaraan' => 'motor']);
        $other = User::factory()->create(['level' => 1]);
        $foreign = $this->vehicle($other, ['no_polisi' => 'BP 8888 OTHER', 'model' => 'Secret Model']);
        foreach (['/dashboard', '/dashboard/pelanggan/kendaraan'] as $url) {
            $this->actingAs($owner)->get($url)->assertOk()->assertSee('Yamaha NMAX')->assertSee('simple-icons:yamahamotorcorporation')
                ->assertSee('lucide-bike')->assertDontSee('Secret Model')->assertDontSee('BP 8888 OTHER');
        }
        $this->get('/dashboard/pelanggan/kendaraan?edit='.$id)->assertOk()->assertSee('value="Yamaha"', false)
            ->assertSee('value="NMAX"', false)->assertSee('value="motor" checked', false)->assertSee('value="BP 9100 TEST"', false);
        DB::table('kendaraan')->where('id_kendaraan', $id)->update(['merk' => 'Honda', 'model' => 'Vario']);
        $this->get('/dashboard')->assertOk()->assertSee('Honda Vario')->assertSee('simple-icons:honda')->assertDontSee('Yamaha NMAX');
        DB::table('kendaraan')->where('id_kendaraan', $id)->update(['merk' => 'Brand Tidak Ada']);
        $this->get('/dashboard')->assertOk()->assertSee('Brand Tidak Ada Vario')->assertSee('data-brand-icon="fallback"', false)->assertSee('lucide-bike');
        $this->get('/dashboard/pelanggan/kendaraan?edit='.$foreign)->assertNotFound();
    }

    public function test_add_and_edit_save_only_vehicle_fields_owned_by_logged_in_customer(): void
    {
        $owner = User::factory()->create(['level' => 1]);
        $other = User::factory()->create(['level' => 1]);
        $foreign = $this->vehicle($other);
        $payload = ['jenis_kendaraan' => 'mobil', 'merk' => 'Tesla', 'model' => 'Model 3', 'no_polisi' => 'bp 3210 tes', 'tahun' => '2024', 'warna' => 'Biru', 'id_pelanggan' => $other->id_user, 'brand_icon' => 'bad'];
        $this->actingAs($owner)->post('/dashboard/pelanggan/kendaraan', $payload)->assertRedirect('/dashboard/pelanggan/kendaraan');
        $vehicle = $owner->kendaraan()->sole();
        $this->assertSame('BP 3210 TES', $vehicle->no_polisi);
        $this->assertSame($owner->id_user, $vehicle->id_pelanggan);
        $this->patch('/dashboard/pelanggan/kendaraan/'.$vehicle->id_kendaraan, array_replace($payload, ['merk' => 'Toyota', 'model' => 'Avanza']))->assertSessionHasNoErrors();
        $this->assertSame('Avanza', $vehicle->fresh()->model);
        $this->patch('/dashboard/pelanggan/kendaraan/'.$foreign, $payload)->assertNotFound();
        $this->post('/dashboard/pelanggan/kendaraan', $payload)->assertSessionHasErrors('no_polisi');
        $this->post('/dashboard/pelanggan/kendaraan', array_replace($payload, ['jenis_kendaraan' => 'bus']))->assertSessionHasErrors('jenis_kendaraan');
        foreach (['icon', 'icon_name', 'brand_icon', 'logo', 'logo_url'] as $field) {
            $this->assertFalse(Schema::hasColumn('kendaraan', $field));
        }
    }
}
