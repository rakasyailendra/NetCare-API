<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\JadwalKerja;
use App\Models\PengajuanIzin;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = JadwalKerja::with(['teknisi.user', 'teknisi.wilayahDefault', 'shift', 'wilayah'])
            ->orderBy('tanggal')
            ->orderBy('id_shift');

        $user = $request->user();
        if ($user->isTeknisi() && $user->teknisi) {
            $query->where('id_teknisi', $user->teknisi->id);
        }

        if ($request->filled('tanggal')) {
            $query->whereDate('tanggal', $request->string('tanggal'));
        }
        if ($request->filled('start_date')) {
            $query->whereDate('tanggal', '>=', $request->string('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('tanggal', '<=', $request->string('end_date'));
        }
        if ($request->filled('id_teknisi')) {
            $query->where('id_teknisi', $request->integer('id_teknisi'));
        }
        if ($request->filled('wilayah_id')) {
            $query->where('id_wilayah', $request->integer('wilayah_id'));
        }

        $schedules = $query->get();

        // Detect double-shift conflicts (more than 1 shift per technician per day)
        $conflicts = [];
        $grouped = $schedules->groupBy(fn (JadwalKerja $j) => $j->id_teknisi . '|' . $j->tanggal->toDateString());
        foreach ($grouped as $key => $items) {
            if ($items->count() > 1) {
                $first = $items->first();
                $shiftNames = $items->map(fn ($i) => $i->shift?->nama_shift ?? 'Shift')->implode(' dan ');
                $conflicts[] = [
                    'id_teknisi' => $first->id_teknisi,
                    'nama_teknisi' => $first->teknisi?->user?->nama ?? ('Teknisi #' . $first->id_teknisi),
                    'tanggal' => $first->tanggal->toDateString(),
                    'shifts' => $shiftNames,
                    'schedule_ids' => $items->pluck('id')->values(),
                ];
            }
        }

        // Include approved leaves overlapping the requested range so the weekly grid shows Izin/Sakit cells
        $leavesQuery = PengajuanIzin::with('teknisi.user')
            ->where('status', 'disetujui');
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $start = (string) $request->string('start_date');
            $end = (string) $request->string('end_date');
            $leavesQuery->whereDate('tgl_mulai', '<=', $end)
                ->whereDate('tgl_selesai', '>=', $start);
        }
        if ($user->isTeknisi() && $user->teknisi) {
            $leavesQuery->where('id_teknisi', $user->teknisi->id);
        }

        return response()->json([
            'data' => $schedules,
            'leaves' => $leavesQuery->get(),
            'conflicts' => $conflicts,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_teknisi' => ['required', 'exists:teknisi,id'],
            'id_shift' => ['required', 'exists:shift,id'],
            'id_wilayah' => ['required', 'exists:wilayah,id'],
            'tanggal' => ['required', 'date'],
        ]);

        // Satu teknisi hanya boleh punya satu shift per hari (KF-03 & Figma Image 8)
        $conflict = JadwalKerja::where('id_teknisi', $validated['id_teknisi'])
            ->whereDate('tanggal', $validated['tanggal'])
            ->exists();

        if ($conflict) {
            return response()->json([
                'message' => 'Jadwal bentrok: teknisi sudah memiliki jadwal shift pada tanggal tersebut. Satu teknisi hanya boleh punya satu shift per hari.',
                'errors' => [
                    'id_shift' => ['Jadwal bentrok untuk teknisi pada tanggal yang sama.'],
                ],
            ], 422);
        }

        $jadwal = JadwalKerja::create($validated);

        return response()->json([
            'message' => 'Jadwal kerja berhasil ditambahkan.',
            'data' => $jadwal->load(['teknisi.user', 'shift', 'wilayah']),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $jadwal = JadwalKerja::findOrFail($id);

        $validated = $request->validate([
            'id_teknisi' => ['sometimes', 'required', 'exists:teknisi,id'],
            'id_shift' => ['sometimes', 'required', 'exists:shift,id'],
            'id_wilayah' => ['sometimes', 'required', 'exists:wilayah,id'],
            'tanggal' => ['sometimes', 'required', 'date'],
        ]);

        $idTeknisi = $validated['id_teknisi'] ?? $jadwal->id_teknisi;
        $tanggal = $validated['tanggal'] ?? $jadwal->tanggal->toDateString();

        $conflict = JadwalKerja::where('id', '!=', $jadwal->id)
            ->where('id_teknisi', $idTeknisi)
            ->whereDate('tanggal', $tanggal)
            ->exists();

        if ($conflict) {
            return response()->json([
                'message' => 'Jadwal bentrok: teknisi sudah memiliki jadwal pada tanggal tersebut.',
                'errors' => [
                    'id_shift' => ['Jadwal bentrok untuk teknisi pada tanggal yang sama.'],
                ],
            ], 422);
        }

        $jadwal->update($validated);

        return response()->json([
            'message' => 'Jadwal kerja berhasil diperbarui.',
            'data' => $jadwal->fresh(['teknisi.user', 'shift', 'wilayah']),
        ]);
    }

    public function copyPreviousWeek(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'week_start' => ['required', 'date'],
        ]);

        $targetStart = Carbon::parse($validated['week_start'])->startOfDay();
        $prevStart = $targetStart->copy()->subDays(7);
        $prevEnd = $prevStart->copy()->addDays(6);

        $sourceSchedules = JadwalKerja::whereDate('tanggal', '>=', $prevStart->toDateString())
            ->whereDate('tanggal', '<=', $prevEnd->toDateString())
            ->get();

        if ($sourceSchedules->isEmpty()) {
            return response()->json([
                'message' => 'Tidak ada jadwal pada minggu sebelumnya untuk disalin.',
                'copied' => 0,
            ], 404);
        }

        $copied = 0;
        foreach ($sourceSchedules as $src) {
            $newDate = $src->tanggal->copy()->addDays(7)->toDateString();
            $exists = JadwalKerja::where('id_teknisi', $src->id_teknisi)
                ->whereDate('tanggal', $newDate)
                ->exists();
            if (! $exists) {
                JadwalKerja::create([
                    'id_teknisi' => $src->id_teknisi,
                    'id_shift' => $src->id_shift,
                    'id_wilayah' => $src->id_wilayah,
                    'tanggal' => $newDate,
                ]);
                $copied++;
            }
        }

        return response()->json([
            'message' => "{$copied} jadwal berhasil disalin dari minggu sebelumnya.",
            'copied' => $copied,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $jadwal = JadwalKerja::findOrFail($id);
        $jadwal->delete();

        return response()->json(['message' => 'Jadwal kerja berhasil dihapus.']);
    }
}
