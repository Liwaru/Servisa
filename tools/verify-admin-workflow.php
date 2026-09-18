<?php
// Explicit CLI-only live HTTP audit. Creates identifiable temporary fixtures, then
// removes ONLY those rows in finally. Never reseeds or truncates existing data.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--run') { exit("CLI usage: php tools/verify-admin-workflow.php --run\n"); }
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User;
use App\Models\Servis;
use App\Models\PenugasanMekanik;
use App\Services\AdminServiceManagementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

$tag = 'adm_audit_'.bin2hex(random_bytes(5));
$userIds = []; $orderIds = []; $vehicleId = null; $serviceId = null; $sessions = [];
$assert = function (bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); };
$credentials = function (User $user) use ($app, &$sessions): array {
    Auth::forgetGuards();
    $session = $app->make('session')->driver();
    $session->invalidate(); $session->start(); Auth::login($user); $session->regenerateToken(); $session->save();
    $sessions[] = $session->getId();
    $name = config('session.cookie');
    $prefix = Illuminate\Cookie\CookieValuePrefix::create($name, $app['encrypter']->getKey());
    return ['cookie'=>$name.'='.rawurlencode($app['encrypter']->encrypt($prefix.$session->getId(), false)), 'token'=>$session->token()];
};
$handle = function (string $path, array $auth, ?array $data = null) {
    $curl = curl_init('http://web'.$path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>60,CURLOPT_COOKIE=>$auth['cookie'],CURLOPT_HTTPHEADER=>['Accept: application/json','X-CSRF-TOKEN: '.$auth['token']]]);
    if ($data !== null) curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($data)]);
    return $curl;
};
$request = function (string $label, string $path, array $auth, ?array $data, int $expected) use ($handle,$assert): string {
    $curl=$handle($path,$auth,$data);$body=curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
    echo json_encode(['check'=>$label,'status'=>$status,'ttfb_ms'=>round(curl_getinfo($curl,CURLINFO_STARTTRANSFER_TIME)*1000,2)]).PHP_EOL;
    $error=curl_error($curl);curl_close($curl);
    $assert($body !== false && $status === $expected, $label.' failed ('.$status.'): '.$error);
    return $body;
};
$race = function (string $label, array $paths, array $auth, int $mechanicId) use ($handle,$assert): void {
    $multi=curl_multi_init();$handles=[];
    foreach($paths as $path) {$curl=$handle($path,$auth,['id_mekanik'=>$mechanicId]);curl_multi_add_handle($multi,$curl);$handles[]=$curl;}
    do {curl_multi_exec($multi,$running);if($running) curl_multi_select($multi,1);} while($running);
    $statuses=[];
    foreach($handles as $curl) {$statuses[]=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_multi_remove_handle($multi,$curl);curl_close($curl);}
    curl_multi_close($multi);sort($statuses);
    echo json_encode(['check'=>$label,'statuses'=>$statuses]).PHP_EOL;
    $assert($statuses === [302,422],$label.' expected one assignment and one rejection');
};
try {
    DB::transaction(function () use ($tag,&$userIds,&$orderIds,&$vehicleId,&$serviceId,&$admin,&$customer,&$mechanic,&$orders) {
        foreach(['admin'=>3,'customer'=>1,'mechanic'=>2] as $role=>$level) {
            $user=new User;$user->forceFill(['username'=>$tag.'_'.$role,'nama_lengkap'=>'Fixture '.$role.' '.$tag,'no_hp'=>'089'.substr(hash('sha256',$tag.$role),0,9),'level'=>$level,'status_akun'=>'aktif','password'=>password_hash(bin2hex(random_bytes(20)),PASSWORD_BCRYPT,['cost'=>4])])->save();
            $userIds[]=$user->id_user;${$role}=$user;
        }
        $vehicleId=DB::table('kendaraan')->insertGetId(['id_pelanggan'=>$customer->id_user,'jenis_kendaraan'=>'mobil','merk'=>'Toyota','model'=>'Audit','no_polisi'=>'BP'.substr($tag,-10),'created_at'=>now(),'updated_at'=>now()],'id_kendaraan');
        $serviceId=DB::table('layanan')->insertGetId(['nama_layanan'=>$tag,'kategori'=>'servis','jenis_kendaraan'=>'mobil','harga'=>150000,'status'=>'aktif','created_at'=>now(),'updated_at'=>now()],'id_layanan');
        $orders=[];
        for($i=0;$i<5;$i++) {
            $order=new Servis;$order->forceFill(['kode_servis'=>$tag.'_'.$i,'id_pelanggan'=>$customer->id_user,'id_kendaraan'=>$vehicleId,'jenis_servis'=>'panggilan','keluhan'=>'Audit workflow sementara','tanggal_servis'=>now()->addDay(),'alamat_lokasi'=>'Lokasi fixture Batam ? gerbang audit','latitude'=>config('servisa.workshop.latitude'),'longitude'=>config('servisa.workshop.longitude'),'jarak_km'=>0,'biaya_panggilan'=>20000,'total_biaya'=>170000,'status_servis'=>'menunggu','status_pembayaran'=>'belum_dibayar'])->save();
            $orderIds[]=$order->id_servis;$orders[]=$order;
            $order->detailServis()->make()->forceFill(['id_layanan'=>$serviceId,'jumlah'=>1,'harga_satuan'=>150000,'subtotal'=>150000])->save();
            $order->riwayatStatus()->make()->forceFill(['id_user'=>$customer->id_user,'status'=>'menunggu','catatan'=>'Booking fixture sementara.','waktu'=>now()])->save();
        }
    });
    $adminAuth=$credentials($admin);
    $base='/dashboard/admin/pesanan/';
    $request('admin list','/dashboard/admin',$adminAuth,null,200);
    $html=$request('admin detail',$base.$orders[0]->id_servis,$adminAuth,null,200);
    $assert(str_contains($html,'data-location-readonly'),'Readonly map missing');
    $request('approve',$base.$orders[0]->id_servis.'/approve',$adminAuth,['id_admin'=>$customer->id_user],302);
    $customerAuth=$credentials($customer);
    $html=$request('customer approved','/dashboard',$customerAuth,null,200);
    $assert(str_contains($html,'Pesanan diterima oleh admin.'),'Customer approval notification missing');
    // Creating another audit login invalidates only the last CLI session, so keep
    // each role's HTTP checks together and renew admin credentials when needed.
    $request('customer forbidden',$base.$orders[1]->id_servis.'/approve',$customerAuth,[],403);
    $adminAuth=$credentials($admin);
    $race('duplicate assignment race',array_fill(0,2,$base.$orders[0]->id_servis.'/assign'),$adminAuth,$mechanic->id_user);
    $assert(PenugasanMekanik::where('id_servis',$orders[0]->id_servis)->count()===1,'Duplicate assignment row');
    $assignment=PenugasanMekanik::where('id_servis',$orders[0]->id_servis)->first();
    $assert($assignment->id_admin===$admin->id_user && $assignment->id_mekanik===$mechanic->id_user,'Assignment actor mismatch');
    $assert($orders[0]->riwayatStatus()->where('status','mekanik_ditugaskan')->count()===1,'Duplicate/missing assignment timeline');
    $request('assigned detail',$base.$orders[0]->id_servis,$adminAuth,null,200);
    $request('reject',$base.$orders[1]->id_servis.'/reject',$adminAuth,['alasan'=>'Jadwal fixture tidak tersedia.'],302);
    $assert($orders[1]->fresh()->status_servis==='dibatalkan','Reject failed');
    $service=app(AdminServiceManagementService::class);
    foreach([2,3,4] as $i) $service->approve($admin,$orders[$i]->id_servis);
    $service->assign($admin,$orders[2]->id_servis,$mechanic->id_user);
    $race('last capacity slot race',[$base.$orders[3]->id_servis.'/assign',$base.$orders[4]->id_servis.'/assign'],$adminAuth,$mechanic->id_user);
    $assert(PenugasanMekanik::where('id_mekanik',$mechanic->id_user)->active()->count()===3,'Mechanic capacity exceeded');
    $customerAuth=$credentials($customer);
    $html=$request('customer assigned detail','/dashboard/pelanggan/pesanan/'.$orders[0]->id_servis,$customerAuth,null,200);
    $assert(str_contains($html,$mechanic->display_name) && str_contains($html,'Mekanik Ditugaskan'),'Customer mechanic reflection missing');
    $html=$request('customer dashboard notification','/dashboard',$customerAuth,null,200);
    $assert(str_contains($html,'ditugaskan.'),'Customer assignment notification missing');
    $mechanicAuth=$credentials($mechanic);
    $request('mechanic forbidden',$base.$orders[4]->id_servis.'/assign',$mechanicAuth,['id_mekanik'=>$mechanic->id_user],403);
    $assert(DB::table('pembayaran')->whereIn('id_servis',$orderIds)->count()===0,'Payment must not be fabricated');
    $assert(Servis::whereIn('id_servis',$orderIds)->where('status_pembayaran','!=','belum_dibayar')->count()===0,'Payment state changed');
    echo json_encode(['fixture_orders'=>count($orderIds),'assignment_rows'=>PenugasanMekanik::whereIn('id_servis',$orderIds)->count(),'timeline_rows'=>DB::table('riwayat_status')->whereIn('id_servis',$orderIds)->count(),'payment_rows'=>0,'result'=>'PASS']).PHP_EOL;
} finally {
    DB::transaction(function () use ($tag,$orderIds,$userIds,$vehicleId,$serviceId,$sessions) {
        $ownedOrders=Servis::whereIn('id_servis',$orderIds)->where('kode_servis','like',$tag.'%')->pluck('id_servis');
        foreach(['pembayaran','penugasan_mekanik','riwayat_status','detail_servis'] as $table) DB::table($table)->whereIn('id_servis',$ownedOrders)->delete();
        Servis::whereIn('id_servis',$ownedOrders)->delete();
        if($vehicleId) DB::table('kendaraan')->where('id_kendaraan',$vehicleId)->whereIn('id_pelanggan',$userIds)->delete();
        if($serviceId) DB::table('layanan')->where('id_layanan',$serviceId)->where('nama_layanan',$tag)->delete();
        DB::table('sessions')->whereIn('id',$sessions)->orWhereIn('user_id',$userIds)->delete();
        User::whereIn('id_user',$userIds)->where('username','like',$tag.'%')->delete();
    });
    $remaining=Servis::whereIn('id_servis',$orderIds)->count()+User::whereIn('id_user',$userIds)->count()+PenugasanMekanik::whereIn('id_servis',$orderIds)->count();
    echo json_encode(['fixture_cleanup_remaining'=>$remaining]).PHP_EOL;
    $assert($remaining===0,'Fixture cleanup incomplete');
}
