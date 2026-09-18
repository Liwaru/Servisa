<?php
// Read-only route/schema/data audit, no credentials or customer row contents emitted.
if(PHP_SAPI!=='cli') exit;
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Route, Schema};
$routes=[];$names=[];$duplicates=[];
foreach(Route::getRoutes() as $route) {
    $uri=$route->uri();$group=match(true){str_contains($uri,'notification')||str_contains($uri,'notifikasi')=>'notification',str_contains($uri,'pembayaran')||str_starts_with($uri,'payments')=>'payment',str_contains($uri,'{format}')=>'export',str_contains($uri,'pelanggan')||$uri==='dashboard'=>'customer',str_contains($uri,'admin')=>'admin',str_contains($uri,'mekanik')=>'mechanic',str_contains($uri,'pemilik')=>'owner',str_starts_with($uri,'storage')||$uri==='up'=>'internal',default=>'public'};
    $name=$route->getName(); if($name&&isset($names[$name]))$duplicates[]=$name; $names[$name]=true;
    $routes[]=['group'=>$group,'method'=>implode('|',$route->methods()),'uri'=>$uri,'name'=>$name,'middleware'=>$route->gatherMiddleware()];
}
$tables=['users','kendaraan','layanan','sparepart','servis','detail_servis','pembayaran','penugasan_mekanik','riwayat_status','notifikasi','midtrans_payment_attempts'];
$baseline=[];$orphans=[];$schema=[];
foreach($tables as $table) {
    $rows=DB::table($table)->orderByRaw('1')->get();$baseline[$table]=['count'=>$rows->count(),'sha256'=>hash('sha256',$rows->toJson())];
    $schema[$table]=['indexes'=>Schema::getIndexes($table),'foreign_keys'=>Schema::getForeignKeys($table)];
    foreach($schema[$table]['foreign_keys'] as $fk) {
        foreach($fk['columns'] as $i=>$column) {
            $parent=$fk['foreign_table'];$foreign=$fk['foreign_columns'][$i];
            $orphans[$table.'.'.$column]=DB::table($table.' as child')->leftJoin($parent.' as parent','child.'.$column,'=','parent.'.$foreign)->whereNotNull('child.'.$column)->whereNull('parent.'.$foreign)->count();
        }
    }
}
$duplicateCounts=[];
foreach(['pembayaran'=>'id_servis','notifikasi'=>'event_key','midtrans_payment_attempts'=>'midtrans_order_id','kendaraan'=>'no_polisi'] as$table=>$column) $duplicateCounts[$table]=DB::table($table)->select($column)->groupBy($column)->havingRaw('COUNT(*) > 1')->get()->count();
$duplicateCounts['active_assignment']=DB::table('penugasan_mekanik')->where('status','!=','selesai')->select('id_servis')->groupBy('id_servis')->havingRaw('COUNT(*) > 1')->get()->count();
$consistency=[
    'finished_without_paid'=>DB::table('servis')->where('status_servis','selesai')->where('status_pembayaran','!=','sudah_dibayar')->count(),
    'success_without_final_service'=>DB::table('pembayaran as p')->join('servis as s','s.id_servis','=','p.id_servis')->where('p.status','berhasil')->where(fn($q)=>$q->where('s.status_servis','!=','selesai')->orWhere('s.status_pembayaran','!=','sudah_dibayar'))->count(),
    'cash_success_without_receiver'=>DB::table('pembayaran')->where('status','berhasil')->where('metode','cash')->whereNull('id_penerima')->count(),
    'cancelled_reserved_stock'=>DB::table('detail_servis as d')->join('servis as s','s.id_servis','=','d.id_servis')->where('s.status_servis','dibatalkan')->where('d.stok_dikurangi','>',0)->count(),
    'completed_assignment_on_early_service'=>DB::table('penugasan_mekanik as p')->join('servis as s','s.id_servis','=','p.id_servis')->where('p.status','selesai')->whereNotIn('s.status_servis',['selesai_servis','selesai','dibatalkan'])->count(),
    'line_subtotal_mismatch'=>DB::table('detail_servis')->whereRaw('subtotal <> jumlah * harga_satuan')->count(),
    'service_total_mismatch'=>DB::table('servis as s')->whereRaw('s.total_biaya <> COALESCE((SELECT SUM(d.subtotal) FROM detail_servis d WHERE d.id_servis = s.id_servis),0) + s.biaya_panggilan')->count(),
    'paid_without_success'=>DB::table('servis as s')->where('status_pembayaran','sudah_dibayar')->whereNotExists(fn($q)=>$q->selectRaw('1')->from('pembayaran as p')->whereColumn('p.id_servis','s.id_servis')->where('p.status','berhasil'))->count(),
    'vehicle_customer_mismatch'=>DB::table('servis as s')->join('kendaraan as k','k.id_kendaraan','=','s.id_kendaraan')->whereColumn('s.id_pelanggan','!=','k.id_pelanggan')->count(),
];
echo json_encode(['route_count'=>count($routes),'route_duplicate_names'=>$duplicates,'routes'=>$routes,'baseline'=>$baseline,'orphans'=>$orphans,'duplicates'=>$duplicateCounts,'negative_stock'=>DB::table('sparepart')->where('stok','<',0)->count(),'consistency'=>$consistency,'runtime'=>['config_cached'=>$app->configurationIsCached(),'routes_cached'=>$app->routesAreCached(),'app_debug'=>(bool)config('app.debug'),'app_env'=>$app->environment()],'schema'=>$schema],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
