<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kendaraan extends Model
{
    protected $table = 'kendaraan';

    protected $primaryKey = 'id_kendaraan';

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pelanggan', 'id_user');
    }

    public function servis(): HasMany
    {
        return $this->hasMany(Servis::class, 'id_kendaraan', 'id_kendaraan');
    }
}
