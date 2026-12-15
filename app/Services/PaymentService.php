<?php

namespace App\Services;

use App\Models\Pelanggan;
use App\Models\Tagihan;
use App\Models\Transaksi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PaymentService
{
    public function __construct(
        private readonly NotificationService $notificationService
    ) {}

    /**
     * Create a new bill for a customer (issued by Admin/Superadmin).
     */
    public function createBill(User $admin, array $data): Tagihan
    {
        $pelanggan = Pelanggan::with(['user', 'paket'])->findOrFail((int) $data['id_pelanggan']);
        $jumlah = isset($data['jumlah']) && $data['jumlah'] !== null
            ? (float) $data['jumlah']
            : (float) ($pelanggan->paket?->harga ?? 235000);

        $tagihan = Tagihan::create([
            'id_pelanggan' => $pelanggan->id,
            'periode' => $data['periode'],
            'jumlah' => $jumlah,
            'jatuh_tempo' => $data['jatuh_tempo'],
            'status' => 'belum_bayar',
        ]);

        if ($pelanggan->id_user) {
            $nominalFmt = 'Rp ' . number_format($jumlah, 0, ',', '.');
            $this->notificationService->sendToUser(
                $pelanggan->id_user,
                'pembayaran',
                "Tagihan Baru Periode {$tagihan->periode}",
                "Tagihan internet sebesar {$nominalFmt} telah diterbitkan (jatuh tempo {$tagihan->jatuh_tempo->format('Y-m-d')}).",
                $admin->id,
                'tagihan',
                Tagihan::class,
                $tagihan->id
            );
        }

        return $tagihan->load(['pelanggan.user', 'pelanggan.paket', 'pelanggan.wilayah', 'transaksi']);
    }
    /**
     * KF-13: Record payment transaction and atomically update bill status to lunas.
     */
    public function pay(User $user, array $data): array
    {
        return DB::transaction(function () use ($user, $data) {
            $tagihan = Tagihan::with('pelanggan.user', 'pelanggan.paket')
                ->lockForUpdate()
                ->findOrFail($data['id_tagihan']);

            if ($user->isPelanggan()) {
                if (! $user->pelanggan || $tagihan->id_pelanggan !== $user->pelanggan->id) {
                    throw new HttpException(403, 'Anda tidak berwenang membayar tagihan milik pelanggan lain.');
                }
            }

            if ($tagihan->status === 'lunas') {
                throw ValidationException::withMessages([
                    'id_tagihan' => ['Tagihan ini sudah berstatus lunas.'],
                ]);
            }

            $jumlahBayar = isset($data['jumlah_bayar']) ? (float) $data['jumlah_bayar'] : (float) $tagihan->jumlah;
            if ($jumlahBayar < (float) $tagihan->jumlah) {
                throw ValidationException::withMessages([
                    'jumlah_bayar' => ['Jumlah pembayaran kurang dari nominal tagihan.'],
                ]);
            }

            $transaksi = Transaksi::create([
                'id_tagihan' => $tagihan->id,
                'metode_bayar' => $data['metode_bayar'],
                'jumlah_bayar' => $jumlahBayar,
                'waktu_bayar' => Carbon::now(),
                'status' => 'sukses',
            ]);

            $tagihan->update([
                'status' => 'lunas',
            ]);

            // If customer no longer has any unpaid bills, restore subscription status to aktif
            $pelanggan = $tagihan->pelanggan;
            if ($pelanggan && $pelanggan->status_langganan === 'tunggakan') {
                $stillUnpaid = Tagihan::where('id_pelanggan', $pelanggan->id)
                    ->where('status', 'belum_bayar')
                    ->exists();
                if (! $stillUnpaid) {
                    $pelanggan->update(['status_langganan' => 'aktif']);
                }
            }

            $freshBill = $tagihan->fresh(['pelanggan.user', 'pelanggan.paket', 'transaksi']);
            $nominalFmt = 'Rp ' . number_format($jumlahBayar, 0, ',', '.');
            $this->notificationService->sendToAdmins(
                'pembayaran',
                'Pembayaran Lunas — ' . ($freshBill->pelanggan?->user?->nama ?? 'Pelanggan'),
                "Tagihan periode {$freshBill->periode} sebesar {$nominalFmt} telah dibayar via {$data['metode_bayar']}.",
                $user->id,
                '/admin/finance',
                Tagihan::class,
                $freshBill->id
            );

            return [
                'transaksi' => $transaksi->fresh('tagihan'),
                'tagihan' => $freshBill,
            ];
        });
    }
}
