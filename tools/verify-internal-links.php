<?php
// Read-only GET crawl, using temporary sessions for existing active role accounts.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--run') exit("Usage: php tools/verify-internal-links.php --run\n");
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Auth;
$checked = 0; $failures = []; $sessions = [];
try {
    foreach ([0=>['/','/login','/register','/lupa-password'],1=>['/dashboard/pelanggan'],2=>['/dashboard/mekanik'],3=>['/dashboard/admin'],4=>['/dashboard/pemilik']] as $role=>$queue) {
        $cookie = ''; $seen = [];
        if ($role) {
            Auth::forgetGuards();
            $user = App\Models\User::where('level',$role)->where('status_akun','aktif')->firstOrFail();
            $session = $app->make('session')->driver(); $session->invalidate(); $session->start(); Auth::login($user); $session->save();
            $sessions[] = $session->getId();
            $name = config('session.cookie'); $prefix = Illuminate\Cookie\CookieValuePrefix::create($name,$app['encrypter']->getKey());
            $cookie = $name.'='.rawurlencode($app['encrypter']->encrypt($prefix.$session->getId(),false));
        }
        while ($queue) {
            $path = array_shift($queue);
            if (isset($seen[$path])) continue;
            if (count($seen) >= 150) throw new RuntimeException('Crawl safety bound reached; do not claim complete');
            $seen[$path] = true;
            $curl = curl_init('http://web'.$path);
            curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>90,CURLOPT_COOKIE=>$cookie]);
            $html = curl_exec($curl); $code = curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            $time = round(curl_getinfo($curl,CURLINFO_STARTTRANSFER_TIME)*1000); curl_close($curl);
            $checked++;
            if ($html === false || !in_array($code,[200,302])) $failures[]=['role'=>$role,'path'=>$path,'status'=>$code];
            echo json_encode(['role'=>$role,'path'=>$path,'status'=>$code,'ttfb_ms'=>$time]).PHP_EOL;
            if ($code !== 200 || !str_contains($html,'<html')) continue;
            $dom = new DOMDocument; @$dom->loadHTML($html);
            foreach ($dom->getElementsByTagName('a') as $link) {
                $href = html_entity_decode($link->getAttribute('href'));
                $parts = parse_url($href);
                if (!$parts || (isset($parts['scheme']) && !in_array($parts['scheme'],['http','https'])) || (isset($parts['host']) && !in_array($parts['host'],['localhost','127.0.0.1','web']))) continue;
                $next = $parts['path'] ?? '';
                if (!$next || !str_starts_with($next,'/') || preg_match('/\.(css|js|png|svg|jpg|ico|woff2?)$/i',$next)) continue;
                $next .= isset($parts['query']) ? '?'.$parts['query'] : '';
                if (!isset($seen[$next])) $queue[] = $next;
            }
        }
    }
    echo json_encode(['internal_page_checks'=>$checked,'failures'=>$failures,'result'=>$failures?'FAIL':'PASS']).PHP_EOL;
} finally {
    foreach ($sessions as $id) $app->make('session')->driver()->getHandler()->destroy($id);
}
if ($failures) exit(1);
