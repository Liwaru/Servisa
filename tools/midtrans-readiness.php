<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo json_encode(['sandbox_only'=>!config('midtrans.is_production'), 'server_key_configured'=>filled(config('midtrans.server_key')), 'client_key_configured'=>filled(config('midtrans.client_key')), 'ready'=>app(App\Services\MidtransGateway::class)->ready()]).PHP_EOL;
