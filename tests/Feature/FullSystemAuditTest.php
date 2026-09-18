<?php

namespace Tests\Feature;

use App\Models\Notifikasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FullSystemAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_existing_sessions_cannot_read_or_mutate_any_role(): void
    {
        foreach ([1 => 'pelanggan', 2 => 'mekanik', 3 => 'admin', 4 => 'pemilik'] as $role => $path) {
            $user = User::factory()->create(['level' => $role, 'status_akun' => 'nonaktif']);
            $this->actingAs($user)->get('/dashboard/'.$path)->assertForbidden();
            $this->postJson('/dashboard/admin/pesanan/1/approve')->assertForbidden();
            $this->patchJson('/dashboard/pelanggan/profil', ['nama_lengkap' => 'Attack'])->assertForbidden();
            $this->postJson('/dashboard/mekanik/tugas/1/sparepart', ['id_sparepart' => 1, 'jumlah' => 1])->assertForbidden();
        }
    }

    public function test_dashboard_role_matrix_and_owner_cannot_mutate_operations(): void
    {
        foreach ([1 => 'pelanggan', 2 => 'mekanik', 3 => 'admin', 4 => 'pemilik'] as $role => $path) {
            $this->actingAs(User::factory()->create(['level' => $role]));
            foreach ([1 => 'pelanggan', 2 => 'mekanik', 3 => 'admin', 4 => 'pemilik'] as $target => $targetPath) {
                if ($role !== $target) {
                    $this->get('/dashboard/'.$targetPath)->assertForbidden();
                }
            }
        }
        $this->postJson('/dashboard/admin/pesanan/1/approve')->assertForbidden();
        $this->postJson('/dashboard/admin/pembayaran-tunai/1/confirm')->assertForbidden();
        $this->postJson('/dashboard/mekanik/tugas/1/sparepart', ['id_sparepart' => 1, 'jumlah' => 1])->assertForbidden();
        $this->postJson('/dashboard/pelanggan/pesan-servis')->assertForbidden();
    }

    public function test_login_discards_external_and_other_role_intended_destinations(): void
    {
        $user = User::factory()->create(['level' => 1]);
        foreach (['https://evil.example/test', '//evil.example/path', 'http://localhost/dashboard/admin', 'http://localhost/dashboard/pelanggan-evil'] as $url) {
            $this->withSession(['url.intended' => $url])->post('/login', ['username' => $user->username, 'password' => 'password'])->assertRedirect('/dashboard/pelanggan');
            $this->post('/logout');
        }
    }

    public function test_remember_cookie_and_same_role_session_navigation(): void
    {
        $user = User::factory()->create(['level' => 1]);
        $response = $this->withSession(['url.intended' => 'http://localhost/dashboard/pelanggan/pesanan?q=ABC'])->post('/login', ['username' => $user->username, 'password' => 'password', 'remember' => 1]);
        $response->assertRedirect('/dashboard/pelanggan/pesanan?q=ABC')->assertCookie(Auth::guard()->getRecallerName());
        $this->assertNotEmpty($user->fresh()->remember_token);
        $this->get('/dashboard/pelanggan')->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->get('/dashboard/pelanggan')->assertRedirect('/login');
    }

    public function test_all_dashboard_routes_have_auth_and_level_and_unique_names(): void
    {
        $names = [];
        foreach (Route::getRoutes() as $route) {
            if ($route->getName()) {
                $this->assertNotContains($route->getName(), $names);
                $names[] = $route->getName();
            }
            if (str_starts_with($route->uri(), 'dashboard')) {
                $middleware = $route->gatherMiddleware();
                $this->assertContains('auth', $middleware);
                $this->assertCount(1, array_filter($middleware, fn ($m) => str_starts_with($m, 'level:')));
            }
        }
    }

    public function test_remember_cookie_restores_auth_without_a_session(): void
    {
        $user=User::factory()->create(['level'=>1,'remember_token'=>'audit-remember-token']);
        $cookie=Auth::guard()->getRecallerName();
        $this->withCookie($cookie,$user->id_user.'|'.$user->remember_token.'|'.$user->getAuthPassword())
            ->get('/dashboard/pelanggan')->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Auth::viaRemember());
    }

    public function test_event_icons_use_available_lucide_assets_and_shared_dashboard_mapping(): void
    {
        $types = ['menunggu', 'diterima', 'mekanik_ditugaskan', 'menuju_lokasi', 'tiba_di_lokasi', 'pemeriksaan', 'dalam_perbaikan', 'selesai_servis', 'selesai', 'tagihan', 'pembayaran', 'dibatalkan'];
        $icons = [];
        foreach ($types as $type) {
            $item = new Notifikasi(['tipe' => $type]);
            $icons[] = $item->icon;
            $this->assertNotSame('bell', $item->icon);
            $this->assertFileExists(resource_path('icons/lucide/'.$item->icon.'.svg'));
        }
        $this->assertGreaterThan(8, count(array_unique($icons)));
        $this->assertSame('bell', (new Notifikasi(['tipe' => 'unknown']))->icon);
    }
}
