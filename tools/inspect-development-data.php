<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
foreach (['users', 'kendaraan', 'layanan', 'sparepart', 'servis', 'detail_servis', 'pembayaran', 'penugasan_mekanik', 'riwayat_status'] as $table) {
    echo $table.': '.DB::table($table)->count().PHP_EOL;
    $rows = DB::table($table);
    if ($table === 'users') {
        $rows->select('id_user', 'username', 'no_hp', 'level', 'status_akun');
    }
    echo json_encode($rows->get(), JSON_PRETTY_PRINT).PHP_EOL;
    echo json_encode(DB::select('SHOW COLUMNS FROM '.$table)).PHP_EOL;
}
