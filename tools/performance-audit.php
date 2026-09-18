<?php
// CLI-only diagnostics. Never expose credentials, SQL, cookies, or personal data.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$start = hrtime(true);
require __DIR__.'/../vendor/autoload.php';
$autoload = hrtime(true);
$app = require __DIR__.'/../bootstrap/app.php';
$request = Illuminate\Http\Request::create('http://localhost/dashboard');
$app->instance('request', $request);
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();
$boot = hrtime(true);
$queries = [];
Illuminate\Support\Facades\DB::listen(function ($query) use (&$queries) { $queries[] = $query->time; });
$connectionStart = hrtime(true);
Illuminate\Support\Facades\DB::connection()->getPdo();
$connectionMs = (hrtime(true) - $connectionStart) / 1e6;
$user = App\Models\User::where('level', 1)->where('status_akun', 'aktif')->first();
if (!$user) { fwrite(STDERR, "An active customer is required for authenticated measurements.\n"); exit(1); }
if (($argv[1] ?? '') === 'http') {
    $baseUrl = $argv[2] ?? 'http://web';
    if (!in_array($baseUrl, ['http://web', 'http://web:81'], true)) {
        throw new InvalidArgumentException('Use the local web service only.');
    }
    $session = $app->make('session')->driver();
    $session->start();
    Illuminate\Support\Facades\Auth::login($user);
    $session->save();
    $name = config('session.cookie');
    $prefix = Illuminate\Cookie\CookieValuePrefix::create($name, $app['encrypter']->getKey());
    $cookie = $name.'='.rawurlencode($app['encrypter']->encrypt($prefix.$session->getId(), false));
    try {
        foreach (['/', '/login', '/register', '/dashboard', '/dashboard/pelanggan', '/dashboard/pesan-servis', '/dashboard/pesanan', '/dashboard/pelanggan/pesan-servis', '/dashboard/pelanggan/pesanan'] as $path) {
            for ($i = 0; $i < 3; $i++) {
                $curl = curl_init($baseUrl.$path);
                curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
                    CURLOPT_COOKIE => str_starts_with($path, '/dashboard') ? $cookie : '']);
                if (curl_exec($curl) === false) {
                    throw new RuntimeException('HTTP measurement failed: '.curl_error($curl));
                }
                echo json_encode(['path' => $path, 'sample' => $i + 1, 'status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
                    'ttfb_ms' => round(curl_getinfo($curl, CURLINFO_STARTTRANSFER_TIME) * 1000, 2),
                    'total_ms' => round(curl_getinfo($curl, CURLINFO_TOTAL_TIME) * 1000, 2)]).PHP_EOL;
                curl_close($curl);
            }
        }
    } finally { $session->getHandler()->destroy($session->getId()); }
    exit;
}
$request->setUserResolver(fn () => $user);
Illuminate\Support\Facades\Auth::setUser($user);
$sessionStart = hrtime(true);
$session = $app->make('session')->driver();
$session->start();
$session->save();
$session->getHandler()->destroy($session->getId());
$sessionMs = (hrtime(true) - $sessionStart) / 1e6;
if (($argv[1] ?? '') === 'route') {
    $path = $argv[2] ?? '/dashboard';
    $queries = [];
    if (!str_starts_with($path, '/dashboard')) {
        Illuminate\Support\Facades\Auth::forgetGuards();
    }
    $request = Illuminate\Http\Request::create('http://localhost'.$path);
    $requestStart = hrtime(true);
    $response = $kernel->handle($request);
    $elapsed = (hrtime(true) - $requestStart) / 1e6;
    echo json_encode(['path' => $path, 'status' => $response->getStatusCode(),
        'autoload_ms' => round(($autoload-$start)/1e6,2), 'bootstrap_ms' => round(($boot-$autoload)/1e6,2),
        'kernel_ms' => round($elapsed,2), 'query_count' => count($queries), 'db_query_ms' => round(array_sum($queries),2)]).PHP_EOL;
    $kernel->terminate($request, $response);
    $session->getHandler()->destroy($session->getId());
    exit;
}
$controllerStart = hrtime(true);
$view = $app->make(App\Http\Controllers\CustomerDashboardController::class)->index($request, new App\Services\CustomerDashboardData());
$controllerEnd = hrtime(true);
$view->render();
$renderEnd = hrtime(true);
echo json_encode(['autoload_ms' => round(($autoload-$start)/1e6,2), 'bootstrap_ms' => round(($boot-$autoload)/1e6,2),
    'db_connect_ms' => round($connectionMs,2), 'query_count' => count($queries), 'db_query_ms' => round(array_sum($queries),2),
    'session_cycle_ms' => round($sessionMs,2), 'controller_ms' => round(($controllerEnd-$controllerStart)/1e6,2), 'blade_ms' => round(($renderEnd-$controllerEnd)/1e6,2),
    'total_cli_ms' => round(($renderEnd-$start)/1e6,2), 'debug' => config('app.debug'),
    'session_driver' => config('session.driver'), 'opcache_cli' => ini_get('opcache.enable_cli')], JSON_PRETTY_PRINT).PHP_EOL;
