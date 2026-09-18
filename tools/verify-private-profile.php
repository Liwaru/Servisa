<?php
// Opt-in HTTP regression for private photo uploads; only its own fixtures are removed.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--run') exit("Usage: php tools/verify-private-profile.php --run\n");
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User;
use Illuminate\Support\Facades\{Auth, DB, Storage};
$user = null; $session = null; $tag = 'photo_audit_'.bin2hex(random_bytes(5));
$upload = tempnam(sys_get_temp_dir(), 'servisa-photo-');
$createdDirectories = [];
$assert = function ($ok, $message) { if (!$ok) throw new RuntimeException($message); };
$request = function ($path, $cookie = '', $fields = null, $expected = 200) use ($assert) {
    $curl = curl_init('http://web'.$path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>90, CURLOPT_COOKIE=>$cookie, CURLOPT_HTTPHEADER=>['Accept: application/json']]);
    if ($fields !== null) curl_setopt_array($curl, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>$fields]);
    $body = curl_exec($curl); $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE); curl_close($curl);
    echo json_encode(['path'=>$path, 'status'=>$status]).PHP_EOL;
    $assert($body !== false && $status === $expected, 'Unexpected photo HTTP response');
};
try {
    $user = User::forceCreate(['username'=>$tag, 'no_hp'=>$tag, 'password'=>bin2hex(random_bytes(20)), 'level'=>1, 'status_akun'=>'aktif']);
    $session = $app->make('session')->driver(); $session->start(); Auth::login($user); $session->regenerateToken(); $session->save();
    $name = config('session.cookie');
    $prefix = Illuminate\Cookie\CookieValuePrefix::create($name, $app['encrypter']->getKey());
    $cookie = $name.'='.rawurlencode($app['encrypter']->encrypt($prefix.$session->getId(), false));
    file_put_contents($upload, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
    $request('/dashboard/pelanggan/profil', $cookie, ['_token'=>$session->token(), '_method'=>'PATCH', 'nama_lengkap'=>'Photo Audit', 'no_hp'=>$tag, 'foto_profil'=>new CURLFile($upload, 'image/png', 'avatar.png')], 302);
    $path = $user->fresh()->foto_profil;
    $assert($path && Storage::disk('local')->exists($path), 'Photo missing from private disk');
    $assert(!Storage::disk('public')->exists($path), 'Photo leaked to public disk');
    $request('/dashboard/pelanggan/profil/foto', $cookie);
    $request('/dashboard/pelanggan/profil/foto', '', null, 401);
    $request('/storage/'.$path, '', null, 404);
    // An actual file at the legacy public URL must still be denied by Nginx.
    $legacy = public_path('storage/profile-photos/'.$tag.'/legacy.png');
    foreach ([public_path('storage'), public_path('storage/profile-photos'), dirname($legacy)] as $directory) {
        if (!is_dir($directory)) { mkdir($directory, 0775); $createdDirectories[] = $directory; }
    }
    copy($upload, $legacy);
    $request('/storage/profile-photos/'.$tag.'/legacy.png', '', null, 404);
    echo json_encode(['result'=>'PASS','private_upload'=>true,'owner_read'=>true,'anonymous_read_blocked'=>true,'legacy_static_file_blocked'=>true]).PHP_EOL;
} finally {
    if (isset($legacy) && is_file($legacy)) unlink($legacy);
    foreach (array_reverse($createdDirectories) as $directory) rmdir($directory);
    if ($user) {
        $path = $user->fresh()?->foto_profil;
        if ($path && str_starts_with($path, 'profile-photos/'.$user->id_user.'/')) Storage::disk('local')->delete($path);
        $directory = Storage::disk('local')->path('profile-photos/'.$user->id_user);
        if (is_dir($directory)) rmdir($directory);
        DB::table('sessions')->where('user_id', $user->id_user)->delete();
        $user->delete();
    }
    if ($session) $session->getHandler()->destroy($session->getId());
    if (is_file($upload)) unlink($upload);
    echo json_encode(['fixtures_removed'=>true]).PHP_EOL;
}
