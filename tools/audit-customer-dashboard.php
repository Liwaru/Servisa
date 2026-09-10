<?php

use App\Http\Controllers\CustomerDashboardController;
use App\Models\User;
use App\Services\CustomerDashboardData;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

// CLI-only, read-only business data audit. No seeding or business writes.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$user = User::where('username', 'pelanggan')->where('level', 1)->firstOrFail();
$tables = ['users', 'kendaraan', 'layanan', 'sparepart', 'servis', 'detail_servis', 'pembayaran', 'penugasan_mekanik', 'riwayat_status'];
$before = [];
foreach ($tables as $table) {
    $before[$table] = hash('sha256', DB::table($table)->orderByRaw('1')->get()->toJson());
}
$request = Request::create('http://localhost:8000/dashboard');
$request->setUserResolver(fn () => $user);
$app->instance('request', $request);
Auth::setUser($user);
config(['session.driver' => 'array']);
$queries = [];
DB::listen(function ($query) use (&$queries) {
    $queries[] = $query->time;
});
$start = hrtime(true);
$view = app(CustomerDashboardController::class)->index($request, app(CustomerDashboardData::class));
$data = $view->getData();
$html = $view->render();
$elapsed = (hrtime(true) - $start) / 1e6;
$queryCount = count($queries);
$queryMs = array_sum($queries);
$ownerOrders = fn () => DB::table('servis')->where('id_pelanggan', $user->id_user);
$vehicleCount = DB::table('kendaraan')->where('id_pelanggan', $user->id_user)->count();
$activeCount = $ownerOrders()->whereNotIn('status_servis', ['selesai', 'dibatalkan'])->count();
$next = $ownerOrders()->whereNotIn('status_servis', ['selesai', 'dibatalkan'])->where('tanggal_servis', '>=', now())->orderBy('tanggal_servis')->first();
$total = DB::table('pembayaran as p')->join('servis as s', 's.id_servis', '=', 'p.id_servis')->where('s.id_pelanggan', $user->id_user)->where('p.status', 'berhasil')->sum('p.jumlah');
$dbActive = $ownerOrders()->whereNotIn('status_servis', ['selesai', 'dibatalkan'])
    ->orderByRaw("CASE WHEN status_servis NOT IN ('menunggu', 'diterima', 'mekanik_ditugaskan') THEN 0 ELSE 1 END")
    ->orderByDesc('tanggal_servis')->orderByDesc('created_at')->orderByDesc('id_servis')->first();
$dbHistory = $ownerOrders()->where('status_servis', 'selesai')->orderByDesc('tanggal_selesai')->orderByDesc('created_at')->orderByDesc('id_servis')->limit(2)->get();
$dbVehicles = DB::table('kendaraan')->where('id_pelanggan', $user->id_user)->orderByDesc('created_at')->orderByDesc('id_kendaraan')->limit(2)->get();
$dbServices = DB::table('layanan')->where('status', 'aktif')->orderBy('id_layanan')->limit(6)->pluck('nama_layanan')->all();
$dbEvents = DB::table('riwayat_status as r')->join('servis as s', 's.id_servis', '=', 'r.id_servis')
    ->where('s.id_pelanggan', $user->id_user)->orderByDesc('r.waktu')->orderByDesc('r.id_riwayat')->limit(3)
    ->get(['r.status', 'r.catatan', 'r.waktu', 's.kode_servis']);
$dbPayments = DB::table('pembayaran as p')->join('servis as s', 's.id_servis', '=', 'p.id_servis')
    ->where('s.id_pelanggan', $user->id_user)->where('p.status', 'berhasil')->whereNotNull('p.tanggal_bayar')
    ->orderByDesc('p.tanggal_bayar')->orderByDesc('p.id_pembayaran')->limit(3)
    ->get(['p.jumlah', 'p.payment_channel', 'p.metode', 'p.tanggal_bayar']);
$dbNotifications = $dbEvents->map(fn ($r) => ['description' => $r->catatan, 'time' => $r->waktu])
    ->concat($dbPayments->map(fn ($p) => ['description' => 'Rp '.number_format((float) $p->jumlah, 0, ',', '.').' · '.strtoupper($p->payment_channel ?: $p->metode), 'time' => $p->tanggal_bayar]))
    ->sortByDesc('time')->take(3)->values();
$titleFromDb = function ($order): string {
    $names = DB::table('detail_servis as d')->join('layanan as l', 'l.id_layanan', '=', 'd.id_layanan')
        ->where('d.id_servis', $order->id_servis)->orderBy('d.id_detail')->pluck('l.nama_layanan')->unique()->values();

    return $names->isEmpty() ? 'Servis Kendaraan' : ($names->count() > 2 ? $names->first().' + '.($names->count() - 1).' layanan lainnya' : $names->implode(' & '));
};
$same = function ($db, $render, string $element): void {
    if ($db !== $render) {
        throw new RuntimeException('DB/render mismatch: '.$element);
    }
};
$same($dbActive?->kode_servis, $data['activeOrder']['code'] ?? null, 'active order code');
if ($dbActive) {
    $vehicle = DB::table('kendaraan')->where('id_kendaraan', $dbActive->id_kendaraan)->where('id_pelanggan', $user->id_user)->first();
    $mechanic = DB::table('penugasan_mekanik as p')->join('users as u', 'u.id_user', '=', 'p.id_mekanik')->where('p.id_servis', $dbActive->id_servis)->orderByDesc('p.tanggal_ditugaskan')->value('u.username');
    $activeDb = [
        'service' => $titleFromDb($dbActive), 'vehicle' => trim($vehicle->merk.' '.$vehicle->model), 'plate' => $vehicle->no_polisi,
        'date' => Carbon\Carbon::parse($dbActive->tanggal_servis)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y'),
        'time' => Carbon\Carbon::parse($dbActive->tanggal_servis)->timezone('Asia/Jakarta')->format('H:i').' WIB',
        'address' => $dbActive->alamat_lokasi ?: 'Servisa Workshop', 'mechanic' => $mechanic, 'statusKey' => $dbActive->status_servis,
    ];
    foreach ($activeDb as $key => $value) {
        $same($value, $data['activeOrder'][$key], 'active order '.$key);
    }
}
$same($dbHistory->pluck('kode_servis')->all(), array_column($data['serviceHistory'], 'code'), 'history ownership/order');
$same($dbVehicles->pluck('no_polisi')->all(), array_column($data['vehicles'], 'plate'), 'vehicle ownership/order');
$same($dbServices, array_column($data['services'], 'name'), 'popular services');
$same($dbNotifications->pluck('description')->all(), array_column($data['notifications'], 'description'), 'latest notification sources');
$verifyHtml = function (string $content) use ($same, $data, $dbHistory, $dbVehicles, $dbServices, $dbNotifications, $titleFromDb, $dbActive): array {
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">'.$content);
    $xpath = new DOMXPath($document);
    $text = fn ($query) => array_map(fn ($node) => trim(preg_replace('/\s+/u', ' ', $node->textContent)), iterator_to_array($xpath->query($query)));
    $same(array_column($data['stats'], 'value'), $text('//article[@class="d-stat"]//strong'), 'HTML stat cards');
    $same($dbServices, $text('//div[@class="d-service-grid"]/a/span[last()]'), 'HTML popular services');
    foreach ($dbVehicles as $index => $vehicle) {
        $row = '//article[@class="d-vehicle"]['.($index + 1).']';
        $same([trim($vehicle->merk.' '.$vehicle->model)], $text($row.'//h3'), 'HTML vehicle name');
        $same([$vehicle->no_polisi, collect([$vehicle->tahun, $vehicle->warna])->filter()->implode(' · ')], $text($row.'/div/p'), 'HTML plate/year/color');
    }
    foreach ($dbHistory as $index => $order) {
        $row = '//article[@class="d-history-row"]['.($index + 1).']';
        $same([$titleFromDb($order)], $text($row.'//h3'), 'HTML history service');
        $same(['Rp '.number_format((float) $order->total_biaya, 0, ',', '.')], $text($row.'/strong'), 'HTML history price');
        $same([Carbon\Carbon::parse($order->tanggal_selesai ?: $order->created_at)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y')], $text($row.'/span[@class="d-history-date"]'), 'HTML history date');
    }
    if ($dbActive) {
        $same([$data['activeOrder']['service']], $text('//div[@class="d-order-copy"]/h3'), 'HTML active service');
        foreach (['code', 'vehicle', 'plate', 'date', 'time', 'address', 'mechanic', 'status'] as $key) {
            $value = $data['activeOrder'][$key];
            if ($value !== null && ! str_contains(implode(' ', $text('//div[@class="d-order-inner"]')), $value)) {
                throw new RuntimeException('HTML active order missing '.$key);
            }
        }
        $same($data['activeOrder']['stepStates'], $text('//ol[@class="d-timeline"]/li/@data-state'), 'HTML timeline');
    }
    $same($dbNotifications->pluck('description')->all(), $text('//article[@class="d-notification"]/div/p'), 'HTML notification descriptions');
    $count = $dbNotifications->count();
    $badge = $text('//aside//span[@class="d-count"]');
    $same($count ? [(string) $count] : [], $badge, 'HTML sidebar badge');

    return ['stats' => $text('//article[@class="d-stat"]//strong'), 'notifications' => $count, 'sidebar_badge' => $badge, 'all_sections_match' => true];
};
$htmlVerification = $verifyHtml($html);
$expected = [(string) $activeCount, (string) $vehicleCount, $next ? Carbon\Carbon::parse($next->tanggal_servis)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y') : 'Belum Ada', 'Rp '.number_format((float) $total, 0, ',', '.')];
if ($expected !== array_column($data['stats'], 'value')) {
    throw new RuntimeException('DB/dashboard stats mismatch');
}
foreach ($data['stats'] as $stat) {
    if (! str_contains($html, e($stat['value']))) {
        throw new RuntimeException('Stat absent from HTML');
    }
}
foreach ($data['vehicles'] as $vehicle) {
    if (! str_contains($html, e($vehicle['plate']))) {
        throw new RuntimeException('Vehicle absent from HTML');
    }
}
if ($data['activeOrder'] && ! str_contains($html, e($data['activeOrder']['code']))) {
    throw new RuntimeException('Order absent from HTML');
}
foreach ($data['notifications'] as $event) {
    if (! str_contains($html, e($event['description']))) {
        throw new RuntimeException('Event absent from HTML');
    }
}
foreach ($before as $table => $hash) {
    if ($hash !== hash('sha256', DB::table($table)->orderByRaw('1')->get()->toJson())) {
        throw new RuntimeException('Business table changed');
    }
}
$report = [
    'checked_at_utc' => now()->toDateTimeString(), 'user' => $user->username,
    'query_count_controller_and_blade' => $queryCount, 'db_query_ms' => round($queryMs, 2), 'controller_and_blade_ms' => round($elapsed, 2),
    'database' => ['vehicle_count' => $vehicleCount, 'active_count' => $activeCount, 'next_schedule_utc' => $next?->tanggal_servis, 'successful_payment_total' => $total],
    'dashboard' => array_intersect_key($data, array_flip(['stats', 'activeOrder', 'vehicles', 'serviceHistory', 'notifications'])),
    'business_tables_unchanged' => true,
    'html_verification' => $htmlVerification,
    'latest_status_rows' => $dbEvents,
    'greeting' => 'Halo, '.$user->display_name.'!',
];
if (in_array('--http', $argv, true)) {
    // Exercise the existing demo account's normal CSRF/login flow through nginx.
    $curl = curl_init('http://web/login');
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 30]);
    try {
        foreach (['/', '/register', '/login'] as $path) {
            curl_setopt($curl, CURLOPT_URL, 'http://web'.$path);
            $login = curl_exec($curl);
            $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if ($status !== 200) {
                throw new RuntimeException('Public page HTTP check failed: '.$path);
            }
            $report['http'][] = ['path' => $path, 'status' => $status];
        }
        if (curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200 || ! preg_match('/name="_token" value="([^"]+)"/', $login, $match)) {
            throw new RuntimeException('Login page/CSRF check failed');
        }
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query(['_token' => $match[1], 'username' => 'pelanggan', 'password' => 'pelanggan']));
        curl_exec($curl);
        if (curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 302) {
            throw new RuntimeException('Demo login failed');
        }
        curl_setopt($curl, CURLOPT_HTTPGET, true);
        foreach (['/dashboard', '/dashboard/pelanggan'] as $path) {
            curl_setopt($curl, CURLOPT_URL, 'http://web'.$path);
            $body = curl_exec($curl);
            $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if ($status !== 200 || ! str_contains($body, e('Halo, '.$user->display_name.'!'))) {
                throw new RuntimeException('Authenticated dashboard HTTP check failed');
            }
            $verifyHtml($body);
            foreach ($expected as $value) {
                if (! str_contains($body, e($value))) {
                    throw new RuntimeException('HTTP dashboard differs from DB');
                }
            }
            if (($data['activeOrder'] && ! str_contains($body, e($data['activeOrder']['code']))) || str_contains($body, 'Mode pratinjau')) {
                throw new RuntimeException('HTTP dashboard order/demo label mismatch');
            }
            $report['http'][] = ['path' => $path, 'status' => $status, 'ttfb_ms' => round(curl_getinfo($curl, CURLINFO_STARTTRANSFER_TIME) * 1000, 2)];
        }
        curl_setopt($curl, CURLOPT_URL, 'http://web/dashboard/pelanggan/profil');
        $body = curl_exec($curl);
        if (curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
            throw new RuntimeException('Profile HTTP check failed');
        }
        foreach (['nama_lengkap', 'username', 'no_hp', 'email', 'alamat'] as $field) {
            if ($user->$field && ! str_contains($body, e($user->$field))) {
                throw new RuntimeException('Profile HTTP/DB mismatch: '.$field);
            }
        }
        if (! str_contains($body, e('Status akun: '.ucfirst($user->status_akun)))
            || ! str_contains($body, e(($user->profile_photo_url ? 'Foto profil ' : 'Avatar ').$user->display_name))) {
            throw new RuntimeException('Profile account status/avatar mismatch');
        }
        $report['profile'] = $user->only(['id_user', 'nama_lengkap', 'username', 'no_hp', 'email', 'alamat', 'foto_profil', 'status_akun']);
        $report['http'][] = ['path' => '/dashboard/pelanggan/profil', 'status' => 200, 'profile_matches_db' => true];
        if (! preg_match('/name="_token" value="([^"]+)"/', $body, $match)) {
            throw new RuntimeException('Logout CSRF missing');
        }
        curl_setopt($curl, CURLOPT_URL, 'http://web/logout');
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query(['_token' => $match[1]]));
        curl_exec($curl);
        if (curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 302) {
            throw new RuntimeException('Logout check failed');
        }
    } finally {
        curl_close($curl);
    }
}
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
