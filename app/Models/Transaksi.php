<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaksi extends Model
{
    use HasFactory;

    protected $table = 'transaksi';

    protected $fillable = [
        'id_tagihan',
        'metode_bayar',
        'jumlah_bayar',
        'waktu_bayar',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_bayar' => 'float',
            'waktu_bayar' => 'datetime',
        ];
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(Tagihan::class, 'id_tagihan');
    }
}
