<?php
// CLI-only local HTTP audit. Real workflows on tagged temporary users; never fake payment success.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--run') exit("Usage: php tools/verify-final-e2e.php --run\n");
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User;
use Illuminate\Support\Facades\DB;
$tables = ['users','kendaraan','layanan','sparepart','servis','detail_servis','pembayaran','penugasan_mekanik','riwayat_status','notifikasi','midtrans_payment_attempts'];
$snapshot = function () use ($tables) { $out=[]; foreach($tables as $table){$rows=DB::table($table)->orderByRaw('1')->get();$out[$table]=['count'=>$rows->count(),'hash'=>hash('sha256',$rows->toJson())];} return $out; };
$before=$snapshot(); $tag='qa_'.bin2hex(random_bytes(5)); $users=[]; $jars=[]; $assets=[]; $pages=[]; $partId=null;
$assert=function($ok,$message){if(!$ok)throw new RuntimeException($message);};
$request=function($path,$jar,$data=null,$expected=200)use($assert,&$assets,&$pages){
    $c=curl_init('http://web'.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$jar,CURLOPT_COOKIEJAR=>$jar,CURLOPT_TIMEOUT=>90,CURLOPT_HTTPHEADER=>['Accept: application/json']]);
    if($data!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($data)]);
    $body=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);
    echo json_encode(['path'=>$path,'status'=>$status,'ttfb_ms'=>round(curl_getinfo($c,CURLINFO_STARTTRANSFER_TIME)*1000)]).PHP_EOL;curl_close($c);
    $assert($body!==false&&$status===$expected,'HTTP failed '.$path.' '.$status);
    if($status===200 && str_contains($body,'<html')) {
        $pages[]=$path;
        preg_match_all('#(?:src|href)=["\']([^"\']+)["\']#',$body,$matches);
        foreach($matches[1] as $url){$url=html_entity_decode($url);$host=parse_url($url,PHP_URL_HOST);$asset=parse_url($url,PHP_URL_PATH);if((!$host||in_array($host,['localhost','127.0.0.1','web'],true))&&$asset&&preg_match('/\.(css|js|svg|png|jpe?g|webp|ico|json)$/i',$asset))$assets[$asset]=true;}
    }
    return $body;
};
$token=function($html)use($assert){preg_match('/name="_token" value="([^"]+)"/',$html,$m);$assert(isset($m[1]),'Missing CSRF');return html_entity_decode($m[1]);};
$login=function($user,$password)use(&$jars,$request,$token){$jar=tempnam(sys_get_temp_dir(),'servisa-final-');$jars[]=$jar;$csrf=$token($request('/login',$jar));$request('/login',$jar,['_token'=>$csrf,'username'=>$user->username,'password'=>$password],302);return $jar;};
$race=function(array $requests)use($assert){
    $multi=curl_multi_init();$handles=[];
    foreach($requests as[$path,$jar,$data]){$c=curl_init('http://web'.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$jar,CURLOPT_TIMEOUT=>90,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($data),CURLOPT_HTTPHEADER=>['Accept: application/json']]);curl_multi_add_handle($multi,$c);$handles[]=$c;}
    do{curl_multi_exec($multi,$running);if($running)curl_multi_select($multi,1);}while($running);
    $statuses=[];foreach($handles as$c){$statuses[]=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_multi_remove_handle($multi,$c);curl_close($c);}curl_multi_close($multi);sort($statuses);
    $assert($statuses===[302,422],'Concurrency guard failed: '.json_encode($statuses));return $statuses;
};
try{
    $publicJar=tempnam(sys_get_temp_dir(),'servisa-public-');$jars[]=$publicJar;
    foreach(['/','/login','/register','/lupa-password']as$path)$request($path,$publicJar);
    $password=bin2hex(random_bytes(18));
    $registrationToken=$token($request('/register',$publicJar));
    $request('/register',$publicJar,['_token'=>$registrationToken,'username'=>$tag.'customer','no_hp'=>'08'.random_int(1000000000,9999999999),'password'=>$password,'password_confirmation'=>$password],302);
    $users['customer']=User::where('username',$tag.'customer')->firstOrFail();
    $assert($users['customer']->level===1,'Registration role incorrect');
    foreach(['admin'=>3,'mechanic'=>2,'otherMechanic'=>2,'owner'=>4]as$role=>$level)$users[$role]=User::forceCreate(['username'=>$tag.$role,'no_hp'=>substr(hash('sha256',$tag.$role),0,15),'password'=>$password,'level'=>$level,'status_akun'=>'aktif']);
    $partId=DB::table('sparepart')->insertGetId(['nama_sparepart'=>$tag.' Filter Snapshot','jenis_kendaraan'=>'semua','harga'=>12500,'stok'=>5,'status'=>'aktif'],'id_sparepart');
    $customerJar=$login($users['customer'],$password);
    foreach(['','/profil','/kendaraan','/pesan-servis','/pesanan','/pembayaran','/riwayat','/notifikasi']as$suffix)$html=$request('/dashboard/pelanggan'.$suffix,$customerJar);
    $customerCsrf=$token($html);
    $request('/dashboard/pelanggan/profil',$customerJar,['_token'=>$customerCsrf,'_method'=>'PATCH','nama_lengkap'=>'Customer Audit','no_hp'=>$users['customer']->no_hp,'email'=>$tag.'@example.test','alamat'=>'Alamat audit'],302);
    $point=['latitude'=>config('servisa.workshop.latitude'),'longitude'=>config('servisa.workshop.longitude')];
    $request('/dashboard/pelanggan/lokasi/preview',$customerJar,['_token'=>$customerCsrf,'geocode'=>0]+$point);
    $request('/dashboard/pelanggan/profil/lokasi',$customerJar,['_token'=>$customerCsrf,'_method'=>'PATCH','alamat'=>'Lokasi audit sementara','detail_alamat'=>'Fixture audit']+$point);
    $assert($users['customer']->fresh()->nama_lengkap==='Customer Audit','Profile was not persisted');
    $assert($users['customer']->fresh()->latitude!==null,'Location was not persisted');
    $adminJar=$login($users['admin'],$password);$adminCsrf=$token($request('/dashboard/admin',$adminJar));
    $mechanicJar=$login($users['mechanic'],$password);$mechanicCsrf=$token($request('/dashboard/mekanik',$mechanicJar));
    $service=DB::table('layanan')->where('status','aktif')->whereIn('jenis_kendaraan',['mobil','semua'])->orderBy('id_layanan')->first();$assert($service!==null,'Active catalog service required');
    foreach(['bengkel','panggilan']as$i=>$kind){
        $request('/dashboard/pelanggan/kendaraan',$customerJar,['_token'=>$customerCsrf,'jenis_kendaraan'=>'mobil','merk'=>'Toyota','model'=>'Audit sementara','no_polisi'=>'QA'.substr($tag,-7).$i],302);
        $vehicle=DB::table('kendaraan')->where('id_pelanggan',$users['customer']->id_user)->orderByDesc('id_kendaraan')->first();
        $request('/dashboard/pelanggan/kendaraan/'.$vehicle->id_kendaraan,$customerJar,['_token'=>$customerCsrf,'_method'=>'PATCH','jenis_kendaraan'=>'mobil','merk'=>'Toyota','model'=>'Audit edited','no_polisi'=>$vehicle->no_polisi,'warna'=>'Hitam'],302);
        $assert(DB::table('kendaraan')->where('id_kendaraan',$vehicle->id_kendaraan)->value('model')==='Audit edited','Vehicle edit was not persisted');
        $booking=['_token'=>$customerCsrf,'id_kendaraan'=>$vehicle->id_kendaraan,'layanan'=>[$service->id_layanan],'jenis_servis'=>$kind,'tanggal_servis'=>now('Asia/Jakarta')->addDay()->format('Y-m-d\TH:i'),'keluhan'=>'Audit sementara '.$tag];
        if($kind==='panggilan')$booking+=['alamat_lokasi'=>'Lokasi audit sementara','latitude'=>config('servisa.workshop.latitude'),'longitude'=>config('servisa.workshop.longitude')];
        $request('/dashboard/pelanggan/pesan-servis',$customerJar,$booking,302);
        $order=DB::table('servis')->where('id_pelanggan',$users['customer']->id_user)->orderByDesc('id_servis')->first();$assert($order!==null,'Booking missing');
        $adminPath='/dashboard/admin/pesanan/'.$order->id_servis;$request($adminPath,$adminJar);
        $request($adminPath.'/approve',$adminJar,['_token'=>$adminCsrf],302);
        $request($adminPath.'/assign',$adminJar,['_token'=>$adminCsrf,'id_mekanik'=>$users['mechanic']->id_user],302);
        $assignment=DB::table('penugasan_mekanik')->where('id_servis',$order->id_servis)->first();$assert($assignment!==null,'Assignment missing');
        $task='/dashboard/mekanik/tugas/'.$assignment->id_penugasan;$request($task,$mechanicJar);$request($task.'/accept',$mechanicJar,['_token'=>$mechanicCsrf],302);
        foreach($kind==='panggilan'?['menuju_lokasi','tiba_di_lokasi','pemeriksaan']:['pemeriksaan']as$target)$request($task,$mechanicJar,['_token'=>$mechanicCsrf,'_method'=>'PATCH','target'=>$target],302);
        $request($task,$mechanicJar,['_token'=>$mechanicCsrf,'_method'=>'PATCH','target'=>'catatan','expected_status'=>'pemeriksaan','hasil_pemeriksaan'=>'Pemeriksaan audit selesai','catatan_mekanik'=>'Catatan audit selesai'],302);
        $partPath=$task.'/sparepart';$stockBefore=(int)DB::table('sparepart')->where('id_sparepart',$partId)->value('stok');
        $request($partPath,$mechanicJar,['_token'=>$mechanicCsrf,'id_sparepart'=>$partId,'jumlah'=>2],302);
        $line=DB::table('detail_servis')->where('id_servis',$order->id_servis)->where('id_sparepart',$partId)->first();
        $assert((int)DB::table('sparepart')->where('id_sparepart',$partId)->value('stok')===$stockBefore-2,'Add did not reserve stock');
        $request($partPath.'/'.$line->id_detail,$mechanicJar,['_token'=>$mechanicCsrf,'_method'=>'PATCH','jumlah'=>3],302);
        $request($partPath.'/'.$line->id_detail,$mechanicJar,['_token'=>$mechanicCsrf,'_method'=>'PATCH','jumlah'=>1],302);
        $assert((int)DB::table('sparepart')->where('id_sparepart',$partId)->value('stok')===$stockBefore-1,'Quantity delta stock mismatch');
        $request($partPath.'/'.$line->id_detail,$mechanicJar,['_token'=>$mechanicCsrf,'_method'=>'DELETE'],302);
        $assert((int)DB::table('sparepart')->where('id_sparepart',$partId)->value('stok')===$stockBefore,'Delete did not restore stock');
        $request($partPath,$mechanicJar,['_token'=>$mechanicCsrf,'id_sparepart'=>$partId,'jumlah'=>1],302);
        $html=$request($task,$mechanicJar);$assert(str_contains($html,'Sparepart Digunakan'),'Mechanic sparepart UI missing');
        foreach(['dalam_perbaikan','selesai_servis']as$target)$request($task,$mechanicJar,['_token'=>$mechanicCsrf,'_method'=>'PATCH','target'=>$target],302);
        $request($partPath,$mechanicJar,['_token'=>$mechanicCsrf,'id_sparepart'=>$partId,'jumlah'=>1],422);
        $total=(float)DB::table('detail_servis')->where('id_servis',$order->id_servis)->sum('subtotal')+(float)$order->biaya_panggilan;
        $assert((float)DB::table('servis')->where('id_servis',$order->id_servis)->value('total_biaya')===$total,'Final total mismatch');
        $bill='/dashboard/pelanggan/pembayaran/'.$order->id_servis;$request($bill,$customerJar);
        if(!app(App\Services\MidtransGateway::class)->ready())$request($bill.'/snap',$customerJar,['_token'=>$customerCsrf],503);
        $request($bill,$customerJar,['_token'=>$customerCsrf,'channel'=>'cash','confirmation'=>1],302);
        $request($bill.'/invoice',$customerJar,null,404);
        $assert(DB::table('pembayaran')->where('id_servis',$order->id_servis)->value('status')==='menunggu','Cash unexpectedly paid');
        $payment=DB::table('pembayaran')->where('id_servis',$order->id_servis)->first();
        $cashPath='/dashboard/admin/pembayaran-tunai/'.$payment->id_pembayaran.'/confirm';
        $request('/dashboard/admin/pembayaran-tunai',$adminJar);
        $request($cashPath,$customerJar,['_token'=>$customerCsrf],403);
        $request($cashPath,$mechanicJar,['_token'=>$mechanicCsrf],403);
        $statuses=$race([[$cashPath,$adminJar,['_token'=>$adminCsrf]],[$cashPath,$adminJar,['_token'=>$adminCsrf]]]);
        $assert(DB::table('riwayat_status')->where('id_servis',$order->id_servis)->where('status','selesai')->count()===1,'Duplicate completion history');
        $assert(DB::table('notifikasi')->where('event_key','payment:'.$payment->id_pembayaran)->count()===1,'Duplicate payment notification');
        $assert(DB::table('servis')->where('id_servis',$order->id_servis)->value('status_pembayaran')==='sudah_dibayar','Cash not reflected on service');
        $invoice=$request($bill.'/invoice',$customerJar);$assert(str_contains($invoice,$tag.' Filter Snapshot'),'Invoice sparepart snapshot missing');
        echo json_encode(['cash_concurrent_statuses'=>$statuses,'single_history_notification'=>true,'invoice_sparepart'=>true]).PHP_EOL;
        $request('/dashboard/pelanggan/pesanan/'.$order->id_servis,$customerJar);
        $request($adminPath,$adminJar);$request($task,$customerJar,null,403);
    }
    require __DIR__.'/verify-final-stock-races.php';
    foreach(['/dashboard/admin','/dashboard/mekanik','/dashboard/pemilik']as$path)$request($path,$customerJar,null,403);
    $request('/dashboard/pemilik',$adminJar,null,403);$request('/dashboard/mekanik',$adminJar,null,403);
    $request('/dashboard/pelanggan/riwayat',$customerJar);$request('/dashboard/pelanggan/notifikasi',$customerJar);
    $ownerJar=$login($users['owner'],$password);$request('/dashboard/pemilik',$ownerJar);
    foreach(['pendapatan','pelanggan','servis']as$type)$request('/dashboard/pemilik/laporan/'.$type,$ownerJar);
    $assets['/images/Wrench.json']=true;
    foreach(array_keys($assets)as$asset)$request($asset,$publicJar);
    echo json_encode(['result'=>'PASS','html_pages'=>count($pages),'local_assets'=>count($assets),'cash_completion'=>'PASS','sparepart_mutation'=>'PASS','real_gateway_requests'=>0]).PHP_EOL;
}finally{
    DB::transaction(function()use($users,$partId){$ids=array_map(fn($u)=>$u->id_user,$users);$orders=DB::table('servis')->whereIn('id_pelanggan',$ids)->pluck('id_servis');foreach(['pembayaran','penugasan_mekanik','riwayat_status','detail_servis']as$table)DB::table($table)->whereIn('id_servis',$orders)->delete();DB::table('servis')->whereIn('id_servis',$orders)->delete();DB::table('kendaraan')->whereIn('id_pelanggan',$ids)->delete();DB::table('sessions')->whereIn('user_id',$ids)->delete();DB::table('users')->whereIn('id_user',$ids)->delete();if($partId)DB::table('sparepart')->where('id_sparepart',$partId)->delete();});
    foreach($jars as$jar)if(is_file($jar))unlink($jar);
    $after=$snapshot();echo json_encode(['counts_before'=>array_map(fn($r)=>$r['count'],$before),'counts_after'=>array_map(fn($r)=>$r['count'],$after),'fixtures_removed'=>$before===$after,'business_rows_unchanged'=>$before===$after]).PHP_EOL;$assert($before===$after,'Baseline changed');
}
