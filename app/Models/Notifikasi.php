<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notifikasi extends Model
{
    use HasFactory;

    protected $table = 'notifikasi';

    protected $fillable = [
        'id_user_tujuan',
        'id_user_pengirim',
        'tipe',
        'judul',
        'pesan',
        'route_tujuan',
        'ref_type',
        'ref_id',
        'dibaca_pada',
    ];

    protected function casts(): array
    {
        return [
            'dibaca_pada' => 'datetime',
        ];
    }

    public function penerima(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user_tujuan');
    }

    public function pengirim(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user_pengirim');
    }
}
