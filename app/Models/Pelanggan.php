<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pelanggan extends Model
{
    use HasFactory;

    protected $table = 'pelanggan';

    protected $fillable = [
        'id_user',
        'alamat',
        'latitude',
        'longitude',
        'id_wilayah',
        'id_paket',
        'status_langganan',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user');
    }

    public function wilayah(): BelongsTo
    {
        return $this->belongsTo(Wilayah::class, 'id_wilayah');
    }

    public function paket(): BelongsTo
    {
        return $this->belongsTo(PaketInternet::class, 'id_paket');
    }

    public function tiket(): HasMany
    {
        return $this->hasMany(Tiket::class, 'id_pelanggan');
    }

    public function tagihan(): HasMany
    {
        return $this->hasMany(Tagihan::class, 'id_pelanggan');
    }

    public function pengajuanPaket(): HasMany
    {
        return $this->hasMany(PengajuanPaket::class, 'id_pelanggan');
    }
}
