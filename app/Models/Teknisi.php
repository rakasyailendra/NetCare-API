<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Teknisi extends Model
{
    use HasFactory;

    protected $table = 'teknisi';

    protected $fillable = [
        'id_user',
        'kode_teknisi',
        'no_hp',
        'id_wilayah_default',
        'status_duty',
        'kuota_izin_tahunan',
    ];

    protected function casts(): array
    {
        return [
            'kuota_izin_tahunan' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user');
    }

    public function wilayahDefault(): BelongsTo
    {
        return $this->belongsTo(Wilayah::class, 'id_wilayah_default');
    }

    public function jadwalKerja(): HasMany
    {
        return $this->hasMany(JadwalKerja::class, 'id_teknisi');
    }

    public function absensi(): HasMany
    {
        return $this->hasMany(Absensi::class, 'id_teknisi');
    }

    public function pengajuanIzin(): HasMany
    {
        return $this->hasMany(PengajuanIzin::class, 'id_teknisi');
    }

    public function tiket(): HasMany
    {
        return $this->hasMany(Tiket::class, 'id_teknisi');
    }
}
