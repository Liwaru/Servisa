<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenugasanMekanik extends Model
{
    public function scopeActive(Builder $query): void
    {
        $query->where('status', '!=', 'selesai')->whereHas('servis', fn ($servis) => $servis->active());
    }

    protected $table = 'penugasan_mekanik';

    protected $primaryKey = 'id_penugasan';

    protected function casts(): array
    {
        return [
            'tanggal_ditugaskan' => 'datetime',
            'tanggal_selesai' => 'datetime',
        ];
    }

    public function servis(): BelongsTo
    {
        return $this->belongsTo(Servis::class, 'id_servis', 'id_servis');
    }

    public function mekanik(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_mekanik', 'id_user');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_admin', 'id_user');
    }
}
