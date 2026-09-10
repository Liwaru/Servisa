<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Servis extends Model
{
    protected $table = 'servis';

    protected $primaryKey = 'id_servis';

    protected function casts(): array
    {
        return [
            'tanggal_servis' => 'datetime',
            'tanggal_selesai' => 'datetime',
            'total_biaya' => 'decimal:2',
            'biaya_panggilan' => 'decimal:2',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'jarak_km' => 'decimal:2',
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNotIn('status_servis', ['selesai', 'dibatalkan']);
    }

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pelanggan', 'id_user');
    }

    public function kendaraan(): BelongsTo
    {
        return $this->belongsTo(Kendaraan::class, 'id_kendaraan', 'id_kendaraan');
    }

    public function detailServis(): HasMany
    {
        return $this->hasMany(DetailServis::class, 'id_servis', 'id_servis');
    }

    public function pembayaran(): HasOne
    {
        return $this->hasOne(Pembayaran::class, 'id_servis', 'id_servis');
    }

    public function penugasanMekanik(): HasMany
    {
        return $this->hasMany(PenugasanMekanik::class, 'id_servis', 'id_servis');
    }

    public function riwayatStatus(): HasMany
    {
        return $this->hasMany(RiwayatStatus::class, 'id_servis', 'id_servis');
    }
}
