<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MidtransPaymentAttempt extends Model
{
    protected $guarded = [];

    protected $hidden = ['snap_token', 'response'];

    protected function casts(): array
    {
        return ['jumlah' => 'decimal:2', 'response' => 'array', 'verified_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function pembayaran()
    {
        return $this->belongsTo(Pembayaran::class, 'id_pembayaran', 'id_pembayaran');
    }
}
