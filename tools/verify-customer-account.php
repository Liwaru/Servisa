<?php
// Opt-in HTTP integration audit. Deletes only its tagged fixtures in finally.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--run') exit("Usage: php tools/verify-customer-account.php --run\n");
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{User, Servis, Notifikasi};
use Illuminate\Support\Facades\DB;
$tag = 'cust_audit_'.bin2hex(random_bytes(4));
$ids = []; $orderIds = []; $vehicleId = null; $jars = [];
$assert = function ($ok, $message) { if (!$ok) throw new RuntimeException($message); };
$request = function ($path, $jar, $data = null, $expected = 200) use ($assert) {
    $curl = curl_init('http://web'.$path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_COOKIEFILE=>$jar, CURLOPT_COOKIEJAR=>$jar, CURLOPT_TIMEOUT=>90, CURLOPT_HTTPHEADER=>['Accept: application/json']]);
    if ($data !== null) curl_setopt_array($curl, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($data)]);
    $body = curl_exec($curl); $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    echo json_encode(['path'=>$path,'status'=>$status,'ttfb_ms'=>round(curl_getinfo($curl,CURLINFO_STARTTRANSFER_TIME)*1000)]).PHP_EOL;
    curl_close($curl); $assert($body !== false && $status === $expected, 'HTTP assertion failed: '.$path.' '.$status);
    if ($expected === 200) $assert(!str_contains($body, 'sedang disiapkan') && !str_contains($body, 'belum memproses'), 'Placeholder found');
    return $body;
};
$token = function ($html) use ($assert) { preg_match('/name="_token" value="([^"]+)"/', $html, $m); $assert(isset($m[1]), 'Missing CSRF'); return html_entity_decode($m[1]); };
$tables = ['users','kendaraan','layanan','sparepart','servis','detail_servis','pembayaran','penugasan_mekanik','riwayat_status','notifikasi','midtrans_payment_attempts'];
$before = []; foreach ($tables as $table) $before[$table] = DB::table($table)->count();
try {
    $password = bin2hex(random_bytes(16));
    foreach (['owner','other','admin'] as $role) {
        $user = User::forceCreate(['username'=>$tag.'_'.$role, 'no_hp'=>$tag.$role, 'password'=>password_hash($password,PASSWORD_BCRYPT), 'level'=>$role === 'admin' ? 3 : 1, 'status_akun'=>'aktif']);
        $ids[]=$user->id_user; ${$role}=$user;
    }
    $vehicleId = DB::table('kendaraan')->insertGetId(['id_pelanggan'=>$owner->id_user,'jenis_kendaraan'=>'mobil','merk'=>'Toyota','model'=>'Temporary HTTP Audit','no_polisi'=>'BP'.substr($tag,-8)], 'id_kendaraan');
    foreach (['selesai_servis','selesai','menunggu'] as $index=>$status) {
        $order = Servis::forceCreate(['kode_servis'=>$tag.'_'.$index,'id_pelanggan'=>$owner->id_user,'id_kendaraan'=>$vehicleId,'jenis_servis'=>'bengkel','keluhan'=>'Temporary audit','total_biaya'=>500000,'status_servis'=>$status,'status_pembayaran'=>'belum_dibayar','tanggal_selesai'=>$status === 'selesai' ? now() : null]);
        $orderIds[]=$order->id_servis;
        $order->detailServis()->make()->forceFill(['keterangan'=>'Temporary audit service','jumlah'=>1,'harga_satuan'=>500000,'subtotal'=>500000])->save();
        $order->riwayatStatus()->make()->forceFill(['status'=>$status,'waktu'=>now()])->save();
    }
    // Normal GET /login + CSRF POST with known temporary credentials.
    $jar = tempnam(sys_get_temp_dir(), 'servisa-customer-'); $jars[]=$jar;
    $csrf = $token($request('/login', $jar));
    $request('/login', $jar, ['_token'=>$csrf,'username'=>$owner->username,'password'=>$password], 302);
    foreach (['','/pembayaran','/riwayat','/notifikasi','/profil','/pesanan'] as $suffix) {
        $html = $request('/dashboard/pelanggan'.$suffix, $jar);
        $assert(str_contains($html, e($owner->username)), 'Authenticated user missing');
        $csrf = $token($html);
    }
    $base = '/dashboard/pelanggan/pembayaran/';
    $html = $request($base.$orderIds[0], $jar); $csrf=$token($html);
    $request($base.$orderIds[2], $jar, ['_token'=>$csrf,'channel'=>'qris','confirmation'=>1], 422);
    // Electronic success must come from real Midtrans; this live audit never fakes it.
    $request($base.$orderIds[0], $jar, ['_token'=>$csrf,'channel'=>'qris','confirmation'=>1], 422);
    $request($base.$orderIds[0].'/invoice', $jar, null, 404);
    if (!app(App\Services\MidtransGateway::class)->ready()) {
        $failure = $request($base.$orderIds[0].'/snap', $jar, ['_token'=>$csrf], 503);
        $assert(str_contains(strtolower($failure), 'konfigurasi'), 'Missing configuration failure message');
    }
    $request($base.$orderIds[1],$jar,['_token'=>$csrf,'channel'=>'cash','confirmation'=>1],302);
    $assert(Servis::find($orderIds[1])->status_pembayaran==='belum_dibayar','Cash incorrectly paid');
    $item=Notifikasi::where('id_user',$owner->id_user)->firstOrFail();
    $request('/dashboard/pelanggan/notifikasi/'.$item->id_notifikasi.'/open',$jar,['_token'=>$csrf],302);
    $assert($item->fresh()->dibaca_at!==null,'Mark read failed');
    $request('/dashboard/pelanggan/notifikasi/read-all',$jar,['_token'=>$csrf],302);
    $assert(Notifikasi::where('id_user',$owner->id_user)->whereNull('dibaca_at')->count()===0,'Unread remains');
    $jar2=tempnam(sys_get_temp_dir(),'servisa-customer-');$jars[]=$jar2;
    $csrf2=$token($request('/login',$jar2));
    $request('/login',$jar2,['_token'=>$csrf2,'username'=>$other->username,'password'=>$password],302);
    $html=$request('/dashboard/pelanggan/pembayaran',$jar2);$csrf2=$token($html);
    $assert(!str_contains($html,$tag.'_0'), 'Foreign order leaked');
    $request($base.$orderIds[0],$jar2,null,404);
    $request($base.$orderIds[0].'/invoice',$jar2,null,404);
    $request('/dashboard/pelanggan/notifikasi/'.$item->id_notifikasi.'/open',$jar2,['_token'=>$csrf2],404);
    $adminJar=tempnam(sys_get_temp_dir(),'servisa-admin-payment-');$jars[]=$adminJar;
    $adminCsrf=$token($request('/login',$adminJar));
    $request('/login',$adminJar,['_token'=>$adminCsrf,'username'=>$admin->username,'password'=>$password],302);
    $request('/dashboard/admin/pesanan/'.$orderIds[1],$adminJar);
    echo json_encode(['result'=>'PASS','fixture_users'=>3,'fixture_orders'=>3,'fixture_payments'=>1,'fixture_notifications'=>Notifikasi::whereIn('id_user',$ids)->count()]).PHP_EOL;
} finally {
    DB::transaction(function () use ($orderIds,$ids,$vehicleId,$tag) {
        $owned=Servis::whereIn('id_servis',$orderIds)->where('kode_servis','like',$tag.'%')->pluck('id_servis');
        foreach(['pembayaran','penugasan_mekanik','riwayat_status','detail_servis'] as $table) DB::table($table)->whereIn('id_servis',$owned)->delete();
        Servis::whereIn('id_servis',$owned)->delete();
        if($vehicleId) DB::table('kendaraan')->where('id_kendaraan',$vehicleId)->where('id_pelanggan',$ids[0])->delete();
        DB::table('sessions')->whereIn('user_id',$ids)->delete();
        User::whereIn('id_user',$ids)->where('username','like',$tag.'%')->delete();
    });
    foreach($jars as $jar) if(is_file($jar)) unlink($jar);
    $after=[];foreach($tables as $table)$after[$table]=DB::table($table)->count();
    echo json_encode(['counts_before'=>$before,'counts_after'=>$after,'fixtures_removed'=>$before===$after]).PHP_EOL;
    $assert($before===$after,'Fixture cleanup count mismatch');
}
