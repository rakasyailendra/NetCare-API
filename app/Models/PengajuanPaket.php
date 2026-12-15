<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PengajuanPaket extends Model
{
    use HasFactory;

    protected $table = 'pengajuan_paket';

    protected $fillable = [
        'id_pelanggan',
        'id_paket_lama',
        'id_paket_baru',
        'tipe',
        'catatan',
        'status',
        'alasan_penolakan',
        'diproses_oleh',
        'id_tiket_instalasi',
    ];

    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(Pelanggan::class, 'id_pelanggan');
    }

    public function paketLama(): BelongsTo
    {
        return $this->belongsTo(PaketInternet::class, 'id_paket_lama');
    }

    public function paketBaru(): BelongsTo
    {
        return $this->belongsTo(PaketInternet::class, 'id_paket_baru');
    }

    public function pemroses(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diproses_oleh');
    }

    public function tiketInstalasi(): BelongsTo
    {
        return $this->belongsTo(Tiket::class, 'id_tiket_instalasi');
    }
}
