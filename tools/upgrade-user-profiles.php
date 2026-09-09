<?php

use App\Http\Controllers\CustomerDashboardController;
use App\Models\User;
use App\Services\CustomerDashboardData;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Explicit local CLI upgrade + verification. No credential values are printed.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('local')) {
    throw new RuntimeException('Only local development is supported.');
}
$beforeSchema = Schema::getColumnListing('users');
$protectedColumns = ['id_user', 'no_hp', 'username', 'password', 'level', 'status_akun', 'remember_token', 'created_at', 'updated_at'];
$beforeUsers = DB::table('users')->select($protectedColumns)->orderBy('id_user')->get()->toJson();
$before = [];
foreach (['kendaraan', 'layanan', 'sparepart', 'servis', 'detail_servis', 'pembayaran', 'penugasan_mekanik', 'riwayat_status'] as $table) {
    $before[$table] = DB::table($table)->orderByRaw('1')->get()->toJson();
}
if (Artisan::call('migrate', ['--path' => 'database/migrations/2026_09_09_000000_add_profile_fields_to_users_table.php']) !== 0) {
    throw new RuntimeException('Profile migration failed.');
}
echo Artisan::output();
if (Artisan::call('db:seed', ['--class' => 'ServisaUserProfileSeeder']) !== 0) {
    throw new RuntimeException('Profile seed failed.');
}
$first = DB::table('users')->orderBy('id_user')->get()->toJson();
Artisan::call('db:seed', ['--class' => 'ServisaUserProfileSeeder']);
if ($first !== DB::table('users')->orderBy('id_user')->get()->toJson()
    || $beforeUsers !== DB::table('users')->select($protectedColumns)->orderBy('id_user')->get()->toJson()) {
    throw new RuntimeException('User preservation/idempotence failed.');
}
foreach ($before as $table => $snapshot) {
    if ($snapshot !== DB::table($table)->orderByRaw('1')->get()->toJson()) {
        throw new RuntimeException('Business data changed: '.$table);
    }
}
$user = User::where('username', 'pelanggan')->firstOrFail();
$request = Request::create('http://localhost:8000/dashboard/pelanggan/profil');
$request->setUserResolver(fn () => $user);
$app->instance('request', $request);
Auth::setUser($user);
config(['session.driver' => 'array']);
$controller = app(CustomerDashboardController::class);
$data = app(CustomerDashboardData::class);
$profile = $controller->section($request, $data, 'profil')->render();
$dashboard = $controller->index($request, $data)->render();
foreach (['nama_lengkap', 'username', 'no_hp', 'email', 'alamat'] as $field) {
    if (! str_contains($profile, e($user->$field))) {
        throw new RuntimeException('Profile DB/HTML mismatch: '.$field);
    }
}
$greeting = 'Halo, '.$user->display_name.'!';
if (! str_contains($dashboard, e($greeting))) {
    throw new RuntimeException('Greeting mismatch.');
}
echo json_encode([
    'schema_before' => $beforeSchema, 'schema_after' => Schema::getColumnListing('users'),
    'user_count' => User::count(), 'profiles' => User::orderBy('id_user')->get(['id_user', 'username', 'nama_lengkap', 'email', 'alamat', 'foto_profil']),
    'greeting' => $greeting, 'profile_db_matches_html' => true, 'original_user_fields_unchanged' => true,
    'business_tables_unchanged' => true, 'profile_seeder_repeatable' => true,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
