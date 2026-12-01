<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CustomerDashboardData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_requires_customer_authentication(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        foreach ([2, 3, 4] as $level) {
            $this->actingAs(User::factory()->create(['data_origin' => 'operational', 'level' => $level]))->get('/dashboard')->assertForbidden();
        }
    }

    public function test_customer_dashboard_uses_signed_in_user_and_complete_reference_sections(): void
    {
        $user = User::factory()->create(['data_origin' => 'operational', 'username' => 'pelanggan_uji', 'level' => 1]);
        foreach (['/dashboard', '/dashboard/pelanggan'] as $path) {
            $response = $this->actingAs($user)->get($path)->assertOk()
                ->assertSee('Halo, pelanggan_uji!')->assertSee('Pesanan Aktif')->assertSee('Kendaraan Saya')
                ->assertSee('Layanan Tersedia')->assertSee('Riwayat Servis Terakhir')->assertSee('Notifikasi Terbaru')
                ->assertDontSee('data contoh')->assertSee('lucide-car-front')->assertSee('Belum Ada Kendaraan')
                ->assertSee('images/Wrench.json')->assertSee('page-loading');
            $this->assertSame(1, substr_count($response->getContent(), 'id="servisa-loader-overlay"'));
            $response->assertSee('Belum Ada Servis Aktif');
        }
    }

    public function test_sidebar_destinations_are_safe_and_search_works(): void
    {
        DB::table('layanan')->insert([
            'nama_layanan' => 'Ganti Oli Motor', 'kategori' => 'servis', 'jenis_kendaraan' => 'motor', 'harga' => 15000, 'status' => 'aktif',
        ]);
        $this->actingAs(User::factory()->create(['data_origin' => 'operational', 'level' => 1]));
        foreach (['pesan-servis', 'pesanan', 'kendaraan', 'pembayaran', 'riwayat', 'notifikasi', 'profil'] as $section) {
            $this->get('/dashboard/pelanggan/'.$section)->assertOk();
        }
        $this->get('/dashboard/pelanggan/pencarian?q=oli')->assertOk()->assertSee('Ganti Oli')->assertDontSee('Tune Up');
        $this->get('/dashboard/pelanggan/tidak-ada')->assertNotFound();
    }

    public function test_guest_pages_and_other_role_dashboards_remain_available(): void
    {
        foreach (['/', '/login', '/register'] as $path) {
            $this->get($path)->assertOk();
        }
        foreach ([2 => 'mekanik', 3 => 'admin', 4 => 'pemilik'] as $level => $role) {
            $this->actingAs(User::factory()->create(['data_origin' => 'operational', 'level' => $level]))->get('/dashboard/'.$role)->assertOk();
        }
    }

    public function test_dashboard_assets_and_icons_exist(): void
    {
        foreach (['css/customer-dashboard.css', 'js/customer-dashboard.js', 'images/dashboard-hero-banner.png', 'images/logo-servisa.png', 'images/Wrench.json'] as $asset) {
            $this->assertFileExists(public_path($asset));
        }
        $heroCss = file_get_contents(public_path('css/customer-dashboard.css'));
        $this->assertStringContainsString('dashboard-hero-banner.png', $heroCss);
        $this->assertStringNotContainsString('dark-workshop-bg.png', $heroCss);
        $this->assertStringNotContainsString('car-hero.png', $heroCss);
        $data = app(CustomerDashboardData::class)->get(User::factory()->create(['data_origin' => 'operational', 'level' => 1]));
        $icons = array_merge(array_column($data['navigation'], 1), array_column($data['stats'], 'icon'), array_column($data['services'], 'icon'), array_column($data['steps'], 0), array_column($data['notifications'], 'icon'));
        foreach ($icons as $icon) {
            $this->assertFileExists(resource_path('icons/lucide/'.$icon.'.svg'));
        }
    }

    public function test_how_it_works_is_a_single_accessible_modal_not_a_landing_link(): void
    {
        $response = $this->actingAs(User::factory()->create(['data_origin' => 'operational', 'level' => 1]))->get('/dashboard')->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('type="button" class="d-how"', $html);
        $this->assertStringNotContainsString('class="d-how" href=', $html);
        $this->assertSame(1, substr_count($html, 'id="how-it-works-modal"'));
        $this->assertStringContainsString('aria-labelledby="how-it-works-title"', $html);
        $this->assertSame(4, substr_count($html, 'class="d-how-step-number"'));
        $this->assertStringContainsString(route('dashboard.pelanggan.section', 'pesan-servis'), $html);
        $this->assertFileExists(public_path('js/customer-how-it-works.js'));
    }
}
