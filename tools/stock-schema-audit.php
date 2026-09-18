<?php
// CLI read-only migration/schema evidence. No customer data or credentials.
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$columns=Illuminate\Support\Facades\Schema::getColumns('detail_servis');
echo json_encode(['migration_applied'=>Illuminate\Support\Facades\DB::table('migrations')->where('migration','2026_09_15_000001_add_stock_tracking_to_detail_servis')->exists(),
    'stock_columns'=>array_values(array_filter($columns,fn($column)=>in_array($column['name'],['stok_dikurangi','nama_sparepart_snapshot'])))],JSON_PRETTY_PRINT).PHP_EOL;
