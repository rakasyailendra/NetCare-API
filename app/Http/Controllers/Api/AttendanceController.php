<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $result = $this->attendanceService->getAttendanceList(
            $request->only([
                'tanggal',
                'bulan',
                'wilayah_id',
                'shift_id',
                'status_kehadiran',
                'status_verifikasi',
                'id_teknisi',
                'search',
            ]),
            $request->user()
        );

        return response()->json($result);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
            'akurasi_gps' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'info_perangkat' => ['nullable', 'string', 'max:120'],
            'is_mock_location' => ['required'],
            'tipe' => ['nullable', 'in:masuk,keluar'],
            'foto' => ['nullable', 'image', 'max:5120'],
        ]);

        $absensi = $this->attendanceService->submitAttendance(
            $request->user(),
            $validated,
            $request->file('foto')
        );

        $tipeLabel = ($validated['tipe'] ?? 'masuk') === 'keluar' ? 'Absen keluar' : 'Absen masuk';

        return response()->json([
            'message' => "{$tipeLabel} berhasil dicatat menggunakan waktu server & GPS tervalidasi.",
            'data' => $absensi,
        ], 201);
    }

    public function verify(Request $request, int $id): JsonResponse
    {
        $absensi = Absensi::findOrFail($id);

        $validated = $request->validate([
            'status_verifikasi' => ['required', 'in:valid,ditolak'],
            'alasan_penolakan' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->attendanceService->verify(
            $absensi,
            $request->user(),
            $validated['status_verifikasi'],
            $validated['alasan_penolakan'] ?? null
        );

        return response()->json([
            'message' => 'Verifikasi absensi berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $absensi = Absensi::findOrFail($id);

        $validated = $request->validate([
            'status_kehadiran' => ['nullable', 'in:hadir,izin,sakit,alpha'],
            'status_verifikasi' => ['nullable', 'in:menunggu,valid,ditolak'],
            'jam_masuk' => ['nullable', 'date'],
            'jam_keluar' => ['nullable', 'date'],
            'alasan_koreksi' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $updated = $this->attendanceService->editRecap($absensi, $request->user(), $validated);

        return response()->json([
            'message' => 'Rekap absensi berhasil diperbarui dan dicatat ke audit log.',
            'data' => $updated,
        ]);
    }

    public function manualUpsert(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_teknisi' => ['required', 'integer', 'exists:teknisi,id'],
            'tanggal' => ['required', 'date'],
            'status_kehadiran' => ['required', 'in:hadir,izin,sakit,alpha'],
            'status_verifikasi' => ['nullable', 'in:menunggu,valid,ditolak'],
            'jam_masuk' => ['nullable', 'date'],
            'jam_keluar' => ['nullable', 'date'],
            'alasan_koreksi' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $updated = $this->attendanceService->manualUpsertRecap($request->user(), $validated);

        return response()->json([
            'message' => 'Status kehadiran berhasil diperbarui dan dicatat di riwayat audit.',
            'data' => $updated,
        ]);
    }

    public function export(Request $request): Response
    {
        $validated = $request->validate([
            'bulan' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'wilayah_id' => ['nullable', 'integer'],
            'include_summary' => ['nullable'],
            'include_gps' => ['nullable'],
            'format' => ['nullable', 'in:pdf,excel,csv'],
        ]);

        $result = $this->attendanceService->exportMonthly($validated);

        return response($result['content'], 200, [
            'Content-Type' => $result['mime'],
            'Content-Disposition' => 'attachment; filename="' . $result['filename'] . '"',
        ]);
    }
}
