<?php
// Opt-in real nginx/FPM/MySQL audit; only uniquely tagged temporary rows are removed.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--run') exit("Usage: php tools/verify-mechanic-workflow.php --run\n");
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{User, Servis, PenugasanMekanik, Notifikasi};
use App\Services\AdminServiceManagementService;
use Illuminate\Support\Facades\DB;
$tag='mech_audit_'.bin2hex(random_bytes(4));$userIds=[];$orderIds=[];$vehicleId=null;$jars=[];
$tables=['users','kendaraan','layanan','sparepart','servis','detail_servis','pembayaran','penugasan_mekanik','riwayat_status','notifikasi'];
$counts=function()use($tables){$out=[];foreach($tables as $table)$out[$table]=DB::table($table)->count();return $out;};
$before=$counts();
$assert=function($ok,$message){if(!$ok)throw new RuntimeException($message);};
$token=function($html)use($assert){preg_match('/name="_token" value="([^"]+)"/',$html,$m);$assert(isset($m[1]),'CSRF token missing');return html_entity_decode($m[1]);};
$request=function($path,$jar,$data=null,$expected=200)use($assert){
    $c=curl_init('http://web'.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$jar,CURLOPT_COOKIEJAR=>$jar,CURLOPT_TIMEOUT=>90,CURLOPT_HTTPHEADER=>['Accept: application/json']]);
    if($data!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($data)]);
    $body=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);echo json_encode(['path'=>$path,'status'=>$status,'ttfb_ms'=>round(curl_getinfo($c,CURLINFO_STARTTRANSFER_TIME)*1000)]).PHP_EOL;curl_close($c);
    $assert($body!==false && $status===$expected,'HTTP failure '.$path.' '.$status);return $body;
};
$login=function($user,$password)use(&$jars,$request,$token){$jar=tempnam(sys_get_temp_dir(),'servisa-mech-');$jars[]=$jar;$csrf=$token($request('/login',$jar));$request('/login',$jar,['_token'=>$csrf,'username'=>$user->username,'password'=>$password],302);return $jar;};
try {
    $password=bin2hex(random_bytes(18));
    foreach(['admin'=>3,'mechanic'=>2,'other'=>2,'customer'=>1]as$role=>$level){$u=User::forceCreate(['username'=>$tag.'_'.$role,'nama_lengkap'=>'Audit '.$role,'no_hp'=>'089'.substr(hash('sha256',$tag.$role),0,9),'password'=>password_hash($password,PASSWORD_BCRYPT),'level'=>$level,'status_akun'=>'aktif']);$userIds[]=$u->id_user;${$role}=$u;}
    $vehicleId=DB::table('kendaraan')->insertGetId(['id_pelanggan'=>$customer->id_user,'jenis_kendaraan'=>'mobil','merk'=>'Toyota','model'=>'Temporary mechanic audit','no_polisi'=>'BP'.substr($tag,-8)],'id_kendaraan');
    $adminService=app(AdminServiceManagementService::class);$tasks=[];
    foreach(['panggilan','bengkel']as$i=>$kind){
        $o=Servis::forceCreate(['kode_servis'=>$tag.'_'.$i,'id_pelanggan'=>$customer->id_user,'id_kendaraan'=>$vehicleId,'jenis_servis'=>$kind,'keluhan'=>'Keluhan fixture sementara','tanggal_servis'=>now()->addDay(),'alamat_lokasi'=>'Lokasi fixture - gerbang','latitude'=>config('servisa.workshop.latitude'),'longitude'=>config('servisa.workshop.longitude'),'jarak_km'=>0,'biaya_panggilan'=>$kind==='panggilan'?20000:0,'total_biaya'=>$kind==='panggilan'?170000:150000,'status_servis'=>'menunggu','status_pembayaran'=>'belum_dibayar']);$orderIds[]=$o->id_servis;
        $o->detailServis()->make()->forceFill(['keterangan'=>'Layanan fixture audit','jumlah'=>1,'harga_satuan'=>150000,'subtotal'=>150000])->save();
        $adminService->approve($admin,$o->id_servis);$adminService->assign($admin,$o->id_servis,$mechanic->id_user);$tasks[]=PenugasanMekanik::where('id_servis',$o->id_servis)->firstOrFail();
    }
    $jar=$login($mechanic,$password);
    $html=$request('/dashboard/mekanik',$jar);$assert(str_contains($html,$tag.'_0')&&str_contains($html,$tag.'_1'),'Assignments missing on mechanic dashboard');
    $request('/dashboard/mekanik/tugas',$jar);
    $base='/dashboard/mekanik/tugas/';$path=$base.$tasks[0]->id_penugasan;
    $html=$request($path,$jar);$csrf=$token($html);$assert(str_contains($html,'data-location-readonly'),'Readonly map absent');
    $request($path,$jar,['_token'=>$csrf,'_method'=>'PATCH','target'=>'menuju_lokasi'],422);
    $request($path.'/accept',$jar,['_token'=>$csrf],302);
    $request($path.'/accept',$jar,['_token'=>$csrf],422);
    $request($path,$jar,['_token'=>$csrf,'_method'=>'PATCH','target'=>'dalam_perbaikan'],422);
    // Two requests through independent FPM workers exercise real MySQL locking.
    $multi=curl_multi_init();$handles=[];
    for($i=0;$i<2;$i++){$c=curl_init('http://web'.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$jar,CURLOPT_TIMEOUT=>90,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['_token'=>$csrf,'_method'=>'PATCH','target'=>'menuju_lokasi']),CURLOPT_HTTPHEADER=>['Accept: application/json']]);curl_multi_add_handle($multi,$c);$handles[]=$c;}
    do{curl_multi_exec($multi,$running);if($running)curl_multi_select($multi,1);}while($running);
    $statuses=[];foreach($handles as$c){$statuses[]=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_multi_remove_handle($multi,$c);curl_close($c);}curl_multi_close($multi);sort($statuses);
    echo json_encode(['concurrent_transition_statuses'=>$statuses]).PHP_EOL;$assert($statuses===[302,422],'Concurrent transition guard failed');
    $assert(DB::table('riwayat_status')->where('id_servis',$orderIds[0])->where('status','menuju_lokasi')->count()===1,'Duplicate travel event');
    foreach(['tiba_di_lokasi','pemeriksaan']as$target)$request($path,$jar,['_token'=>$csrf,'_method'=>'PATCH','target'=>$target],302);
    $request($path,$jar,['_token'=>$csrf,'_method'=>'PATCH','target'=>'dalam_perbaikan'],422);
    $request($path,$jar,['_token'=>$csrf,'_method'=>'PATCH','target'=>'catatan','expected_status'=>'pemeriksaan','hasil_pemeriksaan'=>'Hasil pemeriksaan fixture HTTP','catatan_mekanik'=>'Catatan tindakan fixture HTTP'],302);
    $request($path,$jar,['_token'=>$csrf,'_method'=>'PATCH','target'=>'dalam_perbaikan'],302);
    $request($path,$jar,['_token'=>$csrf,'_method'=>'PATCH','target'=>'selesai_servis'],302);
    $request($path,$jar,['_token'=>$csrf,'_method'=>'PATCH','target'=>'selesai_servis'],422);
    $o=Servis::findOrFail($orderIds[0]);$assert($o->status_servis==='selesai_servis'&&$o->status_pembayaran==='belum_dibayar','Invalid finish/payment state');
    $assert($tasks[0]->fresh()->status==='selesai'&&$tasks[0]->fresh()->tanggal_selesai!==null,'Assignment completion missing');
    $assert($o->total_biaya==='170000.00'&&DB::table('pembayaran')->whereIn('id_servis',$orderIds)->count()===0,'Prices/payment changed');
    $finished=$request($path,$jar);$assert(!str_contains($finished,'name="target"'),'Finished task remains editable');
    $shop=$base.$tasks[1]->id_penugasan;$request($shop.'/accept',$jar,['_token'=>$csrf],302);
    $request($shop,$jar,['_token'=>$csrf,'_method'=>'PATCH','target'=>'menuju_lokasi'],422);
    $request($shop,$jar,['_token'=>$csrf,'_method'=>'PATCH','target'=>'pemeriksaan'],302);
    $customerJar=$login($customer,$password);
    $html=$request('/dashboard/pelanggan/pesanan/'.$orderIds[0],$customerJar);
    foreach(['Hasil pemeriksaan fixture HTTP','Catatan tindakan fixture HTTP','Servis kendaraan telah selesai.','Bayar Sekarang','Audit mechanic']as$text)$assert(str_contains($html,$text),'Customer reflection missing '.$text);
    $html=$request('/dashboard/pelanggan/notifikasi',$customerJar);$assert(str_contains($html,'Pembayaran tersedia')&&str_contains($html,'Servis kendaraan telah selesai'),'Customer notifications missing');
    $request('/dashboard/pelanggan',$customerJar);
    $otherJar=$login($other,$password);$html=$request('/dashboard/mekanik',$otherJar);$otherCsrf=$token($html);$assert(!str_contains($html,$tag.'_0'),'Another mechanic sees assignment');
    $request($path,$otherJar,null,404);$request($shop.'/accept',$otherJar,['_token'=>$otherCsrf],404);$request($shop,$otherJar,['_token'=>$otherCsrf,'_method'=>'PATCH','target'=>'dalam_perbaikan'],404);
    echo json_encode(['result'=>'PASS','fixture_users'=>4,'fixture_orders'=>2,'fixture_assignments'=>2,'fixture_timelines'=>DB::table('riwayat_status')->whereIn('id_servis',$orderIds)->count(),'fixture_notifications'=>Notifikasi::whereIn('id_user',$userIds)->count(),'fixture_payments'=>0]).PHP_EOL;
}finally{
    DB::transaction(function()use($tag,$orderIds,$userIds,$vehicleId){$owned=Servis::whereIn('id_servis',$orderIds)->where('kode_servis','like',$tag.'%')->pluck('id_servis');foreach(['pembayaran','penugasan_mekanik','riwayat_status','detail_servis']as$table)DB::table($table)->whereIn('id_servis',$owned)->delete();Servis::whereIn('id_servis',$owned)->delete();if($vehicleId)DB::table('kendaraan')->where('id_kendaraan',$vehicleId)->whereIn('id_pelanggan',$userIds)->delete();DB::table('sessions')->whereIn('user_id',$userIds)->delete();User::whereIn('id_user',$userIds)->where('username','like',$tag.'%')->delete();});
    foreach($jars as$jar)if(is_file($jar))unlink($jar);$after=$counts();echo json_encode(['counts_before'=>$before,'counts_after'=>$after,'fixtures_removed'=>$before===$after]).PHP_EOL;$assert($before===$after,'Fixture cleanup incomplete');
}
