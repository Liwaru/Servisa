<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$counts = [];
foreach (['users','kendaraan','layanan','sparepart','servis','detail_servis','penugasan_mekanik','riwayat_status','pembayaran','notifikasi'] as $table) {
    $counts[$table] = Illuminate\Support\Facades\Schema::hasTable($table) ? Illuminate\Support\Facades\DB::table($table)->count() : null;
}
echo json_encode($counts).PHP_EOL;
