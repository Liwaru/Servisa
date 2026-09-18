<?php
// CLI-only read verification. Uses a temporary session; never updates profile/location data.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$user = App\Models\User::where('level', 1)->where('status_akun', 'aktif')->orderBy('id_user')->firstOrFail();
$before = $user->getAttributes();
$session = $app->make('session')->driver();
$session->start();
Illuminate\Support\Facades\Auth::login($user);
$session->save();
$name = config('session.cookie');
$prefix = Illuminate\Cookie\CookieValuePrefix::create($name, $app['encrypter']->getKey());
$cookie = $name.'='.rawurlencode($app['encrypter']->encrypt($prefix.$session->getId(), false));
try {
    $curl = curl_init('http://web/dashboard/pelanggan/profil');
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_COOKIE => $cookie]);
    $html = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    echo json_encode(['path' => '/dashboard/pelanggan/profil', 'status' => $status,
        'ttfb_ms' => round(curl_getinfo($curl, CURLINFO_STARTTRANSFER_TIME) * 1000, 2),
        'total_ms' => round(curl_getinfo($curl, CURLINFO_TOTAL_TIME) * 1000, 2)]).PHP_EOL;
    if ($html === false || $status !== 200) throw new RuntimeException('Profile HTTP request failed: '.curl_error($curl));
    curl_close($curl);
    foreach (['Profil Saya', 'Informasi Pribadi', 'Informasi Akun', 'Bergabung Sejak', 'Edit Profil', 'Ganti Foto', 'Simpan Perubahan', 'Lokasi Utama', 'customer-profile.css', 'customer-profile.js'] as $text) {
        if (!str_contains($html, $text)) throw new RuntimeException('Required profile UI missing: '.$text);
    }
    foreach (['nama_lengkap', 'username', 'no_hp', 'email', 'alamat'] as $field) {
        if (filled($user->{$field}) && !str_contains($html, e($user->{$field}))) throw new RuntimeException('DB profile field missing: '.$field);
    }
    if (str_contains($html, 'Form pengubahan profil belum tersedia.') || str_contains($html, 'Kembali ke Beranda')) throw new RuntimeException('Old profile UI still present');
    $hasLocation = $user->latitude !== null && $user->longitude !== null && filled($user->alamat);
    if (!str_contains($html, $hasLocation ? 'Ubah Lokasi' : 'Atur Lokasi')) throw new RuntimeException('Location state mismatch');
    echo json_encode(['real_user_fields_match' => true, 'saved_location' => $hasLocation, 'photo_available' => (bool) $user->profile_photo_url,
        'old_placeholder_absent' => true, 'profile_unchanged' => $before === $user->fresh()->getAttributes()]).PHP_EOL;
    if ($before !== $user->fresh()->getAttributes()) throw new RuntimeException('Unexpected profile mutation');
    $manifest = json_decode(file_get_contents(__DIR__.'/../public/build/manifest.json'), true);
    foreach (['/css/customer-profile.css', '/js/customer-profile.js', '/build/'.$manifest['resources/js/location-map.js']['file']] as $path) {
        $curl = curl_init('http://web'.$path);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
        curl_exec($curl);
        $assetStatus = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        echo json_encode(['asset' => $path, 'status' => $assetStatus]).PHP_EOL;
        curl_close($curl);
        if ($assetStatus !== 200) throw new RuntimeException('Profile asset request failed');
    }
} finally {
    $session->getHandler()->destroy($session->getId());
    echo json_encode(['temporary_session_removed' => true]).PHP_EOL;
}
