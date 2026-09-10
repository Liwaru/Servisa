<?php

// Explicit opt-in creates exactly one labelled real booking; default is read-only.
use App\Models\Layanan;
use App\Models\Servis;
use App\Models\User;
use App\Services\CustomerDashboardData;
use App\Services\ServisBookingService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$user = User::where('username', 'pelanggan')->where('level', 1)->firstOrFail();
$vehicle = $user->kendaraan()->whereIn('model', ['Avanza', 'Brio'])->first();
$services = $vehicle ? Layanan::where('status', 'aktif')->whereIn('jenis_kendaraan', [$vehicle->jenis_kendaraan, 'semua'])->orderBy('id_layanan')->limit(2)->get() : collect();
$counts = fn () => collect(['servis', 'detail_servis', 'riwayat_status', 'pembayaran', 'penugasan_mekanik'])->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
$before = $counts();
$dashboard = app(CustomerDashboardData::class);
$statsBefore = $dashboard->getStats($user);
$activeBefore = $dashboard->getActiveOrder($user);
$marker = '[Verifikasi booking end-to-end Servisa]';
if (! in_array('--create', $argv, true)) {
    echo json_encode(['database' => DB::connection()->getDatabaseName(), 'customer_id' => $user->id_user, 'vehicle' => $vehicle?->only(['id_kendaraan', 'merk', 'model']), 'services' => $services->map->only(['id_layanan', 'nama_layanan', 'harga']), 'counts' => $before], JSON_PRETTY_PRINT).PHP_EOL;
    exit;
}
if (config('database.connections.mysql.host') !== 'db' || DB::connection()->getDatabaseName() !== 'servisa') {
    throw new RuntimeException('Run this verification in Docker app against db:3306/servisa.');
}
if (! $vehicle) {
    fwrite(STDERR, "Booking blocked: no existing Avanza/Brio owned by pelanggan. No data was created.\n");
    exit(1);
}
if (Servis::where('keluhan', 'like', $marker.'%')->exists()) {
    throw new RuntimeException('Verification booking already exists; refusing duplicate test data.');
}
if ($services->count() !== 2) {
    throw new RuntimeException('Two compatible services required.');
}
$curl = curl_init();
curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30]);
$http = function (string $path, ?array $data = null) use ($curl) {
    curl_setopt($curl, CURLOPT_URL, 'http://web'.$path);
    curl_setopt($curl, CURLOPT_POST, $data !== null);
    if ($data !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($data));
    }
    $body = curl_exec($curl);
    if ($body === false || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
        throw new RuntimeException('HTTP verification failed: '.curl_error($curl));
    }

    return $body;
};
$token = function ($html) {
    if (! preg_match('/name="_token" value="([^"]+)"/', $html, $matches)) {
        throw new RuntimeException('CSRF token missing.');
    }

    return html_entity_decode($matches[1]);
};
$login = $http('/login');
$http('/login', ['_token' => $token($login), 'username' => 'pelanggan', 'password' => 'pelanggan']);
$form = $http('/dashboard/pelanggan/pesan-servis');
if (! str_contains($form, 'data-booking-form')) {
    throw new RuntimeException('Authenticated booking form missing.');
}
$payload = ['_token' => $token($form), 'id_kendaraan' => $vehicle->id_kendaraan, 'layanan' => $services->pluck('id_layanan')->all(), 'jenis_servis' => 'bengkel', 'tanggal_servis' => now('Asia/Jakarta')->addDay()->setTime(10, 0)->format('Y-m-d\TH:i'), 'keluhan' => $marker.' Pemeriksaan kondisi kendaraan dan perawatan sesuai layanan terpilih.'];
$html = $http('/dashboard/pelanggan/pesan-servis', $payload);
$order = $user->servis()->where('keluhan', $payload['keluhan'])->sole();
$after = $counts();
$expected = $services->sum(fn ($service) => ServisBookingService::cents($service->harga));
$checks = [
    'redirect_and_flash' => str_contains($html, 'Pesanan '.$order->kode_servis.' berhasil dibuat.'),
    'servis_plus_one' => $after['servis'] === $before['servis'] + 1,
    'details_plus_two' => $after['detail_servis'] === $before['detail_servis'] + 2,
    'history_plus_one' => $after['riwayat_status'] === $before['riwayat_status'] + 1,
    'ownership' => $order->id_pelanggan === $user->id_user && $order->id_kendaraan === $vehicle->id_kendaraan,
    'total' => ServisBookingService::cents($order->total_biaya) === $expected,
    'initial_statuses' => $order->status_servis === 'menunggu' && $order->status_pembayaran === 'belum_dibayar',
    'no_payment_or_assignment' => $after['pembayaran'] === $before['pembayaran'] && $after['penugasan_mekanik'] === $before['penugasan_mekanik'],
    'active_count_incremented' => (int) $dashboard->getStats($user)[0]['value'] === (int) $statsBefore[0]['value'] + 1,
];
$http('/logout', ['_token' => $token($html)]);
curl_close($curl);
echo json_encode(['code' => $order->kode_servis, 'id_servis' => $order->id_servis, 'id_pelanggan' => $order->id_pelanggan, 'id_kendaraan' => $order->id_kendaraan, 'total_biaya' => $order->total_biaya, 'before' => $before, 'after' => $after, 'checks' => $checks, 'active_before' => $statsBefore[0]['value'], 'active_after' => $dashboard->getStats($user)[0]['value'], 'featured_before' => $activeBefore['code'] ?? null, 'featured_after' => $dashboard->getActiveOrder($user)['code'] ?? null], JSON_PRETTY_PRINT).PHP_EOL;
if (in_array(false, $checks, true)) {
    exit(1);
}
