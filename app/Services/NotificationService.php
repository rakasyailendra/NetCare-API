<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Notifikasi;
use App\Models\User;

class NotificationService
{
    public function sendToUser(
        int $targetUserId,
        string $tipe,
        string $judul,
        string $pesan,
        ?int $senderUserId = null,
        ?string $routeTujuan = null,
        ?string $refType = null,
        ?int $refId = null
    ): Notifikasi {
        return Notifikasi::create([
            'id_user_tujuan' => $targetUserId,
            'id_user_pengirim' => $senderUserId,
            'tipe' => $tipe,
            'judul' => $judul,
            'pesan' => $pesan,
            'route_tujuan' => $routeTujuan,
            'ref_type' => $refType,
            'ref_id' => $refId,
        ]);
    }

    public function sendToAdmins(
        string $tipe,
        string $judul,
        string $pesan,
        ?int $senderUserId = null,
        ?string $routeTujuan = null,
        ?string $refType = null,
        ?int $refId = null
    ): void {
        $adminIds = User::whereIn('role', ['superadmin', 'admin_operasional'])->pluck('id');
        foreach ($adminIds as $adminId) {
            if ($senderUserId !== null && (int) $adminId === $senderUserId) {
                continue;
            }
            $this->sendToUser(
                (int) $adminId,
                $tipe,
                $judul,
                $pesan,
                $senderUserId,
                $routeTujuan,
                $refType,
                $refId
            );
        }
    }

    /**
     * Direct instruction sent by Admin/Superadmin to a Technician or Customer.
     */
    public function sendInstruction(
        User $admin,
        int $targetUserId,
        string $judul,
        string $pesan,
        string $tipe = 'instruksi',
        ?string $routeTujuan = null
    ): Notifikasi {
        $target = User::findOrFail($targetUserId);

        $notif = $this->sendToUser(
            $target->id,
            $tipe,
            $judul,
            $pesan,
            $admin->id,
            $routeTujuan
        );

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'send_instruction',
            'auditable_type' => Notifikasi::class,
            'auditable_id' => $notif->id,
            'old_values' => null,
            'new_values' => [
                'penerima' => $target->nama,
                'role' => $target->role,
                'tipe' => $tipe,
                'judul' => $judul,
            ],
            'reason' => $pesan,
        ]);

        return $notif->load(['penerima', 'pengirim']);
    }
}
