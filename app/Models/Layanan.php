<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Layanan extends Model
{
    protected $table = 'layanan';

    protected $primaryKey = 'id_layanan';

    protected function casts(): array
    {
        return [
            'harga' => 'decimal:2',
        ];
    }

    public function detailServis(): HasMany
    {
        return $this->hasMany(DetailServis::class, 'id_layanan', 'id_layanan');
    }
}
