<?php

use App\Http\Controllers\CustomerDashboardController;
use App\Models\User;
use App\Services\CustomerDashboardData;
use App\Support\VehicleIcons;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['session.driver' => 'array']);
// Mirror the web middleware's empty error bag when rendering from CLI.
view()->share('errors', new ViewErrorBag);
$snapshots = [];
foreach (['users', 'kendaraan', 'layanan', 'sparepart', 'servis', 'detail_servis', 'pembayaran', 'penugasan_mekanik', 'riwayat_status'] as $table) {
    $snapshots[$table] = hash('sha256', DB::table($table)->orderByRaw('1')->get()->toJson());
}
$report = [];
foreach (User::where('level', 1)->with('kendaraan')->get() as $user) {
    Auth::setUser($user);
    $request = Request::create('http://localhost:8000/dashboard/pelanggan/kendaraan');
    $request->setUserResolver(fn () => $user);
    $app->instance('request', $request);
    $controller = app(CustomerDashboardController::class);
    foreach (['dashboard' => $controller->index($request, app(CustomerDashboardData::class)), 'kendaraan' => $controller->section($request, app(CustomerDashboardData::class), 'kendaraan')] as $page => $view) {
        $html = $view->render();
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($document);
        foreach ($xpath->query('//article[@class="d-vehicle"]') as $card) {
            $plate = trim($xpath->query('./div/p[1]', $card)->item(0)->textContent);
            $vehicle = $user->kendaraan->firstWhere('no_polisi', $plate);
            if (! $vehicle) {
                throw new RuntimeException('Unowned vehicle rendered.');
            }
            $expected = VehicleIcons::logo($vehicle->merk);
            $slug = $expected ? 'simple-icons:'.$expected['slug'] : 'fallback';
            $actual = $xpath->query('.//*[@data-brand-icon]', $card)->item(0)?->getAttribute('data-brand-icon');
            if ($actual !== $slug || ! str_contains($card->textContent, $vehicle->model)
                || ! $xpath->query('.//*[@data-vehicle-type-icon="'.VehicleIcons::type($vehicle->jenis_kendaraan).'"]', $card)->length) {
                throw new RuntimeException('DB/card icon identity mismatch.');
            }
            $report[] = ['user' => $user->username, 'page' => $page, 'vehicle' => $vehicle->merk.' '.$vehicle->model, 'plate' => $plate, 'brand_logo' => $actual, 'type_icon' => VehicleIcons::type($vehicle->jenis_kendaraan)];
        }
    }
}
$fallback = Blade::render('<x-vehicle-brand-logo brand="Brand Tidak Ada" vehicle-type="motor" />');
if (! str_contains($fallback, 'data-brand-icon="fallback"') || ! str_contains($fallback, 'lucide-bike')) {
    throw new RuntimeException('Fallback failed.');
}
foreach ($snapshots as $table => $snapshot) {
    if ($snapshot !== hash('sha256', DB::table($table)->orderByRaw('1')->get()->toJson())) {
        throw new RuntimeException('Database changed.');
    }
}
foreach (['icon', 'icon_name', 'brand_icon', 'logo', 'logo_url'] as $field) {
    if (Schema::hasColumn('kendaraan', $field)) {
        throw new RuntimeException('Unexpected presentation field in database.');
    }
}
echo json_encode(['cards' => $report, 'unknown_brand_fallback' => 'bike', 'business_data_unchanged' => true, 'no_icon_columns' => true], JSON_PRETTY_PRINT).PHP_EOL;
