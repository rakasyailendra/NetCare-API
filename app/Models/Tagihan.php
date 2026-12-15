<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tagihan extends Model
{
    use HasFactory;

    protected $table = 'tagihan';

    protected $fillable = [
        'id_pelanggan',
        'periode',
        'jumlah',
        'tanggal_terbit',
        'jatuh_tempo',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'jumlah' => 'float',
            'tanggal_terbit' => 'date:Y-m-d',
            'jatuh_tempo' => 'date:Y-m-d',
        ];
    }

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class, 'id_pelanggan');
    }

    public function transaksi(): HasMany
    {
        return $this->hasMany(Transaksi::class, 'id_tagihan');
    }
}
