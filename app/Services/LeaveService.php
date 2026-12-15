<?php

namespace App\Services;

use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\PengajuanIzin;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class LeaveService
{
    public function __construct(
        private readonly NotificationService $notificationService
    ) {}

    public function create(User $user, array $data, ?UploadedFile $lampiran = null): PengajuanIzin
    {
        $teknisi = $user->teknisi;
        if (! $teknisi) {
            throw new HttpException(403, 'Akun Anda tidak terhubung dengan profil teknisi.');
        }

        $lampiranPath = null;
        $lampiranNama = null;
        $lampiranUkuran = null;
        if ($lampiran) {
            $lampiranPath = $lampiran->store('izin', 'public');
            $lampiranNama = $lampiran->getClientOriginalName();
            $lampiranUkuran = $lampiran->getSize();
        }

        $leave = PengajuanIzin::create([
            'id_teknisi' => $teknisi->id,
            'jenis' => $data['jenis'],
            'tgl_mulai' => $data['tgl_mulai'],
            'tgl_selesai' => $data['tgl_selesai'],
            'alasan' => $data['alasan'],
            'lampiran' => $lampiranPath,
            'lampiran_nama' => $lampiranNama,
            'lampiran_ukuran' => $lampiranUkuran,
            'status' => 'menunggu',
            'izinkan_ajukan_ulang' => true,
        ]);

        $loaded = $leave->load(['teknisi.user', 'teknisi.wilayahDefault']);

        $this->notificationService->sendToAdmins(
            'izin',
            'Pengajuan ' . ucfirst($leave->jenis) . ' — ' . $user->nama,
            "{$user->nama} mengajukan {$leave->jenis} ({$leave->tgl_mulai->format('Y-m-d')} s/d {$leave->tgl_selesai->format('Y-m-d')}): {$leave->alasan}",
            $user->id,
            '/admin/leaves',
            PengajuanIzin::class,
            $leave->id
        );

        return $loaded;
    }

    /**
     * KF-07: Approve or reject leave request.
     * When approved, automatically updates attendance recap for the date range to izin/sakit.
     */
    public function process(
        PengajuanIzin $leave,
        User $admin,
        string $status,
        ?string $alasanPenolakan = null,
        bool $izinkanAjukanUlang = true
    ): PengajuanIzin {
        if ($status === 'ditolak' && empty(trim((string) $alasanPenolakan))) {
            throw ValidationException::withMessages([
                'alasan_penolakan' => ['Alasan penolakan wajib diisi ketika menolak pengajuan izin.'],
            ]);
        }

        return DB::transaction(function () use ($leave, $admin, $status, $alasanPenolakan, $izinkanAjukanUlang) {
            $old = $leave->only(['status', 'alasan_penolakan', 'diproses_oleh']);

            $leave->update([
                'status' => $status,
                'alasan_penolakan' => $status === 'ditolak' ? $alasanPenolakan : null,
                'izinkan_ajukan_ulang' => $status === 'ditolak' ? $izinkanAjukanUlang : true,
                'diproses_oleh' => $admin->id,
            ]);

            if ($status === 'disetujui') {
                $period = CarbonPeriod::create($leave->tgl_mulai, $leave->tgl_selesai);
                $todayStr = Carbon::today()->toDateString();

                foreach ($period as $date) {
                    $dateStr = $date->toDateString();
                    Absensi::updateOrCreate(
                        [
                            'id_teknisi' => $leave->id_teknisi,
                            'tanggal' => $dateStr,
                        ],
                        [
                            'status_kehadiran' => $leave->jenis, // izin or sakit
                            'status_verifikasi' => 'valid',
                            'diverifikasi_oleh' => $admin->id,
                            'alasan_koreksi' => 'Otomatis dari persetujuan pengajuan ' . $leave->jenis . ' #' . $leave->id,
                            'diubah_oleh' => $admin->id,
                            'waktu_perubahan' => Carbon::now(),
                        ]
                    );

                    if ($dateStr === $todayStr) {
                        $leave->teknisi()->update(['status_duty' => 'off_duty']);
                    }
                }
            }

            AuditLog::create([
                'user_id' => $admin->id,
                'action' => 'process_leave_request',
                'auditable_type' => PengajuanIzin::class,
                'auditable_id' => $leave->id,
                'old_values' => $old,
                'new_values' => $leave->only(['status', 'alasan_penolakan', 'izinkan_ajukan_ulang', 'diproses_oleh']),
                'reason' => $alasanPenolakan ?? 'Persetujuan pengajuan ' . $leave->jenis,
            ]);

            $fresh = $leave->fresh(['teknisi.user', 'teknisi.wilayahDefault', 'pemroses']);

            if ($fresh->teknisi?->id_user) {
                $this->notificationService->sendToUser(
                    $fresh->teknisi->id_user,
                    'izin',
                    $status === 'disetujui'
                        ? 'Pengajuan ' . ucfirst($fresh->jenis) . ' Disetujui'
                        : 'Pengajuan ' . ucfirst($fresh->jenis) . ' Ditolak',
                    $status === 'disetujui'
                        ? "Pengajuan {$fresh->jenis} ({$fresh->tgl_mulai->format('Y-m-d')} s/d {$fresh->tgl_selesai->format('Y-m-d')}) disetujui oleh {$admin->nama}. Rekap absensi otomatis diperbarui."
                        : "Pengajuan {$fresh->jenis} ditolak oleh {$admin->nama}: {$alasanPenolakan}",
                    $admin->id,
                    'izin',
                    PengajuanIzin::class,
                    $fresh->id
                );
            }

            return $fresh;
        });
    }
}
