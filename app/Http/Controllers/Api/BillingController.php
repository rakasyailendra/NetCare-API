<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaketInternet;
use App\Models\Tagihan;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService
    ) {}

    public function bills(Request $request): JsonResponse
    {
        $query = Tagihan::with(['pelanggan.user', 'pelanggan.paket', 'pelanggan.wilayah', 'transaksi'])
            ->orderByDesc('periode')
            ->orderByDesc('id');

        $user = $request->user();
        if ($user->isPelanggan() && $user->pelanggan) {
            $query->where('id_pelanggan', $user->pelanggan->id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('periode')) {
            $query->where('periode', $request->string('periode'));
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }

    public function pay(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_tagihan' => ['required', 'integer', 'exists:tagihan,id'],
            'metode_bayar' => ['required', 'string', 'max:50'],
            'jumlah_bayar' => ['nullable', 'numeric', 'min:0'],
        ]);

        $result = $this->paymentService->pay($request->user(), $validated);

        return response()->json([
            'message' => 'Pembayaran berhasil diproses dan status tagihan otomatis Lunas.',
            'data' => $result,
        ], 201);
    }

    public function createBill(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_pelanggan' => ['required', 'integer', 'exists:pelanggan,id'],
            'periode' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'jatuh_tempo' => ['required', 'date'],
            'jumlah' => ['nullable', 'numeric', 'min:0'],
        ]);

        $bill = $this->paymentService->createBill($request->user(), $validated);

        return response()->json([
            'message' => 'Tagihan baru berhasil diterbitkan dan notifikasi dikirim ke pelanggan.',
            'data' => $bill,
        ], 201);
    }

    public function packages(): JsonResponse
    {
        return response()->json([
            'data' => PaketInternet::orderBy('harga')->get(),
        ]);
    }
}
