<?php

namespace App\Services;

use App\Models\MidtransPaymentAttempt;
use App\Models\Pembayaran;
use App\Models\Servis;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MidtransPaymentService
{
    public function __construct(private MidtransGateway $gateway) {}

    public static function cents(mixed $value): int
    {
        if (! is_scalar($value) || ! preg_match('/^([0-9]{1,12})(?:\.([0-9]{1,2}))?$/D', (string) $value, $m)) {
            throw ValidationException::withMessages(['payment' => 'Nominal pembayaran tidak valid.']);
        }

        return ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    public function snap(User $user, int $id): string
    {
        abort_unless($user->level === 1, 403);
        $user->servis()->findOrFail($id);
        $this->gateway->requireSandbox();
        [$attempt, $payload, $fresh] = DB::transaction(function () use ($user, $id) {
            $order = $user->servis()->whereKey($id)->lockForUpdate()->firstOrFail();
            $payment = $order->pembayaran()->lockForUpdate()->first();
            if (! CustomerPaymentService::eligible($order) || $payment?->status === 'berhasil') {
                $this->invalid('Servis belum selesai atau pembayaran sudah lunas.');
            }
            if ($payment?->metode === 'cash' && $payment->status === 'menunggu') {
                $this->invalid('Pembayaran tunai masih menunggu konfirmasi petugas.');
            }
            if ($payment) {
                $previous = $payment->attempts()->lockForUpdate()->first();
                if ($previous && $previous->status !== 'gagal') {
                    if (self::cents($previous->jumlah) !== self::cents($order->total_biaya)) $this->invalid('Tagihan berubah setelah transaksi dibuat. Hubungi pengelola sebelum membayar.');
                    if ($previous->creation_state === 'ready' && $previous->snap_token) {
                        return [$previous, [], false];
                    }
                    $this->invalid('Transaksi masih dibuat atau respons gateway belum pasti. Cek status sebelum mencoba kembali; jangan membuat pembayaran ganda.');
                }
            }
            $payload = $this->payload($order);
            $payment ??= $order->pembayaran()->make();
            $orderId = 'SERVISA-'.$id.'-'.Str::uuid();
            $payment->forceFill(['metode' => 'midtrans', 'payment_channel' => null, 'jumlah' => $order->total_biaya, 'status' => 'menunggu', 'tanggal_bayar' => null, 'is_simulation' => false, 'midtrans_order_id' => $orderId, 'midtrans_transaction_id' => null, 'midtrans_payment_type' => null, 'midtrans_transaction_status' => null, 'verified_at' => null, 'id_penerima' => null])->save();
            $attempt = $payment->attempts()->create(['midtrans_order_id' => $orderId, 'jumlah' => $order->total_biaya]);
            $payload['transaction_details']['order_id'] = $orderId;

            return [$attempt, $payload, true];
        }, 3);
        if (! $fresh) {
            return $attempt->snap_token;
        }
        // The reservation is committed before the remote request. A timeout cannot lose its order ID.
        $result = $this->gateway->create($payload);
        DB::transaction(function () use ($attempt, $result, $id) {
            Servis::whereKey($id)->lockForUpdate()->firstOrFail();
            $payment = Pembayaran::whereKey($attempt->id_pembayaran)->lockForUpdate()->firstOrFail();
            $row = MidtransPaymentAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $row->creation_state = $result['state'];
            $row->snap_token = $result['token'] ?? null;
            if ($result['state'] === 'rejected' && ! $row->verified_at) {
                $row->status = 'gagal';
                if ($payment->status !== 'berhasil') {
                    $payment->forceFill(['status' => 'gagal'])->save();
                }
            }
            $row->save();
        }, 3);
        abort_unless(isset($result['token']), 502, 'Transaksi belum dapat dibuka. Periksa status pembayaran sebelum mencoba lagi.');

        return $result['token'];
    }

    private function payload(Servis $order): array
    {
        $cents = self::cents($order->total_biaya);
        if ($cents <= 0 || $cents % 100 !== 0) {
            $this->invalid('Tagihan final harus positif dalam Rupiah bulat sebelum dikirim ke Midtrans.');
        }
        $gross = intdiv($cents, 100);
        $order->load(['detailServis.layanan', 'detailServis.sparepart', 'pelanggan']);
        $items = [];
        foreach ($order->detailServis as $line) {
            $price = (int) round(self::cents($line->subtotal) / 100, 0, PHP_ROUND_HALF_UP);
            if ($price > 0) {
                $items[] = ['id' => 'detail-'.$line->id_detail, 'price' => $price, 'quantity' => 1, 'name' => mb_substr(($line->nama_sparepart_snapshot ?? $line->layanan?->nama_layanan ?? $line->sparepart?->nama_sparepart ?? $line->keterangan ?? 'Layanan').' ('.$line->jumlah.' unit)', 0, 50)];
            }
        }
        $fee = (int) round(self::cents($order->biaya_panggilan) / 100, 0, PHP_ROUND_HALF_UP);
        if ($order->detailServis->isEmpty() && $gross > $fee) {
            $items[] = ['id' => 'servis-'.$order->id_servis, 'price' => $gross - $fee, 'quantity' => 1, 'name' => 'Tagihan '.$order->kode_servis];
        }
        if ($fee > 0) {
            $items[] = ['id' => 'panggilan', 'price' => $fee, 'quantity' => 1, 'name' => 'Biaya Panggilan'];
        }
        $difference = $gross - array_sum(array_column($items, 'price'));
        if (! $items || abs($difference) > count($items) || $items[0]['price'] + $difference <= 0) {
            $this->invalid('Rincian tagihan tidak sesuai total final. Hubungi pengelola.');
        }
        // Explicit whole-Rupiah rounding: put the small residual on the first line; never alter DB totals.
        $items[0]['price'] += $difference;
        $customer = array_filter(['first_name' => $order->pelanggan?->display_name, 'email' => $order->pelanggan?->email, 'phone' => $order->pelanggan?->no_hp], fn ($v) => filled($v));

        return ['transaction_details' => ['gross_amount' => $gross], 'item_details' => $items, 'customer_details' => $customer];
    }

    public function notify(array $input): void
    {
        $this->gateway->requireSandbox();
        $expected = hash('sha512', $input['order_id'].$input['status_code'].$input['gross_amount'].config('midtrans.server_key'));
        abort_unless(hash_equals($expected, $input['signature_key']), 403, 'Signature Midtrans tidak valid.');
        $attempt = MidtransPaymentAttempt::where('midtrans_order_id', $input['order_id'])->firstOrFail();
        if (self::cents($input['gross_amount']) !== self::cents($attempt->jumlah)) {
            $this->mismatch($attempt);
        }
        // Signature does not sign transaction_status: always query authoritative Sandbox status as well.
        $status = $this->gateway->status($attempt->midtrans_order_id);
        abort_if($status === null, 503, 'Status gateway belum tersedia; notifikasi dapat dicoba ulang.');
        $this->applyVerified($attempt, $status);
    }

    public function refresh(User $user, int $id): void
    {
        abort_unless($user->level === 1, 403);
        $order = $user->servis()->findOrFail($id);
        $payment = $order->pembayaran()->firstOrFail();
        $attempt = $payment->attempts()->where('midtrans_order_id', $payment->midtrans_order_id)->firstOrFail();
        $status = $this->gateway->status($attempt->midtrans_order_id);
        if ($status !== null) {
            $this->applyVerified($attempt, $status);
        }
    }

    private function applyVerified(MidtransPaymentAttempt $reference, array $data): void
    {
        \Illuminate\Support\Facades\Validator::make($data, [
            'order_id' => 'required|string|max:100', 'transaction_id' => 'required|string|max:100',
            'payment_type' => 'required|string|max:80', 'transaction_status' => 'required|string|max:40',
            'status_code' => ['required', 'regex:/^[0-9]{3}$/D'],
            'fraud_status' => 'sometimes|string|max:40',
        ])->validate();
        $serviceId = $reference->pembayaran->id_servis;
        DB::transaction(function () use ($reference, $data, $serviceId) {
            $order = Servis::whereKey($serviceId)->lockForUpdate()->firstOrFail();
            $payment = $order->pembayaran()->lockForUpdate()->firstOrFail();
            $attempt = MidtransPaymentAttempt::whereKey($reference->id)->lockForUpdate()->firstOrFail();
            if (($data['order_id'] ?? null) !== $attempt->midtrans_order_id || self::cents($data['gross_amount'] ?? '') !== self::cents($attempt->jumlah)
                || self::cents($attempt->jumlah) !== self::cents($payment->jumlah) || self::cents($payment->jumlah) !== self::cents($order->total_biaya)) {
                $this->mismatch($attempt);
            }
            $state = $data['transaction_status'] ?? '';
            $success = $state === 'settlement' || ($state === 'capture' && ($data['fraud_status'] ?? '') === 'accept');
            $mapped = $success ? 'berhasil' : (in_array($state, ['deny', 'cancel', 'expire', 'failure']) ? 'gagal' : 'menunggu');
            if (! in_array($state, ['settlement', 'capture', 'pending', 'deny', 'cancel', 'expire', 'failure'])) {
                Log::warning('Midtrans status requires reconciliation', ['attempt_id' => $attempt->id]);

                return;
            }
            // Never regress an accepted success or let an older attempt overwrite a newer pending/final record.
            if ($attempt->status === 'berhasil' || $payment->status === 'berhasil') {
                return;
            }
            if ($attempt->status === 'gagal' && ! $success) {
                return;
            }
            if ($success && ! in_array($order->status_servis, ['selesai_servis', 'selesai'])) {
                $this->invalid('Servis belum dapat difinalisasi.');
            }
            $safe = array_intersect_key($data, array_flip(['order_id', 'transaction_id', 'payment_type', 'transaction_status', 'fraud_status', 'status_code', 'gross_amount', 'transaction_time', 'settlement_time', 'acquirer']));
            foreach ($safe as $key => $value) {
                if (! is_scalar($value) || strlen((string) $value) > 255) {
                    unset($safe[$key]);
                }
            }
            $type = (string) ($safe['payment_type'] ?? 'midtrans');
            $attempt->forceFill(['status' => $mapped, 'transaction_id' => $safe['transaction_id'] ?? null, 'payment_type' => mb_substr($type, 0, 80), 'transaction_status' => $state, 'fraud_status' => $safe['fraud_status'] ?? null, 'status_code' => $safe['status_code'] ?? null, 'response' => $safe, 'verified_at' => now(), 'paid_at' => $success ? now() : null])->save();
            if ($payment->midtrans_order_id !== $attempt->midtrans_order_id && ! $success) {
                return;
            }
            $payment->forceFill(['metode' => 'midtrans', 'payment_channel' => mb_substr($type.(isset($safe['acquirer']) ? ' / '.$safe['acquirer'] : ''), 0, 80), 'midtrans_order_id' => $attempt->midtrans_order_id, 'midtrans_transaction_id' => $attempt->transaction_id, 'midtrans_payment_type' => $attempt->payment_type, 'midtrans_transaction_status' => $state, 'verified_at' => now(), 'status' => $mapped, 'tanggal_bayar' => $success ? now() : null, 'is_simulation' => false])->save();
            if ($success) {
                $order->status_pembayaran = 'sudah_dibayar';
                $finalize = $order->status_servis === 'selesai_servis';
                $order->status_servis = 'selesai';
                $order->save();
                foreach ($finalize ? ['Pembayaran berhasil dikonfirmasi.', 'Servis telah selesai.'] : ['Pembayaran berhasil dikonfirmasi.'] as $note) {
                    $order->riwayatStatus()->make()->forceFill(['status' => 'selesai', 'catatan' => $note, 'id_user' => null, 'waktu' => now()])->save();
                }
            } elseif ($mapped === 'gagal') {
                app(CustomerNotificationService::class)->create($order->id_pelanggan, 'midtrans-failed:'.$attempt->id, 'Pembayaran Belum Berhasil', 'Pembayaran untuk pesanan '.$order->kode_servis.' belum berhasil. Anda dapat mencoba kembali.', 'pembayaran', '/dashboard/pelanggan/pembayaran/'.$order->id_servis);
            }
        }, 3);
    }

    private function mismatch(MidtransPaymentAttempt $attempt): never
    {
        Log::warning('Midtrans amount/order mismatch', ['attempt_id' => $attempt->id]);
        $this->invalid('Nominal atau identitas transaksi tidak sesuai tagihan.');
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['payment' => $message]);
    }
}
