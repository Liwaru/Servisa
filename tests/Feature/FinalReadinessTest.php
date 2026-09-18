<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OwnerReportFilter;
use App\Services\OwnerReportService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ServisaDevelopmentDataSeeder;
use Database\Seeders\ServisaUserProfileSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FinalReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_database_migrations_and_demo_seed_rerun_are_consistent(): void
    {
        $this->freezeTime();
        $tables = ['users', 'kendaraan', 'layanan', 'sparepart', 'servis', 'detail_servis', 'pembayaran', 'penugasan_mekanik', 'riwayat_status', 'notifikasi', 'midtrans_payment_attempts'];
        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
        $this->assertTrue(Schema::hasColumns('pembayaran', ['is_simulation', 'midtrans_order_id', 'verified_at']));
        $this->assertTrue(Schema::hasIndex('pembayaran', ['id_servis'], 'unique'));
        $seeders = [DatabaseSeeder::class, ServisaDevelopmentDataSeeder::class, ServisaUserProfileSeeder::class];
        foreach ($seeders as $seeder) {
            $this->seed($seeder);
        }
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->orderByRaw('1')->get()->toJson();
        }
        foreach ($seeders as $seeder) {
            $this->seed($seeder);
        }
        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->orderByRaw('1')->get()->toJson(), $table);
        }
        $this->assertSame(8, DB::table('users')->count());
        $this->assertSame(14, DB::table('layanan')->count());
        $this->assertSame(15, DB::table('sparepart')->count());
        $this->assertSame(4, DB::table('pembayaran')->where('is_simulation', true)->count());
        $filter = new OwnerReportFilter(Request::create('/', 'GET', ['period' => 'custom', 'start_date' => '2026-08-01', 'end_date' => '2026-09-30']));
        $this->assertSame(0.0, app(OwnerReportService::class)->summary('pendapatan', $filter)['Total Pendapatan']);
        fwrite(STDERR, "\nDisposable SQLite migration + all demo seeders twice: PASS, no duplicates.\n");
    }

    public function test_public_routes_and_local_assets_render_without_missing_view(): void
    {
        foreach (['/', '/login', '/register', '/lupa-password'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            preg_match_all('#(?:src|href)=["\']https?://localhost/([^"\']+)["\']#', $html, $matches);
            foreach ($matches[1] as $asset) {
                $asset = explode('?', html_entity_decode($asset))[0];
                if (preg_match('/\.(css|js|svg|png|webp|jpg|ico|json)$/', $asset)) {
                    $this->assertFileExists(public_path($asset));
                }
            }
        }
        $this->get('/lupa-password')->assertSee('belum menyediakan reset kata sandi melalui email');
    }

    public function test_production_error_responses_hide_exception_details(): void
    {
        config(['app.debug' => false]);
        Route::get('/qa-test-error', fn () => throw new \RuntimeException('DUMMY_PRIVATE_ERROR_SENTINEL'));
        $this->get('/qa-test-error')->assertStatus(500)->assertDontSee('DUMMY_PRIVATE_ERROR_SENTINEL')->assertDontSee('Stack trace');
        $this->get('/qa-nonexistent-route')->assertNotFound()->assertDontSee('Stack trace');
        $this->actingAs(User::factory()->create(['level' => 1]));
        $this->get('/dashboard/pemilik')->assertForbidden()->assertDontSee('Stack trace');
    }
}
