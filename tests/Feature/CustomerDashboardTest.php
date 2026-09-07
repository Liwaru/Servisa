<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_requires_customer_authentication(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        foreach ([2, 3, 4] as $level) {
            $this->actingAs(User::factory()->create(['level' => $level]))->get('/dashboard')->assertForbidden();
        }
    }

    public function test_customer_dashboard_uses_signed_in_user_and_complete_reference_sections(): void
    {
        $user = User::factory()->create(['username' => 'pelanggan_uji', 'level' => 1]);
        foreach (['/dashboard', '/dashboard/pelanggan'] as $path) {
            $response = $this->actingAs($user)->get($path)->assertOk()
                ->assertSee('Halo, pelanggan_uji!')->assertSee('Pesanan Aktif')->assertSee('Kendaraan Saya')
                ->assertSee('Layanan Populer')->assertSee('Riwayat Servis Terakhir')->assertSee('Notifikasi Terbaru')
                ->assertSee('data contoh')->assertSee('lucide-car-front')->assertSee('TOYOTA')->assertSee('HONDA')
                ->assertSee('images/Wrench.json')->assertSee('page-loading');
            $this->assertSame(1, substr_count($response->getContent(), 'id="servisa-loader-overlay"'));
            $this->assertSame(6, substr_count($response->getContent(), 'class="d-step-icon"'));
        }
    }

    public function test_sidebar_destinations_are_safe_and_search_works(): void
    {
        $this->actingAs(User::factory()->create(['level' => 1]));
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
            $this->actingAs(User::factory()->create(['level' => $level]))->get('/dashboard/'.$role)->assertOk();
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
        $data = app(\App\Services\CustomerDashboardData::class)->get();
        $icons = array_merge(array_column($data['navigation'], 1), array_column($data['stats'], 'icon'), array_column($data['services'], 'icon'), array_column($data['steps'], 0), array_column($data['notifications'], 'icon'));
        foreach ($icons as $icon) {
            $this->assertFileExists(resource_path('icons/lucide/'.$icon.'.svg'));
        }
    }
}
