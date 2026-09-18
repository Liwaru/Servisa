<?php
// Included only by the opt-in final audit, sharing its exact fixture ownership/cleanup.
if (PHP_SAPI !== 'cli' || !isset($race,$partId,$users,$tag)) exit("Run verify-final-e2e.php --run instead.\n");
$otherJar=$login($users['otherMechanic'],$password);
$otherCsrf=$token($request('/dashboard/mekanik',$otherJar));
$stockTasks=[];
foreach(['mechanic','otherMechanic']as$i=>$role){
    $o=\App\Models\Servis::forceCreate(['kode_servis'=>$tag.'race'.$i,'id_pelanggan'=>$users['customer']->id_user,'id_kendaraan'=>$vehicle->id_kendaraan,'jenis_servis'=>'bengkel','keluhan'=>'Temporary stock race','tanggal_servis'=>now(),'status_servis'=>'pemeriksaan','status_pembayaran'=>'belum_dibayar','total_biaya'=>0,'biaya_panggilan'=>0]);
    $t=\App\Models\PenugasanMekanik::forceCreate(['id_servis'=>$o->id_servis,'id_mekanik'=>$users[$role]->id_user,'id_admin'=>$users['admin']->id_user,'status'=>'diterima','tanggal_ditugaskan'=>now()]);
    $stockTasks[]=[$o,$t,$i===0?$mechanicJar:$otherJar,$i===0?$mechanicCsrf:$otherCsrf];
}
\Illuminate\Support\Facades\DB::table('sparepart')->where('id_sparepart',$partId)->update(['stok'=>1]);
$requests=[];
foreach($stockTasks as[$o,$t,$jar,$csrf])$requests[]=['/dashboard/mekanik/tugas/'.$t->id_penugasan.'/sparepart',$jar,['_token'=>$csrf,'id_sparepart'=>$partId,'jumlah'=>1]];
$statuses=$race($requests);
$db=\Illuminate\Support\Facades\DB::class;
$assert((int)$db::table('sparepart')->where('id_sparepart',$partId)->value('stok')===0,'Stock oversold');
$ids=array_map(fn($r)=>$r[0]->id_servis,$stockTasks);
$assert((int)$db::table('detail_servis')->whereIn('id_servis',$ids)->sum('jumlah')===1,'More than one unit allocated');
$winner=$db::table('detail_servis')->whereIn('id_servis',$ids)->first();
$cancel='/dashboard/admin/pesanan/'.$winner->id_servis.'/cancel-work';
$cancelStatuses=$race([[$cancel,$adminJar,['_token'=>$adminCsrf,'alasan'=>'Temporary audit cancellation']],[$cancel,$adminJar,['_token'=>$adminCsrf,'alasan'=>'Duplicate audit cancellation']]]);
$assert((int)$db::table('sparepart')->where('id_sparepart',$partId)->value('stok')===1,'Duplicate/missing stock restore');
$assert((int)$db::table('detail_servis')->whereIn('id_servis',$ids)->sum('stok_dikurangi')===0,'Reservation not released');
$assert($db::table('riwayat_status')->where('id_servis',$winner->id_servis)->where('status','dibatalkan')->count()===1,'Duplicate cancel history');
echo json_encode(['stock_one_two_orders'=>$statuses,'concurrent_cancel'=>$cancelStatuses,'stock_after_restore'=>1,'oversell'=>false,'double_return'=>false]).PHP_EOL;
