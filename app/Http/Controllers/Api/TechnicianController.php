<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\JadwalKerja;
use App\Models\Teknisi;
use App\Models\Tiket;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TechnicianController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService
    ) {}

    public function available(Request $request): JsonResponse
    {
        $today = Carbon::today()->toDateString();
        $technicians = Teknisi::with(['user', 'wilayahDefault'])->get();

        // Optional reference coordinates (from ticket customer or explicit lat/lng)
        $refLat = $request->filled('lat') ? (float) $request->query('lat') : null;
        $refLng = $request->filled('lng') ? (float) $request->query('lng') : null;
        if ($request->filled('ticket_id')) {
            $ticket = Tiket::with('pelanggan.wilayah')->find((int) $request->query('ticket_id'));
            if ($ticket?->pelanggan) {
                $refLat = $ticket->pelanggan->latitude ?? $ticket->pelanggan->wilayah?->latitude;
                $refLng = $ticket->pelanggan->longitude ?? $ticket->pelanggan->wilayah?->longitude;
            }
        }

        $data = $technicians->map(function (Teknisi $tek) use ($today, $refLat, $refLng) {
            $absensiHariIni = Absensi::where('id_teknisi', $tek->id)
                ->whereDate('tanggal', $today)
                ->first();

            $latestAbsensi = $absensiHariIni ?? Absensi::where('id_teknisi', $tek->id)
                ->whereNotNull('lat_masuk')
                ->orderByDesc('tanggal')
                ->first();

            $jadwalHariIni = JadwalKerja::with(['wilayah', 'shift'])
                ->where('id_teknisi', $tek->id)
                ->whereDate('tanggal', $today)
                ->first();

            $lat = $latestAbsensi?->lat_keluar ?? $latestAbsensi?->lat_masuk ?? $jadwalHariIni?->wilayah?->latitude ?? $tek->wilayahDefault?->latitude;
            $lng = $latestAbsensi?->long_keluar ?? $latestAbsensi?->long_masuk ?? $jadwalHariIni?->wilayah?->longitude ?? $tek->wilayahDefault?->longitude;

            $isOnDuty = $this->attendanceService->isOnDuty($tek->id);
            $activeTickets = Tiket::where('id_teknisi', $tek->id)
                ->whereIn('status', ['ditugaskan', 'dikerjakan'])
                ->count();

            $jarakKm = null;
            if ($refLat !== null && $refLng !== null && $lat !== null && $lng !== null) {
                $meters = AttendanceService::calculateDistanceMeters((float) $lat, (float) $lng, (float) $refLat, (float) $refLng);
                $jarakKm = round($meters / 1000, 1);
            }

            $alasanTidakTersedia = null;
            if (! $isOnDuty) {
                $statusKeh = $absensiHariIni?->status_kehadiran;
                if ($statusKeh === 'alpha') {
                    $alasanTidakTersedia = 'Alpha hari ini';
                } elseif ($statusKeh === 'izin') {
                    $alasanTidakTersedia = 'Sedang izin hari ini';
                } elseif ($statusKeh === 'sakit') {
                    $alasanTidakTersedia = 'Sedang sakit hari ini';
                } elseif ($absensiHariIni?->jam_keluar !== null) {
                    $alasanTidakTersedia = 'Sudah absen keluar';
                } elseif ($absensiHariIni?->status_verifikasi === 'ditolak') {
                    $alasanTidakTersedia = 'Absensi hari ini ditolak';
                } elseif ($jadwalHariIni?->shift) {
                    $alasanTidakTersedia = $jadwalHariIni->shift->nama_shift . ' belum dimulai';
                } else {
                    $alasanTidakTersedia = 'Belum absen masuk (Off-duty)';
                }
            }

            return [
                'id' => $tek->id,
                'id_user' => $tek->id_user,
                'kode_teknisi' => $tek->kode_teknisi ?? ('TK-' . str_pad((string) $tek->id, 3, '0', STR_PAD_LEFT)),
                'nama' => $tek->user?->nama ?? '-',
                'email' => $tek->user?->email ?? '-',
                'no_hp' => $tek->no_hp,
                'status_duty' => $tek->status_duty,
                'is_on_duty_today' => $isOnDuty,
                'tiket_aktif_count' => $activeTickets,
                'jarak_km' => $jarakKm,
                'terdekat' => false,
                'alasan_tidak_tersedia' => $alasanTidakTersedia,
                'absensi_hari_ini' => $absensiHariIni,
                'jadwal_hari_ini' => $jadwalHariIni,
                'wilayah_default' => $tek->wilayahDefault,
                'koordinat_terakhir' => ($lat !== null && $lng !== null) ? [
                    'latitude' => (float) $lat,
                    'longitude' => (float) $lng,
                    'akurasi_gps' => $latestAbsensi?->akurasi_gps_keluar ?? $latestAbsensi?->akurasi_gps_masuk,
                ] : null,
            ];
        })->all();

        // Sort: On-duty first (by distance asc, then active ticket load asc), then off-duty
        usort($data, function ($a, $b) {
            if ($a['is_on_duty_today'] !== $b['is_on_duty_today']) {
                return $a['is_on_duty_today'] ? -1 : 1;
            }
            $distA = $a['jarak_km'] ?? 9999.0;
            $distB = $b['jarak_km'] ?? 9999.0;
            if ($distA !== $distB) {
                return $distA <=> $distB;
            }
            return $a['tiket_aktif_count'] <=> $b['tiket_aktif_count'];
        });

        // Mark nearest on-duty technician
        foreach ($data as $idx => $item) {
            if ($item['is_on_duty_today']) {
                $data[$idx]['terdekat'] = true;
                break;
            }
        }

        return response()->json([
            'data' => array_values($data),
        ]);
    }
}
