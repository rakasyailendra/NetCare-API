<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PengajuanPaket;
use App\Services\PackageRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PackageRequestController extends Controller
{
    public function __construct(
        private readonly PackageRequestService $packageRequestService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $base = PengajuanPaket::with([
            'pelanggan.user',
            'pelanggan.wilayah',
            'paketLama',
            'paketBaru',
            'pemroses',
            'tiketInstalasi',
        ])->orderByDesc('created_at');

        $user = $request->user();
        if ($user->isPelanggan() && $user->pelanggan) {
            $base->where('id_pelanggan', $user->pelanggan->id);
        }

        $all = (clone $base)->get();
        $counts = [
            'menunggu' => $all->where('status', 'menunggu')->count(),
            'disetujui' => $all->where('status', 'disetujui')->count(),
            'ditolak' => $all->where('status', 'ditolak')->count(),
            'total' => $all->count(),
        ];

        $filtered = $all;
        if ($request->filled('status')) {
            $status = (string) $request->string('status');
            $filtered = $filtered->where('status', $status)->values();
        }

        return response()->json([
            'counts' => $counts,
            'data' => $filtered->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_paket_baru' => ['required', 'integer', 'exists:paket_internet,id'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $created = $this->packageRequestService->createFromCustomer($request->user(), $validated);

        return response()->json([
            'message' => 'Pengajuan paket internet berhasil dikirim ke Admin.',
            'data' => $created,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $reqModel = PengajuanPaket::findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', 'in:disetujui,ditolak'],
            'alasan_penolakan' => ['nullable', 'string', 'max:500'],
            'buat_tiket' => ['nullable', 'boolean'],
            'buat_tagihan' => ['nullable', 'boolean'],
        ]);

        $updated = $this->packageRequestService->process(
            $reqModel,
            $request->user(),
            $validated['status'],
            $validated['alasan_penolakan'] ?? null,
            (bool) ($validated['buat_tiket'] ?? true),
            (bool) ($validated['buat_tagihan'] ?? true)
        );

        return response()->json([
            'message' => $validated['status'] === 'disetujui'
                ? 'Pengajuan paket disetujui & layanan pelanggan otomatis diperbarui.'
                : 'Pengajuan paket ditolak.',
            'data' => $updated,
        ]);
    }
}
