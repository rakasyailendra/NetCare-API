<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tiket;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function __construct(
        private readonly TicketService $ticketService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $baseQuery = Tiket::with(['pelanggan.user', 'pelanggan.wilayah', 'pelanggan.paket', 'teknisi.user'])
            ->orderByDesc('waktu_dibuat');

        $user = $request->user();
        if ($user->isPelanggan() && $user->pelanggan) {
            $baseQuery->where('id_pelanggan', $user->pelanggan->id);
        } elseif ($user->isTeknisi() && $user->teknisi) {
            $baseQuery->where('id_teknisi', $user->teknisi->id);
        }

        // Compute status counts before status filter
        $allForCounts = (clone $baseQuery)->get();
        $allForCounts->each(fn (Tiket $t) => $this->ticketService->enrichTicket($t));

        $counts = [
            'baru' => $allForCounts->where('status', 'baru')->count(),
            'ditugaskan' => $allForCounts->where('status', 'ditugaskan')->count(),
            'dikerjakan' => $allForCounts->where('status', 'dikerjakan')->count(),
            'selesai' => $allForCounts->where('status', 'selesai')->count(),
            'total' => $allForCounts->count(),
            'melewati_batas_respons' => $allForCounts
                ->where('status', 'baru')
                ->filter(fn (Tiket $t) => (int) $t->getAttribute('menunggu_menit') > 30)
                ->count(),
        ];

        $filtered = $allForCounts;
        if ($request->filled('status')) {
            $status = (string) $request->string('status');
            $filtered = $filtered->where('status', $status)->values();
        }
        if ($request->filled('jenis')) {
            $jenis = (string) $request->string('jenis');
            $filtered = $filtered->where('jenis', $jenis)->values();
        }
        if ($request->filled('prioritas')) {
            $prio = (string) $request->string('prioritas');
            $filtered = $filtered->where('prioritas', $prio)->values();
        }
        if ($request->filled('search')) {
            $q = mb_strtolower(trim((string) $request->string('search')));
            $filtered = $filtered->filter(function (Tiket $t) use ($q) {
                return str_contains(mb_strtolower($t->nomor_tiket), $q)
                    || str_contains(mb_strtolower($t->judul ?? ''), $q)
                    || str_contains(mb_strtolower($t->deskripsi ?? ''), $q)
                    || str_contains(mb_strtolower($t->pelanggan?->user?->nama ?? ''), $q)
                    || str_contains(mb_strtolower($t->pelanggan?->wilayah?->nama_wilayah ?? ''), $q);
            })->values();
        }

        return response()->json([
            'counts' => $counts,
            'data' => $filtered->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'jenis' => ['required', 'in:instalasi,perbaikan,relokasi,gangguan'],
            'judul' => ['nullable', 'string', 'max:160'],
            'prioritas' => ['nullable', 'in:tinggi,sedang,rendah'],
            'deskripsi' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $tiket = $this->ticketService->createFromCustomer($request->user(), $validated);
        $this->ticketService->enrichTicket($tiket);

        return response()->json([
            'message' => 'Laporan tiket berhasil dibuat.',
            'data' => $tiket,
        ], 201);
    }

    public function storeManual(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_pelanggan' => ['required', 'integer', 'exists:pelanggan,id'],
            'jenis' => ['required', 'in:instalasi,perbaikan,relokasi,gangguan'],
            'judul' => ['required', 'string', 'min:3', 'max:160'],
            'prioritas' => ['required', 'in:tinggi,sedang,rendah'],
            'deskripsi' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $tiket = $this->ticketService->createManual($request->user(), $validated);
        $this->ticketService->enrichTicket($tiket);

        return response()->json([
            'message' => 'Tiket manual berhasil dibuat.',
            'data' => $tiket,
        ], 201);
    }

    public function assign(Request $request, int $id): JsonResponse
    {
        $tiket = Tiket::findOrFail($id);

        $validated = $request->validate([
            'id_teknisi' => ['required', 'integer', 'exists:teknisi,id'],
        ]);

        $updated = $this->ticketService->assign($tiket, (int) $validated['id_teknisi'], $request->user());
        $this->ticketService->enrichTicket($updated);

        return response()->json([
            'message' => 'Tiket berhasil ditugaskan kepada teknisi.',
            'data' => $updated,
        ]);
    }

    public function start(Request $request, int $id): JsonResponse
    {
        $tiket = Tiket::findOrFail($id);
        $updated = $this->ticketService->start($tiket, $request->user());
        $this->ticketService->enrichTicket($updated);

        return response()->json([
            'message' => 'Pengerjaan tiket dimulai.',
            'data' => $updated,
        ]);
    }

    public function complete(Request $request, int $id): JsonResponse
    {
        $tiket = Tiket::findOrFail($id);

        $validated = $request->validate([
            'foto_bukti' => ['nullable', 'image', 'max:5120'],
            'catatan_penyelesaian' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->ticketService->complete(
            $tiket,
            $request->user(),
            $request->file('foto_bukti'),
            $validated['catatan_penyelesaian'] ?? null
        );
        $this->ticketService->enrichTicket($updated);

        return response()->json([
            'message' => 'Tiket berhasil diselesaikan.',
            'data' => $updated,
        ]);
    }
}
