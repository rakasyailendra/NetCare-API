<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Pelanggan;
use App\Models\Tiket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TicketService
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
        private readonly NotificationService $notificationService
    ) {}

    private function defaultSlaByPriority(string $prioritas): int
    {
        return match ($prioritas) {
            'tinggi' => 30,
            'rendah' => 60,
            default => 45,
        };
    }

    private function defaultTitleByJenis(string $jenis): string
    {
        return match ($jenis) {
            'gangguan' => 'Internet mati total',
            'perbaikan' => 'Internet lambat / redaman tinggi',
            'relokasi' => 'Pindah lokasi modem',
            'instalasi' => 'Instalasi baru',
            default => 'Laporan layanan',
        };
    }

    private function generateNomorTiket(Carbon $now): string
    {
        $prefix = 'TKT-' . $now->format('ym') . '-';
        $count = Tiket::where('nomor_tiket', 'like', $prefix . '%')->count();
        $seq = str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
        $candidate = $prefix . $seq;
        while (Tiket::where('nomor_tiket', $candidate)->exists()) {
            $candidate = $prefix . strtoupper(Str::random(4));
        }
        return $candidate;
    }

    public function createFromCustomer(User $user, array $data): Tiket
    {
        $pelanggan = $user->pelanggan;
        if (! $pelanggan) {
            throw new HttpException(403, 'Akun Anda tidak terhubung dengan profil pelanggan.');
        }

        $now = Carbon::now();
        $jenis = $data['jenis'] ?? 'gangguan';
        $prioritas = $data['prioritas'] ?? ($jenis === 'gangguan' ? 'tinggi' : 'sedang');
        $judul = ! empty($data['judul']) ? trim((string) $data['judul']) : $this->defaultTitleByJenis($jenis);

        $tiket = Tiket::create([
            'nomor_tiket' => $this->generateNomorTiket($now),
            'id_pelanggan' => $pelanggan->id,
            'id_teknisi' => null,
            'jenis' => $jenis,
            'judul' => $judul,
            'prioritas' => $prioritas,
            'sla_target_menit' => $this->defaultSlaByPriority($prioritas),
            'deskripsi' => $data['deskripsi'],
            'status' => 'baru',
            'waktu_dibuat' => $now,
        ]);

        $loaded = $tiket->load(['pelanggan.user', 'pelanggan.wilayah', 'pelanggan.paket']);

        $this->notificationService->sendToAdmins(
            'tiket',
            "Tiket Baru {$tiket->nomor_tiket} — {$user->nama}",
            "[{$tiket->jenis}] {$tiket->judul} ({$loaded->pelanggan?->wilayah?->nama_wilayah}). Siap ditugaskan ke teknisi on-duty.",
            $user->id,
            '/admin/tickets',
            Tiket::class,
            $tiket->id
        );

        return $loaded;
    }

    /**
     * Create a manual ticket from Admin Dashboard on behalf of a customer.
     */
    public function createManual(User $admin, array $data): Tiket
    {
        $pelanggan = Pelanggan::findOrFail((int) $data['id_pelanggan']);
        $now = Carbon::now();
        $jenis = $data['jenis'] ?? 'gangguan';
        $prioritas = $data['prioritas'] ?? 'sedang';
        $judul = ! empty($data['judul']) ? trim((string) $data['judul']) : $this->defaultTitleByJenis($jenis);

        $tiket = Tiket::create([
            'nomor_tiket' => $this->generateNomorTiket($now),
            'id_pelanggan' => $pelanggan->id,
            'id_teknisi' => null,
            'jenis' => $jenis,
            'judul' => $judul,
            'prioritas' => $prioritas,
            'sla_target_menit' => $this->defaultSlaByPriority($prioritas),
            'deskripsi' => $data['deskripsi'],
            'status' => 'baru',
            'waktu_dibuat' => $now,
        ]);

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'create_manual_ticket',
            'auditable_type' => Tiket::class,
            'auditable_id' => $tiket->id,
            'old_values' => null,
            'new_values' => $tiket->only(['nomor_tiket', 'id_pelanggan', 'jenis', 'judul', 'prioritas']),
            'reason' => 'Pembuatan tiket manual oleh ' . $admin->nama,
        ]);

        return $tiket->load(['pelanggan.user', 'pelanggan.wilayah', 'pelanggan.paket']);
    }

    /**
     * KF-06: Assign ticket ONLY to an On-Duty technician today.
     */
    public function assign(Tiket $tiket, int $idTeknisi, User $admin): Tiket
    {
        if (! $this->attendanceService->isOnDuty($idTeknisi)) {
            throw ValidationException::withMessages([
                'id_teknisi' => ['Teknisi tidak berstatus Hadir / On-Duty hari ini dan tidak dapat ditugaskan.'],
            ]);
        }

        return DB::transaction(function () use ($tiket, $idTeknisi, $admin) {
            $old = $tiket->only(['id_teknisi', 'status', 'waktu_ditugaskan']);

            $tiket->update([
                'id_teknisi' => $idTeknisi,
                'status' => 'ditugaskan',
                'waktu_ditugaskan' => Carbon::now(),
            ]);

            AuditLog::create([
                'user_id' => $admin->id,
                'action' => 'assign_ticket',
                'auditable_type' => Tiket::class,
                'auditable_id' => $tiket->id,
                'old_values' => $old,
                'new_values' => $tiket->only(['id_teknisi', 'status', 'waktu_ditugaskan']),
                'reason' => 'Penugasan tiket ' . $tiket->nomor_tiket,
            ]);

            $fresh = $tiket->fresh(['pelanggan.user', 'pelanggan.wilayah', 'pelanggan.paket', 'teknisi.user']);

            if ($fresh->teknisi?->id_user) {
                $this->notificationService->sendToUser(
                    $fresh->teknisi->id_user,
                    'tiket',
                    "Penugasan Tiket {$fresh->nomor_tiket}",
                    "Anda ditugaskan menangani [{$fresh->jenis}] {$fresh->judul} milik {$fresh->pelanggan?->user?->nama} ({$fresh->pelanggan?->wilayah?->nama_wilayah}).",
                    $admin->id,
                    'tiket',
                    Tiket::class,
                    $fresh->id
                );
            }
            if ($fresh->pelanggan?->id_user) {
                $this->notificationService->sendToUser(
                    $fresh->pelanggan->id_user,
                    'tiket',
                    "Teknisi Ditugaskan — {$fresh->nomor_tiket}",
                    "Tiket Anda ({$fresh->judul}) telah ditugaskan kepada teknisi {$fresh->teknisi?->user?->nama}.",
                    $admin->id,
                    'tiket',
                    Tiket::class,
                    $fresh->id
                );
            }

            return $fresh;
        });
    }

    public function start(Tiket $tiket, User $user): Tiket
    {
        $teknisi = $user->teknisi;
        if (! $teknisi || $tiket->id_teknisi !== $teknisi->id) {
            throw new HttpException(403, 'Anda tidak ditugaskan pada tiket ini.');
        }

        if ($tiket->status !== 'ditugaskan') {
            throw ValidationException::withMessages([
                'status' => ['Tiket hanya dapat dimulai dari status ditugaskan.'],
            ]);
        }

        $tiket->update([
            'status' => 'dikerjakan',
            'waktu_mulai' => Carbon::now(),
        ]);

        $fresh = $tiket->fresh(['pelanggan.user', 'pelanggan.wilayah', 'pelanggan.paket', 'teknisi.user']);

        if ($fresh->pelanggan?->id_user) {
            $this->notificationService->sendToUser(
                $fresh->pelanggan->id_user,
                'tiket',
                "Tiket {$fresh->nomor_tiket} Sedang Dikerjakan",
                "Teknisi {$user->nama} sedang mengerjakan laporan Anda ({$fresh->judul}).",
                $user->id,
                'tiket',
                Tiket::class,
                $fresh->id
            );
        }

        $this->notificationService->sendToAdmins(
            'tiket',
            "Tiket {$fresh->nomor_tiket} Mulai Dikerjakan",
            "Teknisi {$user->nama} mulai mengerjakan tiket {$fresh->nomor_tiket}.",
            $user->id,
            '/admin/tickets',
            Tiket::class,
            $fresh->id
        );

        return $fresh;
    }

    public function complete(Tiket $tiket, User $user, ?UploadedFile $fotoBukti = null, ?string $catatanPenyelesaian = null): Tiket
    {
        $teknisi = $user->teknisi;
        if (! $teknisi || $tiket->id_teknisi !== $teknisi->id) {
            throw new HttpException(403, 'Anda tidak ditugaskan pada tiket ini.');
        }

        if (! in_array($tiket->status, ['ditugaskan', 'dikerjakan'], true)) {
            throw ValidationException::withMessages([
                'status' => ['Tiket tidak dalam status pengerjaan yang dapat diselesaikan.'],
            ]);
        }

        $fotoPath = $fotoBukti ? $fotoBukti->store('tiket_bukti', 'public') : $tiket->foto_bukti;
        $now = Carbon::now();

        $tiket->update([
            'status' => 'selesai',
            'waktu_mulai' => $tiket->waktu_mulai ?? $now,
            'waktu_selesai' => $now,
            'foto_bukti' => $fotoPath,
            'catatan_penyelesaian' => $catatanPenyelesaian !== null && trim($catatanPenyelesaian) !== ''
                ? trim($catatanPenyelesaian)
                : $tiket->catatan_penyelesaian,
        ]);

        $fresh = $tiket->fresh(['pelanggan.user', 'pelanggan.wilayah', 'pelanggan.paket', 'teknisi.user']);

        if ($fresh->pelanggan?->id_user) {
            $this->notificationService->sendToUser(
                $fresh->pelanggan->id_user,
                'tiket',
                "Tiket {$fresh->nomor_tiket} Selesai!",
                "Teknisi {$user->nama} telah menyelesaikan tiket Anda." . ($fresh->catatan_penyelesaian ? " Catatan: {$fresh->catatan_penyelesaian}" : ''),
                $user->id,
                'tiket',
                Tiket::class,
                $fresh->id
            );
        }

        $this->notificationService->sendToAdmins(
            'tiket',
            "Tiket {$fresh->nomor_tiket} Diselesaikan",
            "Teknisi {$user->nama} menyelesaikan tiket {$fresh->nomor_tiket} ({$fresh->pelanggan?->user?->nama}).",
            $user->id,
            '/admin/tickets',
            Tiket::class,
            $fresh->id
        );

        return $fresh;
    }

    /**
     * Enrich ticket with elapsed waiting minutes, SLA status, response/resolution time, and timeline.
     */
    public function enrichTicket(Tiket $t): Tiket
    {
        $now = Carbon::now();
        $slaTarget = $t->sla_target_menit ?? 45;

        $menungguMenit = 0;
        if ($t->waktu_dibuat) {
            $endWait = $t->waktu_mulai ?? ($t->status === 'selesai' ? $t->waktu_selesai : $now);
            $menungguMenit = (int) max(0, $t->waktu_dibuat->diffInMinutes($endWait, false));
        }

        $responseMenit = null;
        if ($t->waktu_dibuat && $t->waktu_mulai) {
            $base = $t->waktu_ditugaskan ?? $t->waktu_dibuat;
            $responseMenit = (int) max(0, $base->diffInMinutes($t->waktu_mulai, false));
        }

        $resolutionMenit = null;
        if ($t->waktu_mulai && $t->waktu_selesai) {
            $resolutionMenit = (int) max(0, $t->waktu_mulai->diffInMinutes($t->waktu_selesai, false));
        }

        $slaBreached = $responseMenit !== null
            ? $responseMenit > $slaTarget
            : ($t->status === 'baru' && $menungguMenit > 30);

        $timeline = [];
        if ($t->waktu_dibuat) {
            $timeline[] = [
                'tahap' => 'Tiket Dibuat',
                'waktu' => $t->waktu_dibuat->toIso8601String(),
                'aktor' => $t->pelanggan?->user?->nama ?? 'Pelanggan',
                'status' => 'done',
            ];
        }
        if ($t->waktu_ditugaskan) {
            $timeline[] = [
                'tahap' => 'Ditugaskan ke Teknisi',
                'waktu' => $t->waktu_ditugaskan->toIso8601String(),
                'aktor' => $t->teknisi?->user?->nama ?? 'Teknisi',
                'status' => 'done',
            ];
        }
        if ($t->waktu_mulai) {
            $timeline[] = [
                'tahap' => 'Mulai Dikerjakan',
                'waktu' => $t->waktu_mulai->toIso8601String(),
                'aktor' => $t->teknisi?->user?->nama ?? 'Teknisi',
                'status' => 'done',
            ];
        }
        if ($t->waktu_selesai) {
            $timeline[] = [
                'tahap' => 'Selesai & Bukti Diunggah',
                'waktu' => $t->waktu_selesai->toIso8601String(),
                'aktor' => $t->teknisi?->user?->nama ?? 'Teknisi',
                'status' => 'done',
            ];
        }

        $t->setAttribute('menunggu_menit', $menungguMenit);
        $t->setAttribute('response_time_menit', $responseMenit);
        $t->setAttribute('resolution_time_menit', $resolutionMenit);
        $t->setAttribute('sla_breached', $slaBreached);
        $t->setAttribute('riwayat', $timeline);

        return $t;
    }
}
