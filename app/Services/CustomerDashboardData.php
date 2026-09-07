<?php

namespace App\Services;

/** Presentation fixtures only. Replace this service with customer-scoped queries later. */
class CustomerDashboardData
{
    public function get(): array
    {
        return [
            'isDemo' => true,
            'navigation' => [
                ['beranda', 'house', 'Beranda'], ['pesan-servis', 'calendar-plus', 'Pesan Servis'],
                ['pesanan', 'clipboard-list', 'Pesanan Saya'], ['kendaraan', 'car-front', 'Kendaraan Saya'],
                ['pembayaran', 'credit-card', 'Pembayaran'], ['riwayat', 'history', 'Riwayat Servis'],
                ['notifikasi', 'bell', 'Notifikasi'], ['profil', 'user', 'Profil'],
            ],
            'stats' => [
                ['icon' => 'wrench', 'label' => 'Servis Aktif', 'value' => '1', 'caption' => 'Sedang berlangsung'],
                ['icon' => 'car-front', 'label' => 'Kendaraan Saya', 'value' => '2', 'caption' => 'Total kendaraan'],
                ['icon' => 'calendar-days', 'label' => 'Jadwal Berikutnya', 'value' => '7 Sep 2026', 'caption' => '15:00 WIB'],
                ['icon' => 'receipt-text', 'label' => 'Total Pembayaran', 'value' => 'Rp 320.000', 'caption' => 'Bulan ini'],
            ],
            'activeOrder' => [
                'service' => 'Ganti Oli & General Check', 'vehicle' => 'Toyota Avanza', 'plate' => 'B 1234 XYZ',
                'date' => '7 Sep 2026', 'time' => '15:00 WIB', 'address' => 'Jl. Melati No. 12, Jakarta Selatan',
                'status' => 'Mekanik Dalam Perjalanan', 'currentStep' => 2,
            ],
            'steps' => [
                ['clipboard-check', 'Pesanan Dibuat'], ['user-cog', 'Mekanik Ditugaskan'],
                ['car-front', 'Dalam Perjalanan'], ['map-pin', 'Tiba di Lokasi'],
                ['wrench', 'Servis Berlangsung'], ['circle-check', 'Selesai'],
            ],
            'vehicles' => [
                ['brand' => 'TOYOTA', 'name' => 'Toyota Avanza', 'plate' => 'B 1234 XYZ', 'detail' => '2022 · 1.5 G'],
                ['brand' => 'HONDA', 'name' => 'Honda Brio', 'plate' => 'B 5678 ABC', 'detail' => '2021 · 1.2 E'],
            ],
            'services' => [
                ['slug' => 'ganti-oli', 'icon' => 'droplet', 'name' => 'Ganti Oli'],
                ['slug' => 'tune-up', 'icon' => 'settings', 'name' => 'Tune Up'],
                ['slug' => 'servis-mesin', 'icon' => 'wrench', 'name' => 'Servis Mesin'],
                ['slug' => 'rem', 'icon' => 'disc-3', 'name' => 'Rem & Kaki-kaki'],
                ['slug' => 'aki', 'icon' => 'battery-charging', 'name' => 'Aki'],
                ['slug' => 'ban', 'icon' => 'circle-dot', 'name' => 'Ban'],
            ],
            'serviceHistory' => [
                ['service' => 'Tune Up', 'vehicle' => 'Honda Brio', 'plate' => 'B 5678 ABC', 'date' => '12 Agu 2026', 'price' => 'Rp 450.000', 'status' => 'Selesai'],
                ['service' => 'Ganti Oli', 'vehicle' => 'Toyota Avanza', 'plate' => 'B 1234 XYZ', 'date' => '3 Jun 2026', 'price' => 'Rp 320.000', 'status' => 'Selesai'],
            ],
            'notifications' => [
                ['icon' => 'car-front', 'title' => 'Mekanik sedang dalam perjalanan', 'description' => 'Pesanan #SV-20260907-001', 'time' => '5 menit lalu', 'success' => false],
                ['icon' => 'badge-check', 'title' => 'Pembayaran berhasil', 'description' => 'Pesanan #SV-20260812-003', 'time' => '3 hari lalu', 'success' => true],
                ['icon' => 'calendar-days', 'title' => 'Pengingat servis rutin', 'description' => 'Saatnya servis kendaraan Anda', 'time' => '1 minggu lalu', 'success' => false],
            ],
        ];
    }
}
