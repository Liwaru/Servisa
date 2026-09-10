<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Read-only verification; never emit credentials or password hashes.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$counts = [];
$fingerprints = [];
foreach (['users', 'kendaraan', 'layanan', 'sparepart', 'servis', 'detail_servis', 'pembayaran', 'penugasan_mekanik', 'riwayat_status'] as $table) {
    $counts[$table] = DB::table($table)->count();
    $query = DB::table($table)->orderByRaw('1');
    if ($table === 'users') {
        $query->select('id_user', 'username', 'no_hp', 'password', 'level', 'status_akun', 'remember_token', 'created_at', 'updated_at');
    }
    $fingerprints[$table] = hash('sha256', $query->get()->toJson());
}
$fields = ['id_user', 'username', 'no_hp', 'level', 'status_akun'];
foreach (['nama_lengkap', 'email', 'alamat', 'foto_profil'] as $field) {
    if (Schema::hasColumn('users', $field)) {
        $fields[] = $field;
    }
}
$profiles = DB::table('users')->orderBy('id_user')->get($fields);
echo json_encode([
    'counts' => $counts, 'protected_fingerprints' => $fingerprints,
    'profile_fingerprint' => hash('sha256', $profiles->toJson()),
    'schema' => DB::select('SHOW COLUMNS FROM users'),
    'indexes' => DB::select('SHOW INDEX FROM users'),
    'profiles' => $profiles,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
