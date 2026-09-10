<?php

namespace App\Support;

use Carbon\CarbonInterface;

class OrderDisplay
{
    public static function status(?string $status): string
    {
        return [
            'menunggu' => 'Menunggu Konfirmasi', 'diterima' => 'Pesanan Diterima',
            'mekanik_ditugaskan' => 'Mekanik Ditugaskan', 'menuju_lokasi' => 'Mekanik Dalam Perjalanan',
            'tiba_di_lokasi' => 'Mekanik Tiba', 'pemeriksaan' => 'Pemeriksaan',
            'dalam_perbaikan' => 'Servis Berlangsung', 'selesai_servis' => 'Servis Selesai',
            'selesai' => 'Selesai', 'dibatalkan' => 'Dibatalkan',
        ][$status] ?? 'Status Belum Tersedia';
    }

    public static function payment(?string $status): string
    {
        return ['belum_dibayar' => 'Belum Dibayar', 'sudah_dibayar' => 'Sudah Dibayar',
            'menunggu' => 'Menunggu Pembayaran', 'berhasil' => 'Berhasil', 'gagal' => 'Gagal'][$status] ?? 'Status Belum Tersedia';
    }

    public static function money(int|float|string|null $amount): string
    {
        return 'Rp '.number_format((float) $amount, (float) $amount == floor((float) $amount) ? 0 : 2, ',', '.');
    }

    public static function date(?CarbonInterface $date): string
    {
        return $date ? $date->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y · H:i').' WIB' : '-';
    }

    public static function kind(string $kind): string
    {
        return $kind === 'panggilan' ? 'Panggilan Mekanik' : 'Datang ke Bengkel';
    }
}
