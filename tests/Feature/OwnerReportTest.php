<?php

namespace Tests\Feature;

use App\Models\Servis;
use App\Models\User;
use App\Services\OwnerReportFilter;
use App\Services\OwnerReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OwnerReportTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private int $vehicle;

    private int $serial = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->actingAs(User::factory()->create(['data_origin' => 'operational', 'level' => 4]));
        $this->customer = User::factory()->create(['data_origin' => 'operational', 'level' => 1, 'nama_lengkap' => 'Rina & Putri', 'email' => 'rina@example.test', 'created_at' => '2026-09-01 00:00:00']);
        $this->vehicle = DB::table('kendaraan')->insertGetId(['id_pelanggan' => $this->customer->id_user, 'jenis_kendaraan' => 'mobil', 'merk' => 'Toyota', 'model' => 'Avanza', 'no_polisi' => 'BP OWNER 1']);
    }

    private function order(string $status = 'selesai', string $date = '2026-09-10 00:00:00', array $extra = []): Servis
    {
        return Servis::forceCreate(array_merge(['data_origin' => 'operational', 'id_pelanggan' => $this->customer->id_user, 'id_kendaraan' => $this->vehicle, 'kode_servis' => 'OWNER-'.++$this->serial,
            'jenis_servis' => 'bengkel', 'keluhan' => 'Uji owner', 'status_servis' => $status, 'status_pembayaran' => 'sudah_dibayar', 'total_biaya' => 100000,
            'tanggal_servis' => $date, 'created_at' => $date], $extra));
    }

    private function paid(Servis $order, array $extra = []): void
    {
        DB::table('pembayaran')->insert(array_merge(['id_servis' => $order->id_servis, 'metode' => 'cash', 'payment_channel' => 'cash', 'jumlah' => 100000,
            'status' => 'berhasil', 'is_simulation' => false, 'tanggal_bayar' => $order->tanggal_servis], $extra));
    }

    private function filter(array $extra = []): OwnerReportFilter
    {
        return new OwnerReportFilter(Request::create('/', 'GET', array_merge(['period' => 'month'], $extra)));
    }

    public function test_unknown_and_demo_orders_never_become_operational_revenue(): void
    {
        $unknown = $this->order(extra: ['data_origin' => 'unknown']);
        $demo = $this->order(extra: ['data_origin' => 'demo']);
        $this->paid($unknown);
        $this->paid($demo);
        $service = app(OwnerReportService::class);
        $this->assertSame(0.0, $service->summary('pendapatan', $this->filter())['Total Pendapatan']);
        $unknown->forceFill(['data_origin' => 'operational'])->save();
        $this->assertSame(100000.0, $service->summary('pendapatan', $this->filter())['Total Pendapatan']);
    }

    public function test_public_counts_and_popularity_use_confirmed_operational_sources(): void
    {
        $this->get('/')->assertViewHas('completedCount', 0);
        $demo = $this->order(extra: ['data_origin' => 'demo']);
        $this->paid($demo);
        $this->get('/')->assertViewHas('completedCount', 0);
        $order = $this->order();
        $this->paid($order);
        $this->get('/')->assertViewHas('completedCount', 1);
        $id = DB::table('layanan')->insertGetId(['nama_layanan' => 'Servis Terukur', 'harga' => 100000,
            'kategori' => 'servis', 'jenis_kendaraan' => 'mobil', 'status' => 'aktif'], 'id_layanan');
        DB::table('detail_servis')->insert(['id_servis' => $order->id_servis, 'id_layanan' => $id,
            'jumlah' => 1, 'harga_satuan' => 100000, 'subtotal' => 100000]);
        $dashboard = app(\App\Services\CustomerDashboardData::class);
        $this->assertTrue($dashboard->hasPopularServices());
        DB::table('pembayaran')->where('id_servis', $order->id_servis)->update(['is_simulation' => true]);
        $this->assertFalse($dashboard->hasPopularServices());
    }

    public static function deniedRoles(): array
    {
        return [[1], [2], [3]];
    }

    #[DataProvider('deniedRoles')]
    public function test_other_roles_cannot_access_any_owner_route(int $role): void
    {
        $this->actingAs(User::factory()->create(['data_origin' => 'operational', 'level' => $role]));
        $this->get('/dashboard/pemilik')->assertForbidden();
        foreach (array_keys(OwnerReportService::TITLES) as $type) {
            $this->get('/dashboard/pemilik/laporan/'.$type)->assertForbidden();
            foreach (['print', 'xlsx', 'docx'] as $format) {
                $this->get('/dashboard/pemilik/laporan/'.$type.'/'.$format)->assertForbidden();
            }
        }
    }

    public function test_guest_and_unknown_report_format_cannot_bypass_authorization(): void
    {
        $this->get('/dashboard/pemilik/laporan/sparepart')->assertNotFound();
        $this->get('/dashboard/pemilik/laporan/servis/pdf')->assertNotFound();
        auth()->logout();
        $this->get('/dashboard/pemilik')->assertRedirect('/login');
        $this->get('/dashboard/pemilik/laporan/servis/docx')->assertRedirect('/login');
    }

    public function test_dashboard_metrics_and_all_reports_render_real_data(): void
    {
        $this->paid($this->order());
        $this->order('selesai_servis');
        $this->order('dalam_perbaikan', extra: ['jenis_servis' => 'panggilan']);
        $this->order('dibatalkan');
        $this->get('/dashboard/pemilik?period=month')->assertOk()->assertViewHas('summary', fn ($s) => $s === ['Total Pendapatan' => 100000.0, 'Total Servis' => 4, 'Total Pelanggan Terdaftar' => 1, 'Servis Selesai' => 2]);
        foreach (OwnerReportService::TITLES as $type => $title) {
            $this->get('/dashboard/pemilik/laporan/'.$type)->assertOk()->assertSee($title)->assertSee('Rina &amp; Putri', false);
        }
        $summary = app(OwnerReportService::class)->summary('servis', $this->filter());
        $this->assertSame(['Total Servis' => 4, 'Servis Selesai' => 2, 'Servis Aktif' => 1, 'Servis Dibatalkan' => 1, 'Bengkel' => 3, 'Panggilan' => 1], $summary);
    }

    public function test_revenue_excludes_pending_failed_cancelled_simulation_unverified_and_unpaid(): void
    {
        $this->paid($this->order());
        $this->paid($this->order(), ['metode' => 'midtrans', 'payment_channel' => 'qris', 'jumlah' => 250000, 'midtrans_order_id' => 'verified-order', 'verified_at' => now()]);
        foreach ([['status' => 'menunggu'], ['status' => 'gagal'], ['is_simulation' => true], ['midtrans_order_id' => 'unverified'], ['metode' => 'midtrans'], ['tanggal_bayar' => null]] as $extra) {
            $this->paid($this->order(), $extra);
        }
        $this->paid($this->order('dibatalkan'));
        $this->paid($this->order(extra: ['status_pembayaran' => 'belum_dibayar']));
        $service = app(OwnerReportService::class);
        $filter = $this->filter();
        $this->assertSame(['Total Pendapatan' => 350000.0, 'Transaksi Berhasil' => 2, 'Rata-rata Transaksi' => 175000.0, 'Cash' => 100000.0, 'Midtrans' => 250000.0], $service->summary('pendapatan', $filter));
        $this->assertSame(2, $service->rows('pendapatan', $filter)->count());
        $this->assertSame(350000.0, array_sum($service->chart('pendapatan', $filter)['series'][0]['values']));
    }

    public function test_custom_wib_boundaries_and_search_are_shared_by_summary_chart_table(): void
    {
        $this->paid($this->order(date: '2026-09-09 16:59:59'));
        $inside = $this->order(date: '2026-09-09 17:00:00');
        $this->paid($inside);
        $this->paid($this->order(date: '2026-09-10 16:59:59'));
        $this->paid($this->order(date: '2026-09-10 17:00:00'));
        $service = app(OwnerReportService::class);
        foreach (['pendapatan', 'servis'] as $type) {
            $filter = $this->filter(['period' => 'custom', 'start_date' => '2026-09-10', 'end_date' => '2026-09-10', 'group' => 'daily']);
            $this->assertSame(2, $service->rows($type, $filter)->count());
            $filter->search = $inside->kode_servis;
            $this->assertSame(1, $service->rows($type, $filter)->count());
            $this->assertEquals($type === 'pendapatan' ? 100000 : 1, $service->chart($type, $filter)['series'][0]['values'][0]);
        }
        $this->assertSame(4, $service->rows('servis', $this->filter(['search' => 'BP OWNER']))->count());
    }

    public function test_customer_roster_activity_new_customers_and_per_customer_totals(): void
    {
        User::factory()->create(['data_origin' => 'operational', 'level' => 1, 'created_at' => '2025-01-01']);
        User::factory()->create(['data_origin' => 'operational', 'level' => 1, 'created_at' => '2026-10-05']);
        $this->paid($this->order());
        $this->order('menunggu');
        $this->order(date: '2026-08-01');
        $service = app(OwnerReportService::class);
        $filter = $this->filter();
        $this->assertSame(['Total Pelanggan Terdaftar' => 2, 'Pelanggan Aktif' => 1, 'Pelanggan Baru' => 1, 'Total Servis Pelanggan' => 2], $service->summary('pelanggan', $filter));
        foreach ([$this->customer->username, $this->customer->no_hp, $this->customer->email, 'Rina'] as $search) {
            $filter->search = $search;
            $rows = $service->rows('pelanggan', $filter)->get();
            $this->assertCount(1, $rows);
            $this->assertEquals(2, $rows[0]->service_count);
            $this->assertEquals(100000, $rows[0]->paid_total);
            $this->assertEquals(1, $rows[0]->vehicle_count);
        }
        $chart = $service->chart('pelanggan', $filter);
        $this->assertSame([1.0], $chart['series'][0]['values']);
        $this->assertSame([1.0], $chart['series'][1]['values']);
    }

    public static function chartPeriods(): array
    {
        return [['daily', 30], ['weekly', 12], ['monthly', 12], ['yearly', 5]];
    }

    #[DataProvider('chartPeriods')]
    public function test_graph_aggregation_and_zero_buckets(string $group, int $count): void
    {
        $this->paid($this->order(date: '2026-09-14 23:00:00'));
        $this->paid($this->order(date: '2026-09-15 00:00:00'));
        $filter = $this->filter(['period' => 'trend', 'group' => $group]);
        $chart = app(OwnerReportService::class)->chart('pendapatan', $filter);
        $this->assertCount($count, $chart['labels']);
        $this->assertSame(200000.0, array_sum($chart['series'][0]['values']));
        $this->assertContains(0.0, $chart['series'][0]['values']);
        if ($group === 'weekly') {
            foreach ($chart['keys'] as $key) {
                $this->assertSame(1, CarbonImmutable::parse($key)->dayOfWeekIso);
            }
        }
    }

    public static function periods(): array
    {
        return [['today', '2026-09-15'], ['week', '2026-09-14'], ['month', '2026-09-01'], ['year', '2026-01-01']];
    }

    #[DataProvider('periods')]
    public function test_calendar_filters(string $period, string $expectedStart): void
    {
        $this->assertSame($expectedStart, $this->filter(['period' => $period])->start->toDateString());
    }

    public static function invalidFilters(): array
    {
        return [[['period' => 'custom']], [['period' => 'custom', 'start_date' => 'bad', 'end_date' => '2026-09-15']], [['period' => 'custom', 'start_date' => '2026-09-16', 'end_date' => '2026-09-15']], [['period' => 'custom', 'start_date' => '2000-01-01', 'end_date' => '2026-09-15']], [['group' => 'injected']], [['search' => str_repeat('x', 101)]]];
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filter_rejected_for_page_and_export(array $query): void
    {
        foreach (['', '/xlsx'] as $suffix) {
            $this->getJson('/dashboard/pemilik/laporan/servis'.$suffix.'?'.http_build_query($query))->assertUnprocessable();
        }
    }

    public static function exports(): array
    {
        $out = [];
        foreach (array_keys(OwnerReportService::TITLES) as $type) {
            foreach (['print', 'xlsx', 'docx'] as $format) {
                $out[] = [$type, $format];
            }
        }

        return $out;
    }

    #[DataProvider('exports')]
    public function test_export_files_follow_filter_and_search_and_are_valid(string $type, string $format): void
    {
        $this->customer->update(['nama_lengkap' => '=HYPERLINK("bad") <script>alert(1)</script> & Rina']);
        $included = $this->order();
        $this->paid($included);
        $outside = $this->order(date: '2026-08-01');
        $this->paid($outside);
        $this->paid($this->order());
        $query = ['period' => 'custom', 'start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'search' => $type === 'pelanggan' ? 'Rina' : $included->kode_servis];
        $response = $this->get('/dashboard/pemilik/laporan/'.$type.'/'.$format.'?'.http_build_query($query))->assertOk();
        if ($format === 'print') {
            $response->assertSee(OwnerReportService::TITLES[$type])->assertDontSee('<script>alert(1)</script>', false)->assertSee('logo-servisa.png')->assertSee('September 2026');
            if ($type !== 'pelanggan') {
                $response->assertSee($included->kode_servis)->assertDontSee($outside->kode_servis);
            }

            return;
        }
        $response->assertDownload();
        $path = $response->baseResponse->getFile()->getPathname();
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path));
            $this->assertNotFalse($zip->locateName('[Content_Types].xml'));
            if ($format === 'docx') {
                $xml = $zip->getFromName('word/document.xml');
                $doc = new \DOMDocument;
                $this->assertTrue($doc->loadXML($xml));
                $this->assertStringContainsString(OwnerReportService::TITLES[$type], $doc->textContent);
                $this->assertStringNotContainsString('<script>', $xml);
                if ($type !== 'pelanggan') {
                    $this->assertStringContainsString($included->kode_servis, $doc->textContent);
                    $this->assertStringNotContainsString($outside->kode_servis, $doc->textContent);
                }
            }
            $zip->close();
            if ($format === 'xlsx') {
                $book = IOFactory::load($path);
                $sheet = $book->getActiveSheet();
                $all = json_encode($sheet->toArray());
                $this->assertStringContainsString(OwnerReportService::TITLES[$type], $all);
                $numeric = false;
                foreach ($sheet->getRowIterator() as $row) {
                    foreach ($row->getCellIterator() as $cell) {
                        $this->assertNotSame('f', $cell->getDataType());
                        if (is_numeric($cell->getValue()) && $cell->getValue() >= 100000) {
                            $numeric = true;
                        }
                    }
                }
                $this->assertTrue($numeric);
                if ($type !== 'pelanggan') {
                    $this->assertStringContainsString($included->kode_servis, $all);
                    $this->assertStringNotContainsString($outside->kode_servis, $all);
                }
                $book->disconnectWorksheets();
            }
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_pagination_retains_filters_and_query_count_is_bounded_without_business_writes(): void
    {
        $this->order();
        DB::enableQueryLog();
        $this->get('/dashboard/pemilik/laporan/servis?period=month&search=OWNER&group=daily')->assertOk();
        $first = count(DB::getQueryLog());
        DB::disableQueryLog();
        for ($i = 0; $i < 20; $i++) {
            $this->order();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get('/dashboard/pemilik/laporan/servis?period=month&search=OWNER&group=daily')->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertSame($first, count($queries));
        $this->assertLessThanOrEqual(8, count($queries));
        foreach ($queries as $query) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete)/i', $query['query']);
        }
        $rows = $response->viewData('rows');
        $this->assertCount(15, $rows);
        $this->assertSame(21, $rows->total());
        $this->assertStringContainsString('search=OWNER', $rows->nextPageUrl());
        $this->assertStringContainsString('group=daily', $rows->nextPageUrl());
        fwrite(STDERR, "\nOwner service report query audit: {$first} queries, unchanged after more rows.\n");
    }

    public function test_week_year_boundary_and_distinct_active_customers(): void
    {
        $this->paid($this->order(date: '2025-12-31 18:00:00'));
        $this->paid($this->order(date: '2026-01-01 01:00:00'));
        $this->paid($this->order(date: '2026-01-04 17:00:00'));
        $this->customer->forceFill(['created_at' => '2025-01-01'])->save();
        $filter = $this->filter(['period' => 'custom', 'start_date' => '2026-01-01', 'end_date' => '2026-01-06', 'group' => 'weekly']);
        $service = app(OwnerReportService::class);
        $chart = $service->chart('pendapatan', $filter);
        $this->assertSame(['2025-12-29', '2026-01-05'], $chart['keys']);
        $this->assertSame([200000.0, 100000.0], $chart['series'][0]['values']);
        $this->assertSame([1.0, 1.0], $service->chart('pelanggan', $filter)['series'][1]['values']);
        $this->assertSame(1, $service->summary('pelanggan', $filter)['Pelanggan Aktif']);
        $filter->group = 'yearly';
        $this->assertSame(['2026-01-01'], $service->chart('pendapatan', $filter)['keys']);
    }

    public function test_latest_mechanic_assignment_does_not_duplicate_report_rows(): void
    {
        $order = $this->order();
        $mechanics = User::factory()->count(2)->create(['level' => 2]);
        $admin = User::factory()->create(['data_origin' => 'operational', 'level' => 3]);
        foreach ($mechanics as $mechanic) {
            DB::table('penugasan_mekanik')->insert(['id_servis' => $order->id_servis, 'id_mekanik' => $mechanic->id_user, 'id_admin' => $admin->id_user, 'status' => 'ditugaskan']);
        }
        $rows = app(OwnerReportService::class)->rows('servis', $this->filter())->get();
        $this->assertCount(1, $rows);
        $this->assertSame($mechanics->last()->display_name, $rows[0]->mechanic);
    }

    public function test_query_counts_for_dashboard_revenue_and_customers_remain_constant(): void
    {
        $paths = ['/dashboard/pemilik', '/dashboard/pemilik/laporan/pendapatan', '/dashboard/pemilik/laporan/pelanggan'];
        $measure = function () use ($paths) {
            $counts = [];
            foreach ($paths as $path) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->get($path)->assertOk();
                $queries = DB::getQueryLog();
                DB::disableQueryLog();
                foreach ($queries as $q) {
                    $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete)/i', $q['query']);
                }
                $counts[] = count($queries);
            }

            return $counts;
        };
        $this->paid($this->order());
        $before = $measure();
        for ($i = 0; $i < 16; $i++) {
            $this->paid($this->order());
        }
        $this->assertSame($before, $measure());
        $this->assertLessThanOrEqual(14, $before[0]);
        $this->assertLessThanOrEqual(8, $before[1]);
        $this->assertLessThanOrEqual(10, $before[2]);
        fwrite(STDERR, '\nOwner query counts dashboard/revenue/customers: '.implode('/', $before)."\n");
        $dashboard = $this->get('/dashboard/pemilik')->assertOk();
        $this->assertCount(5, $dashboard->viewData('recentServices'));
        $this->assertCount(5, $dashboard->viewData('recentPayments'));
    }

    public function test_empty_reports_and_exports_are_usable(): void
    {
        foreach (array_keys(OwnerReportService::TITLES) as $type) {
            $this->get('/dashboard/pemilik/laporan/'.$type.'?search=absent')->assertOk()->assertSee('Tidak ada data pada periode ini.');
            $this->get('/dashboard/pemilik/laporan/'.$type.'/print?search=absent')->assertOk()->assertSee('Tidak ada data pada periode ini.');
            foreach (['xlsx', 'docx'] as $format) {
                $response = $this->get('/dashboard/pemilik/laporan/'.$type.'/'.$format.'?search=absent')->assertOk()->assertDownload();
                $path = $response->baseResponse->getFile()->getPathname();
                try {
                    $this->assertGreaterThan(1000, filesize($path));
                } finally {
                    unlink($path);
                }
            }
        }
    }
}
