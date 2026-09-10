<?php

// Docker-only audit: reads the real booking over HTTP; cancels only a rolled-back fixture.
use App\Models\User;
use App\Services\CustomerDashboardData;
use App\Services\CustomerOrderService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.mysql.host') !== 'db' || DB::connection()->getDatabaseName() !== 'servisa') {
    throw new RuntimeException('Run inside Docker app using db:3306/servisa.');
}
$user = User::where('username', 'pelanggan')->where('level', 1)->firstOrFail();
$order = $user->servis()->where('kode_servis', 'SV-20260910-9D4O80B9KXFIF6NQ')->with('detailServis')->firstOrFail();
$counts = fn () => collect(['kendaraan', 'servis', 'detail_servis', 'riwayat_status', 'pembayaran', 'penugasan_mekanik'])->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
$before = $counts();
$curl = curl_init();
curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60]);
$http = function ($path, $data = null) use ($curl) {
    curl_setopt($curl, CURLOPT_URL, 'http://web'.$path);
    curl_setopt($curl, CURLOPT_POST, $data !== null);
    if ($data !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($data));
    }
    $body = curl_exec($curl);
    if ($body === false || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
        throw new RuntimeException('HTTP check failed: '.curl_error($curl));
    }

    return $body;
};
$token = function ($html) {
    if (! preg_match('/name="_token" value="([^"]+)"/', $html, $matches)) {
        throw new RuntimeException('Missing CSRF token');
    }

    return html_entity_decode($matches[1]);
};
$login = $http('/login');
$http('/login', ['_token' => $token($login), 'username' => 'pelanggan', 'password' => 'pelanggan']);
$list = $http('/dashboard/pelanggan/pesanan?status=menunggu&q='.urlencode($order->kode_servis));
$detail = $http('/dashboard/pelanggan/pesanan/'.$order->id_servis);
$checks = [
    'real_booking_in_filtered_list' => str_contains($list, $order->kode_servis),
    'detail_link' => str_contains($list, '/dashboard/pelanggan/pesanan/'.$order->id_servis),
    'vehicle' => str_contains($detail, 'Toyota Avanza') && str_contains($detail, 'BP 1234 HH'),
    'two_services' => $order->detailServis->count() === 2 && $order->detailServis->every(fn ($row) => str_contains($detail, $row->keterangan)),
    'total' => str_contains($detail, 'Rp 500.000'),
    'status' => str_contains($detail, 'Menunggu Konfirmasi') && str_contains($detail, 'Belum Dibayar'),
    'timeline' => str_contains($detail, 'Pesanan servis dibuat oleh pelanggan.'),
    'cancel_confirmation' => str_contains($detail, 'Batalkan pesanan ini?') && str_contains($detail, 'Ya, Batalkan'),
];
$http('/logout', ['_token' => $token($detail)]);
curl_close($curl);
$service = app(CustomerOrderService::class);
DB::enableQueryLog();
DB::flushQueryLog();
$service->listing($user, 'semua', '');
$listQueries = count(DB::getQueryLog());
DB::flushQueryLog();
$service->detail($user, $order->id_servis);
$detailQueries = count(DB::getQueryLog());
DB::disableQueryLog();
DB::beginTransaction();
try {
    $fixture = $order->replicate();
    $fixture->kode_servis = 'TEST-CANCEL-'.Str::upper(Str::random(12));
    $fixture->keluhan = 'Temporary cancellation fixture: transaction will roll back.';
    $fixture->save();
    $activeBefore = (int) app(CustomerDashboardData::class)->getStats($user)[0]['value'];
    $historyBefore = DB::table('riwayat_status')->count();
    $service->cancel($user, $fixture->id_servis);
    $checks['cancel_fixture_status'] = $fixture->fresh()->status_servis === 'dibatalkan';
    $checks['cancel_fixture_one_event'] = DB::table('riwayat_status')->count() === $historyBefore + 1;
    $checks['cancel_fixture_active_decreased'] = (int) app(CustomerDashboardData::class)->getStats($user)[0]['value'] === $activeBefore - 1;
    $checks['baseline_booking_untouched'] = $order->fresh()->status_servis === 'menunggu';
} finally {
    DB::rollBack();
}
$checks['all_fixture_rows_rolled_back'] = $counts() === $before;
echo json_encode(['database' => 'Docker db:3306/servisa', 'customer_id' => $user->id_user, 'booking_id' => $order->id_servis, 'booking_code' => $order->kode_servis, 'checks' => $checks, 'before' => $before, 'after' => $counts(), 'query_counts_service_only' => ['list' => $listQueries, 'detail' => $detailQueries]], JSON_PRETTY_PRINT).PHP_EOL;
if (in_array(false, $checks, true)) {
    exit(1);
}
