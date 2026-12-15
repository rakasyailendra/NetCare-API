<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PengajuanIzin extends Model
{
    use HasFactory;

    protected $table = 'pengajuan_izin';

    protected $fillable = [
        'id_teknisi',
        'jenis',
        'tgl_mulai',
        'tgl_selesai',
        'alasan',
        'lampiran',
        'lampiran_nama',
        'lampiran_ukuran',
        'status',
        'alasan_penolakan',
        'izinkan_ajukan_ulang',
        'diproses_oleh',
    ];

    protected $appends = [
        'lampiran_url',
    ];

    protected function casts(): array
    {
        return [
            'tgl_mulai' => 'date:Y-m-d',
            'tgl_selesai' => 'date:Y-m-d',
            'lampiran_ukuran' => 'integer',
            'izinkan_ajukan_ulang' => 'boolean',
        ];
    }

    public function getLampiranUrlAttribute(): ?string
    {
        return $this->lampiran ? url('/api/media/' . ltrim($this->lampiran, '/')) : null;
    }

    public function teknisi(): BelongsTo
    {
        return $this->belongsTo(Teknisi::class, 'id_teknisi');
    }

    public function pemroses(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diproses_oleh');
    }
}
