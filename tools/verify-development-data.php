<?php

// Run through the Docker app container. Checks throw even when PHP assertions are disabled.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

function checkData(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}
function snapshot(string $table): string
{
    return json_encode(DB::table($table)->orderByRaw('1')->get());
}
$tables = ['users', 'kendaraan', 'layanan', 'sparepart', 'servis', 'detail_servis', 'pembayaran', 'penugasan_mekanik', 'riwayat_status'];
$protected = ['layanan', 'sparepart', 'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'password_reset_tokens', 'sessions'];
$before = [];
foreach ($protected as $table) {
    $before[$table] = snapshot($table);
}
$users = DB::table('users')->get();
echo 'BEFORE '.json_encode(array_combine($tables, array_map(fn ($t) => DB::table($t)->count(), $tables))).PHP_EOL;
checkData(Artisan::call('db:seed', ['--class' => 'ServisaDevelopmentDataSeeder']) === 0, 'Seed failed');
echo Artisan::output();
foreach ($before as $table => $data) {
    checkData(snapshot($table) === $data, 'Protected table changed: '.$table);
}
foreach ($users as $user) {
    checkData(json_encode(DB::table('users')->where('id_user', $user->id_user)->first()) === json_encode($user), 'Existing user changed');
}
$first = [];
foreach ($tables as $table) {
    $first[$table] = snapshot($table);
}
checkData(Artisan::call('db:seed', ['--class' => 'ServisaDevelopmentDataSeeder']) === 0, 'Repeat failed');
foreach ($first as $table => $data) {
    checkData(snapshot($table) === $data, 'Rerun changed: '.$table);
}
foreach (DB::table('servis')->where('kode_servis', 'like', 'SV-20260909-%')->get() as $s) {
    $details = DB::table('detail_servis')->where('id_servis', $s->id_servis)->get();
    checkData($details->count() >= 1 && $details->count() <= 3, 'Detail count');
    checkData((float) $s->total_biaya === (float) ($details->sum('subtotal') + $s->biaya_panggilan), 'Total mismatch');
    $vehicle = DB::table('kendaraan')->where('id_kendaraan', $s->id_kendaraan)->first();
    checkData($vehicle->id_pelanggan === $s->id_pelanggan, 'Owner mismatch');
    foreach ($details as $d) {
        checkData((float) $d->subtotal === $d->jumlah * (float) $d->harga_satuan, 'Subtotal mismatch');
        checkData(($d->id_layanan !== null) xor ($d->id_sparepart !== null), 'Ambiguous detail');
        $table = $d->id_layanan ? 'layanan' : 'sparepart';
        $catalog = DB::table($table)->where('id_'.$table, $d->{'id_'.$table})->first();
        checkData($catalog && (float) $catalog->harga === (float) $d->harga_satuan, 'Catalog price mismatch');
        checkData(in_array($catalog->jenis_kendaraan, [$vehicle->jenis_kendaraan, 'semua']), 'Vehicle compatibility');
    }
    checkData(($s->tanggal_selesai !== null) === ($s->status_servis === 'selesai'), 'Completion mismatch');
    $payment = DB::table('pembayaran')->where('id_servis', $s->id_servis)->first();
    checkData(($s->status_pembayaran === 'sudah_dibayar') === ($payment && $payment->status === 'berhasil'), 'Paid mismatch');
    if ($payment) {
        checkData((float) $payment->jumlah === (float) $s->total_biaya, 'Payment total');
        checkData(($payment->tanggal_bayar !== null) === ($payment->status === 'berhasil'), 'Payment date');
    }
    $assignment = DB::table('penugasan_mekanik')->where('id_servis', $s->id_servis)->first();
    checkData(($assignment !== null) === ! in_array($s->status_servis, ['menunggu', 'dibatalkan']), 'Assignment missing/unexpected');
    if ($assignment) {
        checkData(DB::table('users')->where('id_user', $assignment->id_mekanik)->value('level') === 2, 'Mechanic role');
        checkData(DB::table('users')->where('id_user', $assignment->id_admin)->value('level') === 3, 'Admin role');
        checkData(($assignment->status === 'selesai') === in_array($s->status_servis, ['selesai', 'selesai_servis']), 'Assignment status');
    }
    if ($s->status_servis === 'dibatalkan') {
        checkData(! $payment && ! $assignment, 'Cancelled relations');
    }
    $history = DB::table('riwayat_status')->where('id_servis', $s->id_servis)->orderBy('waktu')->get();
    checkData($history->first()->status === 'menunggu' && $history->last()->status === $s->status_servis, 'Timeline endpoints');
    $previous = null;
    foreach ($history as $event) {
        checkData(! $previous || $event->waktu > $previous, 'Timeline order');
        checkData(DB::table('users')->where('id_user', $event->id_user)->exists(), 'Timeline actor');
        $previous = $event->waktu;
    }
}
echo 'PASS: preservation, repeatability, relations, prices, totals, payment, assignment and timeline checks.'.PHP_EOL;
echo 'AFTER '.json_encode(array_combine($tables, array_map(fn ($t) => DB::table($t)->count(), $tables))).PHP_EOL;
echo DB::table('servis as s')->join('users as u', 'u.id_user', '=', 's.id_pelanggan')->join('kendaraan as k', 'k.id_kendaraan', '=', 's.id_kendaraan')->leftJoin('penugasan_mekanik as a', 'a.id_servis', '=', 's.id_servis')->leftJoin('users as m', 'm.id_user', '=', 'a.id_mekanik')->leftJoin('pembayaran as p', 'p.id_servis', '=', 's.id_servis')->orderBy('s.kode_servis')->select('s.kode_servis', 'u.username as pelanggan', 'k.model', 'k.no_polisi', 'm.username as mekanik', 's.status_servis', 's.total_biaya', 's.status_pembayaran', 'p.metode', 'p.payment_channel')->get()->toJson(JSON_PRETTY_PRINT).PHP_EOL;
echo DB::table('users')->select('id_user','username','level')->get()->toJson().PHP_EOL;
