<?php
// Read-only schema audit; no payment payloads, tokens, or credentials are printed.
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach (['pembayaran', 'midtrans_payment_attempts'] as $table) {
    echo json_encode([
        'table' => $table,
        'columns' => Illuminate\Support\Facades\Schema::getColumns($table),
        'indexes' => Illuminate\Support\Facades\Schema::getIndexes($table),
        'foreign_keys' => Illuminate\Support\Facades\Schema::getForeignKeys($table),
    ], JSON_UNESCAPED_SLASHES).PHP_EOL;
}
