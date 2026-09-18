<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pembayaran extends Model
{
    protected $table = 'pembayaran';

    protected $primaryKey = 'id_pembayaran';

    protected function casts(): array
    {
        return [
            'tanggal_bayar' => 'datetime',
            'jumlah' => 'decimal:2',
            'is_simulation' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function attempts()
    {
        return $this->hasMany(MidtransPaymentAttempt::class, 'id_pembayaran', 'id_pembayaran')->orderByDesc('id');
    }

    public function invoiceAvailable(): bool
    {
        return $this->status === 'berhasil' && (! $this->midtrans_order_id || $this->verified_at !== null);
    }

    public function servis(): BelongsTo
    {
        return $this->belongsTo(Servis::class, 'id_servis', 'id_servis');
    }

    public function penerima(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_penerima', 'id_user');
    }
}
