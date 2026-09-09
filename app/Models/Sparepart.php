<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sparepart extends Model
{
    protected $table = 'sparepart';

    protected $primaryKey = 'id_sparepart';

    protected function casts(): array
    {
        return [
            'harga' => 'decimal:2',
            'stok' => 'integer',
        ];
    }

    public function detailServis(): HasMany
    {
        return $this->hasMany(DetailServis::class, 'id_sparepart', 'id_sparepart');
    }
}
