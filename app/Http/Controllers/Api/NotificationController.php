<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use App\Models\User;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = Notifikasi::with('pengirim')
            ->where('id_user_tujuan', $user->id)
            ->orderByDesc('created_at')
            ->limit(40)
            ->get();

        $unreadCount = Notifikasi::where('id_user_tujuan', $user->id)
            ->whereNull('dibaca_pada')
            ->count();

        return response()->json([
            'unread_count' => $unreadCount,
            'data' => $items,
        ]);
    }

    public function markRead(Request $request, int $id): JsonResponse
    {
        $notif = Notifikasi::where('id', $id)
            ->where('id_user_tujuan', $request->user()->id)
            ->firstOrFail();

        if (! $notif->dibaca_pada) {
            $notif->update(['dibaca_pada' => Carbon::now()]);
        }

        return response()->json([
            'message' => 'Notifikasi ditandai dibaca.',
            'data' => $notif->fresh('pengirim'),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        Notifikasi::where('id_user_tujuan', $request->user()->id)
            ->whereNull('dibaca_pada')
            ->update(['dibaca_pada' => Carbon::now()]);

        return response()->json([
            'message' => 'Seluruh notifikasi ditandai sudah dibaca.',
        ]);
    }

    public function sendInstruction(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_user_tujuan' => ['required', 'integer', 'exists:users,id'],
            'tipe' => ['nullable', 'in:instruksi,absensi,izin,tiket,paket,pembayaran'],
            'judul' => ['required', 'string', 'min:3', 'max:180'],
            'pesan' => ['required', 'string', 'min:5', 'max:1000'],
            'route_tujuan' => ['nullable', 'string', 'max:120'],
        ]);

        $notif = $this->notificationService->sendInstruction(
            $request->user(),
            (int) $validated['id_user_tujuan'],
            $validated['judul'],
            $validated['pesan'],
            $validated['tipe'] ?? 'instruksi',
            $validated['route_tujuan'] ?? null
        );

        return response()->json([
            'message' => 'Instruksi berhasil dikirim ke ' . ($notif->penerima?->nama ?? 'pengguna') . '.',
            'data' => $notif,
        ], 201);
    }

    public function recipients(): JsonResponse
    {
        $users = User::with(['teknisi.wilayahDefault', 'pelanggan.wilayah', 'pelanggan.paket'])
            ->whereIn('role', ['teknisi', 'pelanggan'])
            ->orderBy('role')
            ->orderBy('nama')
            ->get()
            ->map(function (User $u) {
                $subtitle = $u->role === 'teknisi'
                    ? (($u->teknisi?->kode_teknisi ?? '-') . ' · ' . ($u->teknisi?->status_duty ?? 'off_duty') . ' · ' . ($u->teknisi?->wilayahDefault?->nama_wilayah ?? '-'))
                    : (($u->pelanggan?->paket?->nama_paket ?? '-') . ' · ' . ($u->pelanggan?->wilayah?->nama_wilayah ?? '-'));
                return [
                    'id' => $u->id,
                    'nama' => $u->nama,
                    'email' => $u->email,
                    'role' => $u->role,
                    'subtitle' => $subtitle,
                ];
            });

        return response()->json(['data' => $users]);
    }
}
