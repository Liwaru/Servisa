<?php
// Opt-in nginx/FPM/MySQL HTTP audit. Creates only one tagged login user; no business fixtures.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--run') exit("Usage: php tools/verify-owner-reports.php --run\n");
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Models\User;
$tables = ['users','kendaraan','layanan','sparepart','servis','detail_servis','pembayaran','penugasan_mekanik','riwayat_status','notifikasi','midtrans_payment_attempts'];
$snapshot = function () use ($tables) {
    $result = [];
    foreach ($tables as $table) {
        $rows = DB::table($table)->orderByRaw('1')->get();
        $result[$table] = ['count' => $rows->count(), 'hash' => hash('sha256', $rows->toJson())];
    }
    return $result;
};
$before = $snapshot(); $user = null; $jar = tempnam(sys_get_temp_dir(), 'servisa-owner-cookie-');
$assert = function ($condition, $message) { if (!$condition) throw new RuntimeException($message); };
$request = function ($path, $data = null, $expected = 200) use ($jar, $assert) {
    $curl = curl_init('http://web'.$path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_TIMEOUT => 90]);
    if ($data !== null) curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($data)]);
    $body = curl_exec($curl); $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE); $mime = curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    echo json_encode(['path' => $path, 'status' => $status, 'mime' => $mime, 'bytes' => strlen($body ?: ''), 'ttfb_ms' => round(curl_getinfo($curl, CURLINFO_STARTTRANSFER_TIME) * 1000)]).PHP_EOL;
    curl_close($curl); $assert($body !== false && $status === $expected, 'HTTP gagal: '.$path.' '.$status);
    return $body;
};
try {
    $tag = 'owner_audit_'.bin2hex(random_bytes(4)); $password = bin2hex(random_bytes(20));
    $user = User::forceCreate(['username' => $tag, 'no_hp' => $tag, 'password' => $password, 'level' => 4, 'status_akun' => 'aktif']);
    $html = $request('/login'); preg_match('/name="_token" value="([^"]+)"/', $html, $match); $assert(isset($match[1]), 'CSRF login tidak ditemukan');
    $request('/login', ['_token' => html_entity_decode($match[1]), 'username' => $tag, 'password' => $password], 302);
    foreach (['daily', 'weekly', 'monthly', 'yearly'] as $group) {
        $html = $request('/dashboard/pemilik?group='.$group);
        $assert(str_contains($html, 'Dashboard Pemilik') && str_contains($html, 'owner-chart'), 'Dashboard/grafik tidak ditemukan');
        $assert(str_contains($html, 'data-chart-json') && str_contains($html, 'data-chart-canvas'), 'Data grafik interaktif tidak ditemukan');
        if ($group === 'daily') {
            preg_match('#/build/assets/owner-reports-[A-Za-z0-9_-]+\.js#', $html, $asset);
            $assert(isset($asset[0]), 'Aset grafik owner tidak ditemukan');
            $request($asset[0]);
        }
    }
    foreach (($argv[2] ?? '') === '--charts-only' ? [] : App\Services\OwnerReportService::TITLES as $type => $title) {
        $html = $request('/dashboard/pemilik/laporan/'.$type);
        $assert(str_contains($html, $title), 'Judul laporan salah');
        $html = $request('/dashboard/pemilik/laporan/'.$type.'/print');
        $assert(str_contains($html, $title) && str_contains($html, 'logo-servisa.png'), 'Print tidak lengkap');
        foreach (['xlsx', 'docx'] as $format) {
            $body = $request('/dashboard/pemilik/laporan/'.$type.'/'.$format);
            $path = tempnam(sys_get_temp_dir(), 'servisa-owner-check-');
            try {
                file_put_contents($path, $body); $zip = new ZipArchive;
                $assert($zip->open($path) === true, 'Export bukan ZIP OOXML valid');
                $xml = $zip->getFromName($format === 'xlsx' ? 'xl/workbook.xml' : 'word/document.xml');
                $assert($xml !== false, 'Bagian OOXML tidak ditemukan');
                $doc = new DOMDocument; $assert($doc->loadXML($xml), 'XML export tidak valid');
                $zip->close();
            } finally { if (is_file($path)) unlink($path); }
        }
    }
    echo json_encode(['result' => 'PASS', 'real_gateway_requests' => 0, 'business_fixtures' => 0]).PHP_EOL;
} finally {
    if ($user) {
        DB::table('sessions')->where('user_id', $user->id_user)->delete();
        User::where('id_user', $user->id_user)->where('username', $tag)->delete();
    }
    if (is_file($jar)) unlink($jar);
    $after = $snapshot();
    echo json_encode(['counts_before' => array_map(fn ($r) => $r['count'], $before), 'counts_after' => array_map(fn ($r) => $r['count'], $after), 'fixtures_removed' => $before === $after, 'business_rows_unchanged' => $before === $after]).PHP_EOL;
    $assert($before === $after, 'Baseline database berubah');
}
