<?php

namespace App\Services;

use App\Models\Layanan;
use App\Models\Servis;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ServisBookingService
{
    // Integer cents preserve the database's decimal precision during addition.
    public static function cents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private function decimal(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public function book(User $user, array $input): Servis
    {
        abort_unless((int) $user->level === 1, 403);

        return DB::transaction(function () use ($user, $input) {
            // Serialize booking attempts per customer, including different vehicles.
            $customer = User::whereKey($user->id_user)->lockForUpdate()->firstOrFail();
            if (! trim((string) $customer->no_hp)) {
                throw ValidationException::withMessages(['no_hp' => 'Lengkapi nomor HP pada profil sebelum memesan servis.']);
            }
            if ($customer->servis()->active()->count() >= config('servisa.max_active_bookings')) {
                throw ValidationException::withMessages(['booking' => 'Anda masih memiliki pesanan servis aktif. Selesaikan atau batalkan pesanan sebelumnya sebelum membuat pesanan baru.']);
            }
            $vehicle = $user->kendaraan()->whereKey($input['id_kendaraan'])->lockForUpdate()->first();
            if (! $vehicle) {
                throw ValidationException::withMessages(['id_kendaraan' => 'Pilih kendaraan milik Anda.']);
            }
            $services = Layanan::whereIn('id_layanan', $input['layanan'])->where('status', 'aktif')
                ->whereIn('jenis_kendaraan', [$vehicle->jenis_kendaraan, 'semua'])->orderBy('id_layanan')->lockForUpdate()->get();
            if ($services->isEmpty() || $services->count() !== count($input['layanan'])) {
                throw ValidationException::withMessages(['layanan' => 'Pilih layanan aktif yang sesuai dengan kendaraan Anda.']);
            }
            $date = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $input['tanggal_servis'], config('servisa.booking_timezone'))->startOfMinute();
            if ($date->isPast()) {
                throw ValidationException::withMessages(['tanggal_servis' => 'Jadwal servis tidak boleh di masa lalu.']);
            }
            $quote = $input['jenis_servis'] === 'panggilan'
                ? app(CallLocationService::class)->quote((float) $input['latitude'], (float) $input['longitude']) : null;
            $fee = $quote ? self::cents((string) $quote['biaya_panggilan']) : 0;
            $total = $services->sum(fn ($service) => self::cents($service->harga)) + $fee;
            if ($total > 999999999999 || $services->contains(fn ($service) => self::cents($service->harga) < 0)) {
                throw ValidationException::withMessages(['layanan' => 'Biaya layanan tidak valid. Hubungi Servisa.']);
            }
            if ($input['jenis_servis'] === 'panggilan' && $fee <= 0) {
                throw ValidationException::withMessages(['jenis_servis' => 'Biaya panggilan belum tersedia.']);
            }
            do {
                $code = 'SV-'.now(config('servisa.booking_timezone'))->format('Ymd').'-'.strtoupper(Str::random(16));
            } while (Servis::where('kode_servis', $code)->exists());
            // A unique database index also protects concurrent inserts.
            $order = new Servis;
            $order->forceFill([
                'data_origin' => in_array($user->data_origin, ['demo', 'test', 'operational'], true) ? $user->data_origin : 'unknown',
                'kode_servis' => $code, 'id_pelanggan' => $user->id_user, 'id_kendaraan' => $vehicle->id_kendaraan,
                'jenis_servis' => $input['jenis_servis'], 'keluhan' => $input['keluhan'],
                'tanggal_servis' => $date->setTimezone(config('app.timezone')),
                'alamat_lokasi' => $quote ? $input['alamat_lokasi'].(! empty($input['detail_alamat']) ? ' — '.$input['detail_alamat'] : '') : null,
                'latitude' => $quote ? $input['latitude'] : null, 'longitude' => $quote ? $input['longitude'] : null,
                'jarak_km' => $quote['jarak_km'] ?? null, 'biaya_panggilan' => $this->decimal($fee),
                'total_biaya' => $this->decimal($total), 'status_servis' => 'menunggu', 'status_pembayaran' => 'belum_dibayar',
                'hasil_pemeriksaan' => null, 'catatan_mekanik' => null, 'tanggal_selesai' => null,
            ])->save();
            foreach ($services as $service) {
                $detail = $order->detailServis()->make();
                $detail->forceFill(['id_layanan' => $service->id_layanan, 'id_sparepart' => null,
                    'keterangan' => $service->nama_layanan, 'jumlah' => 1,
                    'harga_satuan' => $service->harga, 'subtotal' => $service->harga])->save();
            }
            $order->riwayatStatus()->make()->forceFill(['id_user' => $user->id_user, 'status' => 'menunggu',
                'catatan' => 'Pesanan servis dibuat oleh pelanggan.', 'waktu' => now()])->save();

            return $order;
        }, 3);
    }
}
