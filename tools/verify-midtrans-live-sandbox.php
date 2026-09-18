<?php
// Explicit opt-in: creates one unpaid Snap Sandbox session using synthetic customer data only.
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--run') exit("Usage: php tools/verify-midtrans-live-sandbox.php --run\n");
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{User,Servis};
use App\Services\{MidtransGateway,MidtransPaymentService};
use Illuminate\Support\Facades\DB;
$tables=['users','kendaraan','layanan','sparepart','servis','detail_servis','pembayaran','penugasan_mekanik','riwayat_status','notifikasi','midtrans_payment_attempts'];
$snapshot=function()use($tables){$a=[];foreach($tables as$t)$a[$t]=hash('sha256',DB::table($t)->orderByRaw('1')->get()->toJson());return$a;};
$before=$snapshot();$user=null;$order=null;$vehicle=null;$tag='sandbox_audit_'.bin2hex(random_bytes(5));
try {
    $gateway=app(MidtransGateway::class);
    if(!$gateway->ready()) {echo json_encode(['result'=>'BLOCKED_CONFIGURATION','sandbox_only'=>!config('midtrans.is_production')]).PHP_EOL;return;}
    $user=User::forceCreate(['username'=>$tag,'nama_lengkap'=>'Servisa Sandbox Audit','no_hp'=>'080'.random_int(100000000,999999999),'password'=>bin2hex(random_bytes(20)),'level'=>1,'status_akun'=>'aktif']);
    $vehicle=DB::table('kendaraan')->insertGetId(['id_pelanggan'=>$user->id_user,'jenis_kendaraan'=>'mobil','merk'=>'Audit','model'=>'Sandbox only','no_polisi'=>strtoupper(substr($tag,-10))],'id_kendaraan');
    $order=Servis::forceCreate(['kode_servis'=>$tag,'id_pelanggan'=>$user->id_user,'id_kendaraan'=>$vehicle,'jenis_servis'=>'bengkel','keluhan'=>'Synthetic sandbox audit only','status_servis'=>'selesai_servis','status_pembayaran'=>'belum_dibayar','total_biaya'=>10000,'biaya_panggilan'=>0,'tanggal_servis'=>now()]);
    $order->detailServis()->make()->forceFill(['keterangan'=>'Sandbox audit item','jumlah'=>1,'harga_satuan'=>10000,'subtotal'=>10000])->save();
    $token=app(MidtransPaymentService::class)->snap($user,$order->id_servis);
    $payment=$order->pembayaran()->firstOrFail();
    $status=$gateway->status($payment->midtrans_order_id);
    // Deliberately never output credentials, Snap token, response body or customer payload.
    echo json_encode(['result'=>'SNAP_CREATED','token_received'=>is_string($token)&&strlen($token)>0,'sandbox_only'=>true,'amount'=>10000,'get_status'=>$status===null?'NO_PAYMENT_METHOD_SELECTED':($status['transaction_status']??'UNKNOWN'),'local_payment_status'=>$payment->fresh()->status,'real_money_used'=>false,'settlement_verified'=>false,'remote_session_created'=>true]).PHP_EOL;
} catch(\Throwable $e) {
    $attempt=$order?->pembayaran()->first()?->attempts()->first();
    echo json_encode(['result'=>'BLOCKED_GATEWAY','creation_state'=>$attempt?->creation_state,'error_class'=>get_class($e),'http_status'=>method_exists($e,'getStatusCode')?$e->getStatusCode():null,'secrets_redacted'=>true,'settlement_verified'=>false]).PHP_EOL;
} finally {
    DB::transaction(function()use($user,$order,$vehicle){if($order){foreach(['pembayaran','penugasan_mekanik','riwayat_status','detail_servis']as$t)DB::table($t)->where('id_servis',$order->id_servis)->delete();DB::table('servis')->where('id_servis',$order->id_servis)->delete();}if($vehicle)DB::table('kendaraan')->where('id_kendaraan',$vehicle)->delete();if($user)DB::table('users')->where('id_user',$user->id_user)->delete();});
    $clean=$before===$snapshot();echo json_encode(['fixtures_removed'=>$clean,'baseline_unchanged'=>$clean]).PHP_EOL;if(!$clean)throw new RuntimeException('Sandbox fixture cleanup mismatch');
}
