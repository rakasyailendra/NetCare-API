<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\JadwalKerja;
use App\Models\PengajuanIzin;
use App\Services\LeaveService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeaveRequestController extends Controller
{
    public function __construct(
        private readonly LeaveService $leaveService
    ) {}

    private function enrichLeave(PengajuanIzin $leave): PengajuanIzin
    {
        $start = Carbon::parse($leave->tgl_mulai);
        $end = Carbon::parse($leave->tgl_selesai);
        $durasi = (int) $start->diffInDays($end) + 1;

        $kuotaTotal = $leave->teknisi?->kuota_izin_tahunan ?? 12;
        $terpakai = PengajuanIzin::where('id_teknisi', $leave->id_teknisi)
            ->where('status', 'disetujui')
            ->whereYear('tgl_mulai', $start->year)
            ->get()
            ->sum(fn (PengajuanIzin $item) => Carbon::parse($item->tgl_mulai)->diffInDays(Carbon::parse($item->tgl_selesai)) + 1);
        $sisaKuota = max(0, $kuotaTotal - (int) $terpakai);

        $jadwal = JadwalKerja::with(['wilayah', 'shift'])
            ->where('id_teknisi', $leave->id_teknisi)
            ->whereDate('tanggal', '>=', $start->toDateString())
            ->whereDate('tanggal', '<=', $end->toDateString())
            ->first();

        $wilayahNama = $jadwal?->wilayah?->nama_wilayah ?? $leave->teknisi?->wilayahDefault?->nama_wilayah ?? 'Umum';
        $shiftNama = $jadwal?->shift?->nama_shift ?? 'Shift Pagi';

        $tglRange = $start->isSameDay($end)
            ? $start->translatedFormat('j M')
            : $start->format('j') . '–' . $end->translatedFormat('j M');
        $dampak = "{$wilayahNama} kekurangan 1 teknisi {$shiftNama} pada {$tglRange}. Setelah disetujui, cari pengganti di Shift & Jadwal.";

        $leave->setAttribute('durasi_hari', $durasi);
        $leave->setAttribute('kuota_total', $kuotaTotal);
        $leave->setAttribute('sisa_kuota_izin', $sisaKuota);
        $leave->setAttribute('wilayah_nama', $wilayahNama);
        $leave->setAttribute('shift_nama', $shiftNama);
        $leave->setAttribute('dampak_jadwal', $dampak);

        return $leave;
    }

    public function index(Request $request): JsonResponse
    {
        $baseQuery = PengajuanIzin::with(['teknisi.user', 'teknisi.wilayahDefault', 'pemroses'])
            ->orderByDesc('created_at');

        $user = $request->user();
        if ($user->isTeknisi() && $user->teknisi) {
            $baseQuery->where('id_teknisi', $user->teknisi->id);
        }

        if ($request->filled('bulan') && preg_match('/^\d{4}-\d{2}$/', (string) $request->string('bulan'))) {
            [$y, $m] = explode('-', (string) $request->string('bulan'));
            $baseQuery->whereYear('tgl_mulai', (int) $y)->whereMonth('tgl_mulai', (int) $m);
        }

        $all = $baseQuery->get()->each(fn (PengajuanIzin $l) => $this->enrichLeave($l));

        $counts = [
            'menunggu' => $all->where('status', 'menunggu')->count(),
            'disetujui' => $all->where('status', 'disetujui')->count(),
            'ditolak' => $all->where('status', 'ditolak')->count(),
            'total' => $all->count(),
        ];

        $recentProcessed = PengajuanIzin::with(['teknisi.user', 'teknisi.wilayahDefault', 'pemroses'])
            ->whereIn('status', ['disetujui', 'ditolak'])
            ->when($user->isTeknisi() && $user->teknisi, fn ($q) => $q->where('id_teknisi', $user->teknisi->id))
            ->orderByDesc('updated_at')
            ->limit(6)
            ->get()
            ->each(fn (PengajuanIzin $l) => $this->enrichLeave($l));

        $filtered = $all;
        if ($request->filled('status')) {
            $status = (string) $request->string('status');
            $filtered = $filtered->where('status', $status)->values();
        }

        return response()->json([
            'counts' => $counts,
            'diproses_terbaru' => $recentProcessed,
            'data' => $filtered->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'jenis' => ['required', 'in:izin,sakit'],
            'tgl_mulai' => ['required', 'date'],
            'tgl_selesai' => ['required', 'date', 'after_or_equal:tgl_mulai'],
            'alasan' => ['required', 'string', 'max:1000'],
            'lampiran' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $leave = $this->leaveService->create($request->user(), $validated, $request->file('lampiran'));
        $this->enrichLeave($leave);

        return response()->json([
            'message' => 'Pengajuan izin/sakit berhasil dikirim.',
            'data' => $leave,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $leave = PengajuanIzin::findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', 'in:disetujui,ditolak'],
            'alasan_penolakan' => ['nullable', 'string', 'max:500'],
            'izinkan_ajukan_ulang' => ['nullable', 'boolean'],
        ]);

        $updated = $this->leaveService->process(
            $leave,
            $request->user(),
            $validated['status'],
            $validated['alasan_penolakan'] ?? null,
            (bool) ($validated['izinkan_ajukan_ulang'] ?? true)
        );
        $this->enrichLeave($updated);

        return response()->json([
            'message' => 'Pengajuan izin berhasil diproses.',
            'data' => $updated,
        ]);
    }
}
