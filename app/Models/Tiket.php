<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tiket extends Model
{
    use HasFactory;

    protected $table = 'tiket';

    protected $fillable = [
        'nomor_tiket',
        'id_pelanggan',
        'id_teknisi',
        'jenis',
        'judul',
        'prioritas',
        'sla_target_menit',
        'deskripsi',
        'status',
        'waktu_dibuat',
        'waktu_ditugaskan',
        'waktu_mulai',
        'waktu_selesai',
        'foto_bukti',
        'catatan_penyelesaian',
    ];

    protected $appends = [
        'foto_bukti_url',
    ];

    protected function casts(): array
    {
        return [
            'waktu_dibuat' => 'datetime',
            'waktu_ditugaskan' => 'datetime',
            'waktu_mulai' => 'datetime',
            'waktu_selesai' => 'datetime',
            'sla_target_menit' => 'integer',
        ];
    }

    public function getFotoBuktiUrlAttribute(): ?string
    {
        return $this->foto_bukti ? url('/api/media/' . ltrim($this->foto_bukti, '/')) : null;
    }

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class, 'id_pelanggan');
    }

    public function teknisi(): BelongsTo
    {
        return $this->belongsTo(Teknisi::class, 'id_teknisi');
    }
}
