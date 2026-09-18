<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notifikasi extends Model
{
    protected $table = 'notifikasi';

    protected $primaryKey = 'id_notifikasi';

    protected $guarded = [];

    public function getIconAttribute(): string
    {
        return match ($this->tipe) {
            'menunggu' => 'calendar-plus',
            'diterima' => 'clipboard-check',
            'mekanik_ditugaskan' => 'user-cog',
            'menuju_lokasi' => 'truck',
            'tiba_di_lokasi' => 'map-pin',
            'pemeriksaan' => 'search',
            'dalam_perbaikan' => 'wrench',
            'selesai_servis', 'selesai' => 'circle-check',
            'tagihan' => 'receipt-text',
            'pembayaran' => 'credit-card',
            'dibatalkan' => 'x',
            default => 'bell',
        };
    }

    protected function casts(): array
    {
        return ['dibaca_at' => 'datetime'];
    }
}
