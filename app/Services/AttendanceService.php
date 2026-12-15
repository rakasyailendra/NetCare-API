<?php

namespace App\Services;

use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\JadwalKerja;
use App\Models\Teknisi;
use App\Models\User;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AttendanceService
{
    public function __construct(
        private readonly NotificationService $notificationService
    ) {}

    /**
     * Haversine distance in meters between two GPS coordinates.
     */
    public static function calculateDistanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return (int) round($earthRadius * $c);
    }

    /**
     * Record check-in or check-out using server time, GPS accuracy, geofence distance & anti-fake GPS validation.
     */
    public function submitAttendance(User $user, array $data, ?UploadedFile $foto = null): Absensi
    {
        $teknisi = $user->teknisi;
        if (! $teknisi) {
            throw new HttpException(403, 'Akun Anda tidak terhubung dengan profil teknisi.');
        }

        // KNF-01: Anti-Fake GPS check
        $isMock = filter_var($data['is_mock_location'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($isMock) {
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'fake_gps_rejected',
                'auditable_type' => Teknisi::class,
                'auditable_id' => $teknisi->id,
                'old_values' => null,
                'new_values' => [
                    'latitude' => $data['latitude'] ?? null,
                    'longitude' => $data['longitude'] ?? null,
                    'akurasi_gps' => $data['akurasi_gps'] ?? null,
                    'tipe' => $data['tipe'] ?? 'masuk',
                ],
                'reason' => 'Fake GPS / Mock Location ditolak oleh sistem (KNF-01).',
            ]);

            throw ValidationException::withMessages([
                'is_mock_location' => ['Terdeteksi penggunaan Fake GPS / Mock Location. Absensi ditolak.'],
            ]);
        }

        $lat = isset($data['latitude']) ? (float) $data['latitude'] : null;
        $lng = isset($data['longitude']) ? (float) $data['longitude'] : null;

        if (
            $lat === null || $lng === null ||
            $lat < -90 || $lat > 90 ||
            $lng < -180 || $lng > 180 ||
            (abs($lat) < 0.000001 && abs($lng) < 0.000001)
        ) {
            throw ValidationException::withMessages([
                'latitude' => ['Koordinat GPS tidak valid. Pastikan layanan lokasi perangkat aktif.'],
            ]);
        }

        // KNF-02: Server timestamp ONLY (never trust client time)
        $serverNow = Carbon::now();
        $today = $serverNow->toDateString();

        $akurasi = isset($data['akurasi_gps']) && is_numeric($data['akurasi_gps'])
            ? round((float) $data['akurasi_gps'], 2)
            : 12.0;
        $infoPerangkat = ! empty($data['info_perangkat'])
            ? mb_substr((string) $data['info_perangkat'], 0, 120)
            : 'Wayconet Mobile · v2.3.0';

        // Lookup today's schedule & target wilayah for distance & lateness calculation
        $jadwal = JadwalKerja::with(['wilayah', 'shift'])
            ->where('id_teknisi', $teknisi->id)
            ->whereDate('tanggal', $today)
            ->first();
        $targetWilayah = $jadwal?->wilayah ?? $teknisi->wilayahDefault;
        $jarakMeter = $targetWilayah
            ? self::calculateDistanceMeters($lat, $lng, (float) $targetWilayah->latitude, (float) $targetWilayah->longitude)
            : null;

        $fotoPath = $foto ? $foto->store('absensi', 'public') : null;
        $tipe = $data['tipe'] ?? null;

        return DB::transaction(function () use (
            $teknisi,
            $today,
            $serverNow,
            $lat,
            $lng,
            $akurasi,
            $jarakMeter,
            $infoPerangkat,
            $jadwal,
            $fotoPath,
            $tipe
        ) {
            $existing = Absensi::where('id_teknisi', $teknisi->id)
                ->whereDate('tanggal', $today)
                ->first();

            // Determine check-in vs check-out (allow re-check-in if previously rejected)
            if (! $existing || $tipe === 'masuk') {
                if ($existing && $existing->jam_masuk !== null && $existing->status_verifikasi !== 'ditolak') {
                    throw ValidationException::withMessages([
                        'tipe' => ['Anda sudah melakukan absensi masuk hari ini.'],
                    ]);
                }

                $terlambatMenit = 0;
                if ($jadwal?->shift?->jam_mulai) {
                    $shiftStart = Carbon::parse($today . ' ' . $jadwal->shift->jam_mulai);
                    if ($serverNow->greaterThan($shiftStart)) {
                        $terlambatMenit = (int) $shiftStart->diffInMinutes($serverNow);
                    }
                }

                $absensi = Absensi::updateOrCreate(
                    [
                        'id_teknisi' => $teknisi->id,
                        'tanggal' => $today,
                    ],
                    [
                        'jam_masuk' => $serverNow,
                        'lat_masuk' => $lat,
                        'long_masuk' => $lng,
                        'akurasi_gps_masuk' => $akurasi,
                        'jarak_masuk_meter' => $jarakMeter,
                        'foto_masuk' => $fotoPath,
                        'terindikasi_fake_gps' => false,
                        'terlambat_menit' => $terlambatMenit,
                        'info_perangkat' => $infoPerangkat,
                        'status_kehadiran' => 'hadir',
                        'status_verifikasi' => 'menunggu',
                        'alasan_penolakan' => null,
                    ]
                );

                $teknisi->update(['status_duty' => 'on_duty']);

                $absensi->load(['teknisi.user', 'teknisi.wilayahDefault']);
                $absensi->setAttribute('jadwal_hari_ini', $jadwal);

                $this->notificationService->sendToAdmins(
                    'absensi',
                    'Absen Masuk Baru — ' . ($absensi->teknisi?->user?->nama ?? 'Teknisi'),
                    'Teknisi ' . ($absensi->teknisi?->user?->nama ?? '-') . ' melakukan absen masuk pukul ' . $serverNow->format('H:i') . ' WIB (menunggu verifikasi).',
                    $teknisi->id_user,
                    '/admin/verification',
                    Absensi::class,
                    $absensi->id
                );

                return $absensi;
            }

            // Check-out flow
            if ($existing->jam_masuk === null) {
                throw ValidationException::withMessages([
                    'tipe' => ['Anda belum melakukan absensi masuk hari ini.'],
                ]);
            }

            if ($existing->jam_keluar !== null) {
                throw ValidationException::withMessages([
                    'tipe' => ['Anda sudah melakukan absensi keluar hari ini.'],
                ]);
            }

            $existing->update([
                'jam_keluar' => $serverNow,
                'lat_keluar' => $lat,
                'long_keluar' => $lng,
                'akurasi_gps_keluar' => $akurasi,
                'jarak_keluar_meter' => $jarakMeter,
                'foto_keluar' => $fotoPath ?? $existing->foto_keluar,
            ]);

            $teknisi->update(['status_duty' => 'off_duty']);

            $fresh = $existing->fresh(['teknisi.user', 'teknisi.wilayahDefault']);
            $fresh->setAttribute('jadwal_hari_ini', $jadwal);

            $this->notificationService->sendToAdmins(
                'absensi',
                'Absen Keluar — ' . ($fresh->teknisi?->user?->nama ?? 'Teknisi'),
                'Teknisi ' . ($fresh->teknisi?->user?->nama ?? '-') . ' menyelesaikan shift dan absen keluar pukul ' . $serverNow->format('H:i') . ' WIB.',
                $teknisi->id_user,
                '/admin/attendance',
                Absensi::class,
                $fresh->id
            );

            return $fresh;
        });
    }

    /**
     * KF-06: Check whether a technician is actively on-duty today.
     */
    public function isOnDuty(int $idTeknisi): bool
    {
        $teknisi = Teknisi::find($idTeknisi);
        if (! $teknisi || $teknisi->status_duty !== 'on_duty') {
            return false;
        }

        $today = Carbon::today()->toDateString();

        return Absensi::where('id_teknisi', $idTeknisi)
            ->whereDate('tanggal', $today)
            ->where('status_kehadiran', 'hadir')
            ->whereNotNull('jam_masuk')
            ->whereNull('jam_keluar')
            ->where('status_verifikasi', '!=', 'ditolak')
            ->exists();
    }

    /**
     * KF-02: Verify technician attendance location & selfie.
     */
    public function verify(Absensi $absensi, User $admin, string $statusVerifikasi, ?string $alasanPenolakan = null): Absensi
    {
        if ($statusVerifikasi === 'ditolak' && empty(trim((string) $alasanPenolakan))) {
            throw ValidationException::withMessages([
                'alasan_penolakan' => ['Alasan penolakan wajib diisi ketika menolak absensi.'],
            ]);
        }

        return DB::transaction(function () use ($absensi, $admin, $statusVerifikasi, $alasanPenolakan) {
            $old = $absensi->only(['status_verifikasi', 'alasan_penolakan', 'diverifikasi_oleh']);

            $absensi->update([
                'status_verifikasi' => $statusVerifikasi,
                'alasan_penolakan' => $statusVerifikasi === 'ditolak' ? $alasanPenolakan : null,
                'diverifikasi_oleh' => $admin->id,
            ]);

            if ($statusVerifikasi === 'ditolak' && $absensi->tanggal->isToday()) {
                $absensi->teknisi()->update(['status_duty' => 'off_duty']);
            } elseif ($statusVerifikasi === 'valid' && $absensi->tanggal->isToday() && $absensi->jam_masuk && ! $absensi->jam_keluar && $absensi->status_kehadiran === 'hadir') {
                $absensi->teknisi()->update(['status_duty' => 'on_duty']);
            }

            AuditLog::create([
                'user_id' => $admin->id,
                'action' => 'verify_attendance',
                'auditable_type' => Absensi::class,
                'auditable_id' => $absensi->id,
                'old_values' => $old,
                'new_values' => $absensi->only(['status_verifikasi', 'alasan_penolakan', 'diverifikasi_oleh']),
                'reason' => $alasanPenolakan ?? 'Verifikasi absensi: ' . $statusVerifikasi,
            ]);

            $fresh = $absensi->fresh(['teknisi.user', 'teknisi.wilayahDefault', 'verifikator', 'pengubah']);

            if ($fresh->teknisi?->id_user) {
                $this->notificationService->sendToUser(
                    $fresh->teknisi->id_user,
                    'absensi',
                    $statusVerifikasi === 'valid' ? 'Absensi Anda Diverifikasi (Valid)' : 'Absensi Anda Ditolak',
                    $statusVerifikasi === 'valid'
                        ? "Absensi tanggal {$fresh->tanggal->format('Y-m-d')} dinyatakan VALID oleh {$admin->nama}."
                        : "Absensi tanggal {$fresh->tanggal->format('Y-m-d')} DITOLAK: {$alasanPenolakan}. Silakan lakukan absen ulang.",
                    $admin->id,
                    'absensi',
                    Absensi::class,
                    $fresh->id
                );
            }

            return $fresh;
        });
    }

    /**
     * KF-04 / KF-07: Edit attendance recap with mandatory correction reason & audit log.
     */
    public function editRecap(Absensi $absensi, User $admin, array $data): Absensi
    {
        if (empty(trim((string) ($data['alasan_koreksi'] ?? '')))) {
            throw ValidationException::withMessages([
                'alasan_koreksi' => ['Alasan koreksi wajib diisi untuk audit log perubahan rekap.'],
            ]);
        }

        return DB::transaction(function () use ($absensi, $admin, $data) {
            $old = $absensi->only(['status_kehadiran', 'status_verifikasi', 'jam_masuk', 'jam_keluar', 'alasan_koreksi']);

            $updates = [
                'alasan_koreksi' => $data['alasan_koreksi'],
                'diubah_oleh' => $admin->id,
                'waktu_perubahan' => Carbon::now(),
            ];

            if (isset($data['status_kehadiran'])) {
                $updates['status_kehadiran'] = $data['status_kehadiran'];
                if ($data['status_kehadiran'] !== 'hadir') {
                    $updates['status_verifikasi'] = $data['status_verifikasi'] ?? 'valid';
                    $updates['diverifikasi_oleh'] = $admin->id;
                }
            }
            if (isset($data['status_verifikasi'])) {
                $updates['status_verifikasi'] = $data['status_verifikasi'];
                $updates['diverifikasi_oleh'] = $admin->id;
            }
            if (array_key_exists('jam_masuk', $data) && $data['jam_masuk']) {
                $updates['jam_masuk'] = Carbon::parse($data['jam_masuk']);
            }
            if (array_key_exists('jam_keluar', $data) && $data['jam_keluar']) {
                $updates['jam_keluar'] = Carbon::parse($data['jam_keluar']);
            }

            $absensi->update($updates);

            if ($absensi->tanggal->isToday()) {
                $shouldBeOnDuty = $absensi->status_kehadiran === 'hadir'
                    && $absensi->jam_masuk !== null
                    && $absensi->jam_keluar === null
                    && $absensi->status_verifikasi !== 'ditolak';
                $absensi->teknisi()->update(['status_duty' => $shouldBeOnDuty ? 'on_duty' : 'off_duty']);
            }

            AuditLog::create([
                'user_id' => $admin->id,
                'action' => 'edit_attendance_recap',
                'auditable_type' => Absensi::class,
                'auditable_id' => $absensi->id,
                'old_values' => $old,
                'new_values' => $absensi->only(['status_kehadiran', 'status_verifikasi', 'jam_masuk', 'jam_keluar', 'alasan_koreksi']),
                'reason' => $data['alasan_koreksi'],
            ]);

            $fresh = $absensi->fresh(['teknisi.user', 'teknisi.wilayahDefault', 'verifikator', 'pengubah']);

            if ($fresh->teknisi?->id_user) {
                $this->notificationService->sendToUser(
                    $fresh->teknisi->id_user,
                    'absensi',
                    'Rekap Absensi Dikoreksi oleh Admin',
                    "Absensi tanggal {$fresh->tanggal->format('Y-m-d')} diperbarui menjadi {$fresh->status_kehadiran} oleh {$admin->nama}. Alasan: {$data['alasan_koreksi']}",
                    $admin->id,
                    'absensi',
                    Absensi::class,
                    $fresh->id
                );
            }

            return $fresh;
        });
    }

    /**
     * Create or update an attendance record manually for a technician without an existing row.
     */
    public function manualUpsertRecap(User $admin, array $data): Absensi
    {
        $absensi = Absensi::firstOrCreate(
            [
                'id_teknisi' => (int) $data['id_teknisi'],
                'tanggal' => $data['tanggal'],
            ],
            [
                'status_kehadiran' => $data['status_kehadiran'],
                'status_verifikasi' => 'valid',
                'diverifikasi_oleh' => $admin->id,
            ]
        );

        return $this->editRecap($absensi, $admin, $data);
    }

    /**
     * Get attendance list with schedule/wilayah reference, GPS distance, lateness & daily summary counts.
     */
    public function getAttendanceList(array $filters, User $user): array
    {
        $query = Absensi::with(['teknisi.user', 'teknisi.wilayahDefault', 'verifikator', 'pengubah'])
            ->orderByDesc('tanggal')
            ->orderByDesc('jam_masuk');

        if ($user->isTeknisi() && $user->teknisi) {
            $query->where('id_teknisi', $user->teknisi->id);
        }

        if (! empty($filters['tanggal'])) {
            $query->whereDate('tanggal', $filters['tanggal']);
        }
        if (! empty($filters['bulan'])) {
            [$year, $month] = explode('-', $filters['bulan']);
            $query->whereYear('tanggal', (int) $year)->whereMonth('tanggal', (int) $month);
        }
        if (! empty($filters['status_kehadiran'])) {
            $query->where('status_kehadiran', $filters['status_kehadiran']);
        }
        if (! empty($filters['status_verifikasi'])) {
            $query->where('status_verifikasi', $filters['status_verifikasi']);
        }
        if (! empty($filters['id_teknisi'])) {
            $query->where('id_teknisi', (int) $filters['id_teknisi']);
        }
        if (! empty($filters['search'])) {
            $q = trim((string) $filters['search']);
            $query->whereHas('teknisi', function ($tq) use ($q) {
                $tq->where('kode_teknisi', 'like', "%{$q}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('nama', 'like', "%{$q}%"));
            });
        }

        $records = $query->get();

        // Attach assigned wilayah, shift, geofence distance & lateness
        $records->each(function (Absensi $item) {
            $jadwal = JadwalKerja::with(['wilayah', 'shift'])
                ->where('id_teknisi', $item->id_teknisi)
                ->whereDate('tanggal', $item->tanggal->toDateString())
                ->first();
            $item->setAttribute('jadwal_hari_ini', $jadwal);

            $targetWilayah = $jadwal?->wilayah ?? $item->teknisi?->wilayahDefault;
            $batasRadius = $targetWilayah?->radius_meter ?? 500;
            $jarakMasuk = $item->jarak_masuk_meter;
            if ($jarakMasuk === null && $item->lat_masuk !== null && $item->long_masuk !== null && $targetWilayah) {
                $jarakMasuk = self::calculateDistanceMeters(
                    (float) $item->lat_masuk,
                    (float) $item->long_masuk,
                    (float) $targetWilayah->latitude,
                    (float) $targetWilayah->longitude
                );
            }
            $jarakKeluar = $item->jarak_keluar_meter;
            if ($jarakKeluar === null && $item->lat_keluar !== null && $item->long_keluar !== null && $targetWilayah) {
                $jarakKeluar = self::calculateDistanceMeters(
                    (float) $item->lat_keluar,
                    (float) $item->long_keluar,
                    (float) $targetWilayah->latitude,
                    (float) $targetWilayah->longitude
                );
            }

            $item->setAttribute('jarak_masuk_meter', $jarakMasuk);
            $item->setAttribute('jarak_keluar_meter', $jarakKeluar);
            $item->setAttribute('batas_radius_meter', $batasRadius);
            $item->setAttribute('dalam_radius', $jarakMasuk !== null ? $jarakMasuk <= $batasRadius : null);
        });

        // Optional filter by wilayah_id or shift_id after attaching schedule
        if (! empty($filters['wilayah_id'])) {
            $wId = (int) $filters['wilayah_id'];
            $records = $records->filter(function (Absensi $item) use ($wId) {
                $jadwalWilayahId = $item->getAttribute('jadwal_hari_ini')?->id_wilayah;
                $defaultWilayahId = $item->teknisi?->id_wilayah_default;
                return $jadwalWilayahId === $wId || ($jadwalWilayahId === null && $defaultWilayahId === $wId);
            })->values();
        }

        if (! empty($filters['shift_id'])) {
            $sId = (int) $filters['shift_id'];
            $records = $records->filter(function (Absensi $item) use ($sId) {
                return $item->getAttribute('jadwal_hari_ini')?->id_shift === $sId;
            })->values();
        }

        // Compute unrecorded scheduled technicians for daily view
        $unrecorded = [];
        $totalTeknisi = Teknisi::count();
        if (! empty($filters['tanggal']) && ! $user->isTeknisi()) {
            $recordedIds = $records->pluck('id_teknisi')->all();
            $allTek = Teknisi::with(['user', 'wilayahDefault'])->get();
            foreach ($allTek as $tek) {
                if (in_array($tek->id, $recordedIds, true)) {
                    continue;
                }
                $jadwal = JadwalKerja::with(['wilayah', 'shift'])
                    ->where('id_teknisi', $tek->id)
                    ->whereDate('tanggal', $filters['tanggal'])
                    ->first();
                if (! empty($filters['wilayah_id'])) {
                    $wId = (int) $filters['wilayah_id'];
                    $tw = $jadwal?->id_wilayah ?? $tek->id_wilayah_default;
                    if ($tw !== $wId) {
                        continue;
                    }
                }
                if (! empty($filters['shift_id']) && $jadwal?->id_shift !== (int) $filters['shift_id']) {
                    continue;
                }
                if (! empty($filters['search'])) {
                    $q = mb_strtolower(trim((string) $filters['search']));
                    $matchName = str_contains(mb_strtolower($tek->user?->nama ?? ''), $q);
                    $matchCode = str_contains(mb_strtolower($tek->kode_teknisi ?? ''), $q);
                    if (! $matchName && ! $matchCode) {
                        continue;
                    }
                }
                $unrecorded[] = [
                    'id_teknisi' => $tek->id,
                    'kode_teknisi' => $tek->kode_teknisi ?? ('TK-' . str_pad((string) $tek->id, 3, '0', STR_PAD_LEFT)),
                    'nama_teknisi' => $tek->user?->nama ?? ('Teknisi #' . $tek->id),
                    'no_hp' => $tek->no_hp,
                    'wilayah' => $jadwal?->wilayah ?? $tek->wilayahDefault,
                    'shift' => $jadwal?->shift,
                    'status' => 'belum_mulai',
                ];
            }
        }

        $summary = [
            'total_teknisi' => $totalTeknisi,
            'hadir' => $records->where('status_kehadiran', 'hadir')->count(),
            'izin' => $records->where('status_kehadiran', 'izin')->count(),
            'sakit' => $records->where('status_kehadiran', 'sakit')->count(),
            'alpha' => $records->where('status_kehadiran', 'alpha')->count(),
            'belum_mulai' => count($unrecorded),
            'menunggu_verifikasi' => $records->where('status_verifikasi', 'menunggu')->count(),
            'terindikasi_fake_gps' => $records->where('terindikasi_fake_gps', true)->count(),
        ];

        return [
            'summary' => $summary,
            'data' => $records,
            'unrecorded' => $unrecorded,
        ];
    }

    /**
     * KF-04: Export monthly or date-range attendance recap in CSV (Excel-compatible) or PDF.
     * Supports optional wilayah filter, per-technician summary, and GPS/photo columns.
     * Throws 404 when period has no data.
     */
    public function exportMonthly(array $params): array
    {
        $bulan = $params['bulan'] ?? null;
        $startDate = $params['start_date'] ?? null;
        $endDate = $params['end_date'] ?? null;
        $wilayahId = ! empty($params['wilayah_id']) ? (int) $params['wilayah_id'] : null;
        $includeSummary = filter_var($params['include_summary'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $includeGps = filter_var($params['include_gps'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $format = strtolower((string) ($params['format'] ?? 'excel'));

        $query = Absensi::with(['teknisi.user', 'teknisi.wilayahDefault', 'verifikator'])
            ->orderBy('tanggal')
            ->orderBy('id_teknisi');

        if ($startDate && $endDate) {
            $query->whereDate('tanggal', '>=', $startDate)
                ->whereDate('tanggal', '<=', $endDate);
            $periodLabel = "{$startDate}_sd_{$endDate}";
            $periodDisplay = Carbon::parse($startDate)->format('d M Y') . ' – ' . Carbon::parse($endDate)->format('d M Y');
        } elseif ($bulan) {
            if (! preg_match('/^\d{4}-\d{2}$/', $bulan)) {
                throw ValidationException::withMessages([
                    'bulan' => ['Format bulan harus YYYY-MM (contoh: 2026-11).'],
                ]);
            }
            [$year, $month] = explode('-', $bulan);
            $query->whereYear('tanggal', (int) $year)->whereMonth('tanggal', (int) $month);
            $periodLabel = $bulan;
            $periodDisplay = $bulan;
        } else {
            throw ValidationException::withMessages([
                'bulan' => ['Periode bulan atau rentang tanggal wajib diisi.'],
            ]);
        }

        $records = $query->get();

        // Filter by wilayah if provided
        if ($wilayahId) {
            $records = $records->filter(function (Absensi $r) use ($wilayahId) {
                $jadwal = JadwalKerja::where('id_teknisi', $r->id_teknisi)
                    ->whereDate('tanggal', $r->tanggal->toDateString())
                    ->first();
                $wId = $jadwal?->id_wilayah ?? $r->teknisi?->id_wilayah_default;
                return $wId === $wilayahId;
            })->values();
        }

        if ($records->isEmpty()) {
            throw new NotFoundHttpException("Data absensi untuk periode {$periodDisplay} tidak ditemukan.");
        }

        // Build per-technician summary
        $summaryRows = [];
        foreach ($records->groupBy('id_teknisi') as $tekId => $items) {
            $first = $items->first();
            $summaryRows[] = [
                'kode' => $first->teknisi?->kode_teknisi ?? ('TK-' . str_pad((string) $tekId, 3, '0', STR_PAD_LEFT)),
                'nama' => $first->teknisi?->user?->nama ?? '-',
                'hadir' => $items->where('status_kehadiran', 'hadir')->count(),
                'izin' => $items->where('status_kehadiran', 'izin')->count(),
                'sakit' => $items->where('status_kehadiran', 'sakit')->count(),
                'alpha' => $items->where('status_kehadiran', 'alpha')->count(),
                'terlambat' => $items->where('terlambat_menit', '>', 0)->count(),
            ];
        }

        if ($format === 'pdf') {
            $summaryHtml = '';
            if ($includeSummary) {
                $sRows = '';
                foreach ($summaryRows as $sr) {
                    $sRows .= "<tr><td>{$sr['kode']}</td><td>" . htmlspecialchars($sr['nama']) . "</td><td>{$sr['hadir']}</td><td>{$sr['izin']}</td><td>{$sr['sakit']}</td><td>{$sr['alpha']}</td><td>{$sr['terlambat']}x</td></tr>";
                }
                $summaryHtml = <<<HTML
<h3>Ringkasan per Teknisi</h3>
<table>
  <thead>
    <tr><th>Kode</th><th>Nama Teknisi</th><th>Hadir</th><th>Izin</th><th>Sakit</th><th>Alpha</th><th>Terlambat</th></tr>
  </thead>
  <tbody>{$sRows}</tbody>
</table>
HTML;
            }

            $gpsHeader = $includeGps ? '<th>GPS Masuk (Akurasi)</th><th>GPS Keluar</th>' : '';
            $rowsHtml = '';
            foreach ($records as $idx => $r) {
                $nama = htmlspecialchars($r->teknisi?->user?->nama ?? '-');
                $kode = htmlspecialchars($r->teknisi?->kode_teknisi ?? ('TK-' . str_pad((string) $r->id_teknisi, 3, '0', STR_PAD_LEFT)));
                $tgl = $r->tanggal->format('Y-m-d');
                $masuk = $r->jam_masuk ? $r->jam_masuk->format('H:i:s') : '-';
                $keluar = $r->jam_keluar ? $r->jam_keluar->format('H:i:s') : '-';
                $kehadiran = strtoupper($r->status_kehadiran);
                $verif = strtoupper($r->status_verifikasi);
                $koreksi = htmlspecialchars($r->alasan_koreksi ?? '-');
                $gpsCells = '';
                if ($includeGps) {
                    $gIn = $r->lat_masuk !== null
                        ? sprintf('%.5f, %.5f (±%.0fm)', $r->lat_masuk, $r->long_masuk, $r->akurasi_gps_masuk ?? 0)
                        : '-';
                    $gOut = $r->lat_keluar !== null
                        ? sprintf('%.5f, %.5f', $r->lat_keluar, $r->long_keluar)
                        : '-';
                    $gpsCells = "<td>{$gIn}</td><td>{$gOut}</td>";
                }
                $rowsHtml .= "<tr><td>" . ($idx + 1) . "</td><td>{$tgl}</td><td>{$kode} - {$nama}</td><td>{$masuk}</td><td>{$keluar}</td><td>{$kehadiran}</td><td>{$verif}</td>{$gpsCells}<td>{$koreksi}</td></tr>";
            }

            $html = <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #151D21; }
  h2 { color: #0B6273; margin-bottom: 3px; }
  h3 { color: #0B6273; margin-top: 14px; margin-bottom: 4px; font-size: 12px; }
  p { margin-top: 0; color: #4E5D65; }
  table { width: 100%; border-collapse: collapse; margin-top: 8px; }
  th { background-color: #0B6273; color: #FFFFFF; padding: 6px; text-align: left; font-size: 10px; }
  td { border: 1px solid #D5DDE0; padding: 5px; }
  tr:nth-child(even) { background-color: #F8FAFA; }
</style>
</head>
<body>
  <h2>Rekap Absensi Teknisi Wayconet</h2>
  <p>CV Warajaya Solve Techindo &mdash; Periode: {$periodDisplay}</p>
  {$summaryHtml}
  <h3>Detail Harian</h3>
  <table>
    <thead>
      <tr>
        <th>No</th><th>Tanggal</th><th>Teknisi</th><th>Jam Masuk</th><th>Jam Keluar</th><th>Status</th><th>Verifikasi</th>{$gpsHeader}<th>Keterangan / Koreksi</th>
      </tr>
    </thead>
    <tbody>{$rowsHtml}</tbody>
  </table>
</body>
</html>
HTML;
            $options = new Options();
            $options->set('isRemoteEnabled', false);
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();

            return [
                'content' => $dompdf->output(),
                'mime' => 'application/pdf',
                'filename' => "rekap-absensi-{$periodLabel}.pdf",
            ];
        }

        // Excel-compatible CSV with UTF-8 BOM
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");

        if ($includeSummary) {
            fputcsv($handle, ['RINGKASAN PER TEKNISI', $periodDisplay]);
            fputcsv($handle, ['Kode', 'Nama Teknisi', 'Hadir', 'Izin', 'Sakit', 'Alpha', 'Terlambat (kali)']);
            foreach ($summaryRows as $sr) {
                fputcsv($handle, [$sr['kode'], $sr['nama'], $sr['hadir'], $sr['izin'], $sr['sakit'], $sr['alpha'], $sr['terlambat']]);
            }
            fputcsv($handle, []);
            fputcsv($handle, ['DETAIL ABSENSI HARIAN']);
        }

        $headers = [
            'Tanggal',
            'Kode Teknisi',
            'Nama Teknisi',
            'No HP',
            'Jam Masuk',
            'Jam Keluar',
            'Terlambat (mnt)',
            'Status Kehadiran',
            'Status Verifikasi',
            'Alasan Koreksi',
        ];
        if ($includeGps) {
            $headers = array_merge($headers, [
                'Lat Masuk',
                'Long Masuk',
                'Akurasi GPS Masuk (m)',
                'Jarak Masuk (m)',
                'URL Foto Masuk',
                'Lat Keluar',
                'Long Keluar',
                'URL Foto Keluar',
            ]);
        }
        fputcsv($handle, $headers);

        foreach ($records as $r) {
            $row = [
                $r->tanggal->format('Y-m-d'),
                $r->teknisi?->kode_teknisi ?? ('TK-' . str_pad((string) $r->id_teknisi, 3, '0', STR_PAD_LEFT)),
                $r->teknisi?->user?->nama ?? '-',
                $r->teknisi?->no_hp ?? '-',
                $r->jam_masuk ? $r->jam_masuk->format('Y-m-d H:i:s') : '-',
                $r->jam_keluar ? $r->jam_keluar->format('Y-m-d H:i:s') : '-',
                $r->terlambat_menit ?? 0,
                $r->status_kehadiran,
                $r->status_verifikasi,
                $r->alasan_koreksi ?? '-',
            ];
            if ($includeGps) {
                $row = array_merge($row, [
                    $r->lat_masuk ?? '-',
                    $r->long_masuk ?? '-',
                    $r->akurasi_gps_masuk ?? '-',
                    $r->jarak_masuk_meter ?? '-',
                    $r->foto_masuk_url ?? '-',
                    $r->lat_keluar ?? '-',
                    $r->long_keluar ?? '-',
                    $r->foto_keluar_url ?? '-',
                ]);
            }
            fputcsv($handle, $row);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return [
            'content' => $csv,
            'mime' => 'text/csv; charset=UTF-8',
            'filename' => "rekap-absensi-{$periodLabel}.csv",
        ];
    }
}
