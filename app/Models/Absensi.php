<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Absensi extends Model
{
    use HasFactory;

    protected $table = 'absensi';

    protected $fillable = [
        'id_teknisi',
        'tanggal',
        'jam_masuk',
        'jam_keluar',
        'lat_masuk',
        'long_masuk',
        'akurasi_gps_masuk',
        'jarak_masuk_meter',
        'foto_masuk',
        'lat_keluar',
        'long_keluar',
        'akurasi_gps_keluar',
        'jarak_keluar_meter',
        'foto_keluar',
        'terindikasi_fake_gps',
        'terlambat_menit',
        'info_perangkat',
        'status_kehadiran',
        'status_verifikasi',
        'alasan_penolakan',
        'diverifikasi_oleh',
        'alasan_koreksi',
        'diubah_oleh',
        'waktu_perubahan',
    ];

    protected $appends = [
        'foto_masuk_url',
        'foto_keluar_url',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
            'jam_masuk' => 'datetime',
            'jam_keluar' => 'datetime',
            'waktu_perubahan' => 'datetime',
            'lat_masuk' => 'float',
            'long_masuk' => 'float',
            'akurasi_gps_masuk' => 'float',
            'jarak_masuk_meter' => 'integer',
            'lat_keluar' => 'float',
            'long_keluar' => 'float',
            'akurasi_gps_keluar' => 'float',
            'jarak_keluar_meter' => 'integer',
            'terindikasi_fake_gps' => 'boolean',
            'terlambat_menit' => 'integer',
        ];
    }

    public function getFotoMasukUrlAttribute(): ?string
    {
        return $this->foto_masuk ? url('/api/media/' . ltrim($this->foto_masuk, '/')) : null;
    }

    public function getFotoKeluarUrlAttribute(): ?string
    {
        return $this->foto_keluar ? url('/api/media/' . ltrim($this->foto_keluar, '/')) : null;
    }

    public function teknisi(): BelongsTo
    {
        return $this->belongsTo(Teknisi::class, 'id_teknisi');
    }

    public function verifikator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diverifikasi_oleh');
    }

    public function pengubah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diubah_oleh');
    }
}
