<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PaketInternet;
use App\Models\PengajuanPaket;
use App\Models\Tagihan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PackageRequestService
{
    public function __construct(
        private readonly TicketService $ticketService,
        private readonly NotificationService $notificationService
    ) {}

    public function createFromCustomer(User $user, array $data): PengajuanPaket
    {
        $pelanggan = $user->pelanggan?->load('paket');
        if (! $pelanggan) {
            throw new HttpException(403, 'Akun Anda tidak terhubung dengan profil pelanggan.');
        }

        $paketBaru = PaketInternet::findOrFail((int) $data['id_paket_baru']);
        $paketLama = $pelanggan->paket;

        if ($paketLama && $paketLama->id === $paketBaru->id) {
            throw ValidationException::withMessages([
                'id_paket_baru' => ['Anda saat ini sudah berlangganan paket ' . $paketBaru->nama_paket . '.'],
            ]);
        }

        $existingPending = PengajuanPaket::where('id_pelanggan', $pelanggan->id)
            ->where('status', 'menunggu')
            ->exists();
        if ($existingPending) {
            throw ValidationException::withMessages([
                'id_paket_baru' => ['Anda masih memiliki pengajuan paket yang menunggu persetujuan Admin.'],
            ]);
        }

        $tipe = 'pasang_baru';
        if ($paketLama) {
            if ((float) $paketBaru->harga > (float) $paketLama->harga) {
                $tipe = 'upgrade';
            } elseif ((float) $paketBaru->harga < (float) $paketLama->harga) {
                $tipe = 'downgrade';
            } else {
                $tipe = 'ganti_paket';
            }
        }

        $requestModel = PengajuanPaket::create([
            'id_pelanggan' => $pelanggan->id,
            'id_paket_lama' => $paketLama?->id,
            'id_paket_baru' => $paketBaru->id,
            'tipe' => $tipe,
            'catatan' => ! empty($data['catatan']) ? trim((string) $data['catatan']) : null,
            'status' => 'menunggu',
        ]);

        $this->notificationService->sendToAdmins(
            'paket',
            'Pengajuan Paket Baru — ' . $user->nama,
            "{$user->nama} mengajukan {$tipe} paket ke {$paketBaru->nama_paket} ({$paketBaru->kecepatan_mbps} Mbps).",
            $user->id,
            '/admin/package-requests',
            PengajuanPaket::class,
            $requestModel->id
        );

        return $requestModel->load([
            'pelanggan.user',
            'pelanggan.wilayah',
            'paketLama',
            'paketBaru',
            'pemroses',
            'tiketInstalasi',
        ]);
    }

    /**
     * Approve or reject customer package request.
     * When approved: updates customer's package, optionally creates installation ticket & bill, and notifies customer.
     */
    public function process(
        PengajuanPaket $req,
        User $admin,
        string $status,
        ?string $alasanPenolakan = null,
        bool $buatTiket = true,
        bool $buatTagihan = true
    ): PengajuanPaket {
        if ($req->status !== 'menunggu') {
            throw ValidationException::withMessages([
                'status' => ['Pengajuan paket ini sudah diproses sebelumnya.'],
            ]);
        }

        if ($status === 'ditolak' && empty(trim((string) $alasanPenolakan))) {
            throw ValidationException::withMessages([
                'alasan_penolakan' => ['Alasan penolakan wajib diisi ketika menolak pengajuan paket.'],
            ]);
        }

        return DB::transaction(function () use ($req, $admin, $status, $alasanPenolakan, $buatTiket, $buatTagihan) {
            $req->load(['pelanggan.user', 'paketLama', 'paketBaru']);
            $pelanggan = $req->pelanggan;
            $paketBaru = $req->paketBaru;
            $old = $req->only(['status', 'alasan_penolakan', 'diproses_oleh']);

            $tiketId = null;
            if ($status === 'disetujui') {
                // 1. Update active customer package
                $pelanggan->update([
                    'id_paket' => $paketBaru->id,
                    'status_langganan' => $pelanggan->status_langganan === 'berhenti'
                        ? 'aktif'
                        : $pelanggan->status_langganan,
                ]);

                // 2. Optionally auto-create installation/upgrade ticket for Admin to assign to On-Duty Teknisi
                if ($buatTiket) {
                    $tiket = $this->ticketService->createManual($admin, [
                        'id_pelanggan' => $pelanggan->id,
                        'jenis' => 'instalasi',
                        'judul' => ucfirst($req->tipe) . ' Paket ke ' . $paketBaru->nama_paket,
                        'prioritas' => 'sedang',
                        'deskripsi' => 'Penyesuaian/instalasi layanan ke paket ' . $paketBaru->nama_paket
                            . ' (' . $paketBaru->kecepatan_mbps . ' Mbps).'
                            . ($req->catatan ? ' Catatan pelanggan: ' . $req->catatan : ''),
                    ]);
                    $tiketId = $tiket->id;
                }

                // 3. Optionally issue new bill for new package rate if none unpaid for current period
                if ($buatTagihan) {
                    $now = Carbon::now();
                    $periode = $now->format('Y-m');
                    $existingUnpaid = Tagihan::where('id_pelanggan', $pelanggan->id)
                        ->where('periode', $periode)
                        ->where('status', 'belum_bayar')
                        ->first();

                    if ($existingUnpaid) {
                        $existingUnpaid->update(['jumlah' => $paketBaru->harga]);
                    } else {
                        Tagihan::create([
                            'id_pelanggan' => $pelanggan->id,
                            'periode' => $now->copy()->addMonth()->format('Y-m'),
                            'jumlah' => $paketBaru->harga,
                            'jatuh_tempo' => $now->copy()->addMonth()->day(10)->toDateString(),
                            'status' => 'belum_bayar',
                        ]);
                    }
                }
            }

            $req->update([
                'status' => $status,
                'alasan_penolakan' => $status === 'ditolak' ? $alasanPenolakan : null,
                'diproses_oleh' => $admin->id,
                'id_tiket_instalasi' => $tiketId,
            ]);

            AuditLog::create([
                'user_id' => $admin->id,
                'action' => 'process_package_request',
                'auditable_type' => PengajuanPaket::class,
                'auditable_id' => $req->id,
                'old_values' => $old,
                'new_values' => $req->only(['status', 'alasan_penolakan', 'diproses_oleh', 'id_tiket_instalasi']),
                'reason' => $status === 'disetujui'
                    ? "Disetujui {$req->tipe} paket ke {$paketBaru->nama_paket}"
                    : $alasanPenolakan,
            ]);

            if ($pelanggan?->id_user) {
                $this->notificationService->sendToUser(
                    $pelanggan->id_user,
                    'paket',
                    $status === 'disetujui'
                        ? 'Pengajuan Paket Disetujui!'
                        : 'Pengajuan Paket Ditolak',
                    $status === 'disetujui'
                        ? "Paket Anda telah diperbarui ke {$paketBaru->nama_paket} ({$paketBaru->kecepatan_mbps} Mbps)."
                            . ($tiketId ? ' Tiket instalasi telah dibuat untuk teknisi kami.' : '')
                        : "Pengajuan paket {$paketBaru->nama_paket} ditolak: {$alasanPenolakan}",
                    $admin->id,
                    'paket',
                    PengajuanPaket::class,
                    $req->id
                );
            }

            return $req->fresh([
                'pelanggan.user',
                'pelanggan.wilayah',
                'paketLama',
                'paketBaru',
                'pemroses',
                'tiketInstalasi',
            ]);
        });
    }
}
