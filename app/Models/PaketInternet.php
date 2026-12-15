<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaketInternet extends Model
{
    use HasFactory;

    protected $table = 'paket_internet';

    protected $fillable = [
        'nama_paket',
        'kecepatan_mbps',
        'harga',
    ];

    protected function casts(): array
    {
        return [
            'kecepatan_mbps' => 'integer',
            'harga' => 'float',
        ];
    }

    public function pelanggan(): HasMany
    {
        return $this->hasMany(Pelanggan::class, 'id_paket');
    }
}
