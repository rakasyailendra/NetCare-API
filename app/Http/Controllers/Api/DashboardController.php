<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\Pelanggan;
use App\Models\PengajuanIzin;
use App\Models\PengajuanPaket;
use App\Models\Tagihan;
use App\Models\Teknisi;
use App\Models\Tiket;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        $now = Carbon::now();
        $today = $now->toDateString();
        $currentPeriode = $now->format('Y-m');

        $totalTeknisi = Teknisi::count();
        $todayRecords = Absensi::with(['teknisi.user'])->whereDate('tanggal', $today)->get();

        $hadir = $todayRecords->where('status_kehadiran', 'hadir')->count();
        $izin = $todayRecords->where('status_kehadiran', 'izin')->count();
        $sakit = $todayRecords->where('status_kehadiran', 'sakit')->count();
        $alpha = $todayRecords->where('status_kehadiran', 'alpha')->count();
        $belumMulai = max(0, $totalTeknisi - $todayRecords->count());
        $tidakHadir = max(0, $totalTeknisi - $hadir);
        $persenHadir = $totalTeknisi > 0 ? (int) round(($hadir / $totalTeknisi) * 100) : 0;

        // Pending verification (all pending)
        $pendingVerif = Absensi::with(['teknisi.user'])
            ->where('status_verifikasi', 'menunggu')
            ->orderBy('jam_masuk')
            ->get();
        $oldestPending = $pendingVerif->first();
        $terlamaMenit = ($oldestPending && $oldestPending->jam_masuk)
            ? (int) max(1, $oldestPending->jam_masuk->diffInMinutes($now))
            : 0;

        // Fake GPS flagged records
        $fakeGpsRecords = Absensi::with(['teknisi.user'])
            ->where('terindikasi_fake_gps', true)
            ->where('status_verifikasi', 'menunggu')
            ->orderByDesc('jam_masuk')
            ->get();
        $latestFake = $fakeGpsRecords->first();

        // Pending leaves
        $pendingLeaves = PengajuanIzin::where('status', 'menunggu')->get();
        $pendingSakit = $pendingLeaves->where('jenis', 'sakit')->count();
        $pendingIzin = $pendingLeaves->where('jenis', 'izin')->count();

        // Unassigned tickets
        $unassignedTickets = Tiket::where('status', 'baru')->get();
        $overdueTickets = $unassignedTickets->filter(function (Tiket $t) use ($now) {
            return $t->waktu_dibuat && $t->waktu_dibuat->diffInMinutes($now) > 30;
        })->count();

        // Pending package requests
        $pendingPackages = PengajuanPaket::where('status', 'menunggu')->count();

        // Finance KPI (strictly Superadmin ONLY per KNF-04)
        $pembayaran = null;
        if ($user->isSuperadmin()) {
            $monthBills = Tagihan::where('periode', $currentPeriode)->get();
            if ($monthBills->isEmpty()) {
                $latestPeriode = Tagihan::orderByDesc('periode')->value('periode');
                $monthBills = $latestPeriode ? Tagihan::where('periode', $latestPeriode)->get() : collect();
            }
            $totalTagihan = (float) $monthBills->sum('jumlah');
            $masuk = (float) $monthBills->where('status', 'lunas')->sum('jumlah');
            $persenBayar = $totalTagihan > 0 ? (int) round(($masuk / $totalTagihan) * 100) : 0;

            $pembayaran = [
                'periode' => $currentPeriode,
                'masuk' => $masuk,
                'total_tagihan' => $totalTagihan,
                'persen' => $persenBayar,
            ];
        }

        // Ticket summary for Admin Operasional card fallback
        $ticketSummary = [
            'baru' => $unassignedTickets->count(),
            'ditugaskan' => Tiket::where('status', 'ditugaskan')->count(),
            'dikerjakan' => Tiket::where('status', 'dikerjakan')->count(),
            'selesai_bulan_ini' => Tiket::where('status', 'selesai')
                ->whereYear('waktu_selesai', $now->year)
                ->whereMonth('waktu_selesai', $now->month)
                ->count(),
        ];

        $notifications = [];
        if ($pendingVerif->count() > 0) {
            $notifications[] = [
                'tipe' => 'verification',
                'judul' => $pendingVerif->count() . ' absensi menunggu verifikasi',
                'subjudul' => $terlamaMenit > 0 ? "Terlama masuk {$terlamaMenit} menit lalu" : 'Perlu ditinjau segera',
                'route' => '/admin/verification',
            ];
        }
        if ($fakeGpsRecords->count() > 0 && $latestFake) {
            $notifications[] = [
                'tipe' => 'fake_gps',
                'judul' => $fakeGpsRecords->count() . ' lokasi terindikasi palsu',
                'subjudul' => ($latestFake->teknisi?->user?->nama ?? 'Teknisi') . ' · ' . ($latestFake->jam_masuk ? $latestFake->jam_masuk->format('H:i') . ' WIB' : '-'),
                'route' => '/admin/verification',
            ];
        }
        if ($pendingLeaves->count() > 0) {
            $notifications[] = [
                'tipe' => 'leave',
                'judul' => $pendingLeaves->count() . ' pengajuan izin',
                'subjudul' => "{$pendingSakit} sakit, {$pendingIzin} izin",
                'route' => '/admin/leaves',
            ];
        }
        if ($unassignedTickets->count() > 0) {
            $notifications[] = [
                'tipe' => 'ticket',
                'judul' => $unassignedTickets->count() . ' tiket belum ditugaskan',
                'subjudul' => $overdueTickets > 0 ? "{$overdueTickets} tiket menunggu > 30 menit" : 'Siap ditugaskan ke teknisi on-duty',
                'route' => '/admin/tickets',
            ];
        }
        if ($pendingPackages > 0) {
            $notifications[] = [
                'tipe' => 'paket',
                'judul' => $pendingPackages . ' pengajuan paket pelanggan',
                'subjudul' => 'Menunggu persetujuan perubahan/upgrade paket',
                'route' => '/admin/package-requests',
            ];
        }

        return response()->json([
            'data' => [
                'server_time_wib' => $now->format('H:i') . ' WIB',
                'server_date' => $today,
                'teknisi_hadir' => $hadir,
                'total_teknisi' => $totalTeknisi,
                'tidak_hadir' => $tidakHadir,
                'persen_hadir' => $persenHadir,
                'kehadiran_hari_ini' => [
                    'hadir' => $hadir,
                    'izin' => $izin,
                    'sakit' => $sakit,
                    'alpha' => $alpha,
                    'belum_mulai' => $belumMulai,
                    'total_terjadwal' => $totalTeknisi,
                ],
                'pembayaran_bulan_ini' => $pembayaran,
                'tiket_ringkasan' => $ticketSummary,
                'perlu_tindakan' => [
                    'menunggu_verifikasi' => $pendingVerif->count(),
                    'menunggu_terlama_menit' => $terlamaMenit,
                    'lokasi_terindikasi_palsu' => $fakeGpsRecords->count(),
                    'lokasi_palsu_terbaru' => $latestFake ? [
                        'id_absensi' => $latestFake->id,
                        'nama' => $latestFake->teknisi?->user?->nama ?? '-',
                        'jam' => $latestFake->jam_masuk ? $latestFake->jam_masuk->format('H:i') . ' WIB' : '-',
                    ] : null,
                    'pengajuan_izin' => $pendingLeaves->count(),
                    'pengajuan_sakit' => $pendingSakit,
                    'pengajuan_izin_biasa' => $pendingIzin,
                    'tiket_belum_ditugaskan' => $unassignedTickets->count(),
                    'tiket_melewati_respons' => $overdueTickets,
                    'pengajuan_paket' => $pendingPackages,
                ],
                'notifications' => $notifications,
            ],
        ]);
    }

    public function exportSummary(Request $request): Response
    {
        $summaryRes = $this->summary($request)->getData(true)['data'];
        $date = $summaryRes['server_date'];
        $keh = $summaryRes['kehadiran_hari_ini'];
        $tind = $summaryRes['perlu_tindakan'];

        $financeLine = '';
        if (! empty($summaryRes['pembayaran_bulan_ini'])) {
            $p = $summaryRes['pembayaran_bulan_ini'];
            $masukFmt = 'Rp ' . number_format($p['masuk'], 0, ',', '.');
            $tagFmt = 'Rp ' . number_format($p['total_tagihan'], 0, ',', '.');
            $financeLine = "<p><strong>Pembayaran Masuk Bulan Ini:</strong> {$masukFmt} ({$p['persen']}% dari tagihan {$tagFmt})</p>";
        }

        $html = <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><style>
body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #151D21; }
h2 { color: #0B6273; margin-bottom: 4px; }
p { color: #4E5D65; }
table { width: 100%; border-collapse: collapse; margin-top: 12px; }
th { background: #0B6273; color: #fff; padding: 7px; text-align: left; }
td { border: 1px solid #D5DDE0; padding: 7px; }
</style></head>
<body>
<h2>Ringkasan Operasional Harian Wayconet</h2>
<p>CV Warajaya Solve Techindo &mdash; Tanggal: {$date} ({$summaryRes['server_time_wib']})</p>
{$financeLine}
<table>
<thead><tr><th>Metrik</th><th>Nilai</th></tr></thead>
<tbody>
<tr><td>Teknisi Hadir</td><td>{$summaryRes['teknisi_hadir']} / {$summaryRes['total_teknisi']} ({$summaryRes['persen_hadir']}%)</td></tr>
<tr><td>Rincian Kehadiran</td><td>Hadir: {$keh['hadir']} | Izin: {$keh['izin']} | Sakit: {$keh['sakit']} | Alpha: {$keh['alpha']} | Belum mulai: {$keh['belum_mulai']}</td></tr>
<tr><td>Absensi Menunggu Verifikasi</td><td>{$tind['menunggu_verifikasi']}</td></tr>
<tr><td>Lokasi Terindikasi Palsu</td><td>{$tind['lokasi_terindikasi_palsu']}</td></tr>
<tr><td>Pengajuan Izin/Sakit Menunggu</td><td>{$tind['pengajuan_izin']} ({$tind['pengajuan_sakit']} sakit, {$tind['pengajuan_izin_biasa']} izin)</td></tr>
<tr><td>Tiket Belum Ditugaskan</td><td>{$tind['tiket_belum_ditugaskan']}</td></tr>
</tbody>
</table>
</body></html>
HTML;

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"ringkasan-operasional-{$date}.pdf\"",
        ]);
    }

    public function customers(): JsonResponse
    {
        $customers = Pelanggan::with(['user', 'wilayah', 'paket'])
            ->orderBy('id')
            ->get()
            ->map(fn (Pelanggan $p) => [
                'id' => $p->id,
                'nama' => $p->user?->nama ?? ('Pelanggan #' . $p->id),
                'email' => $p->user?->email ?? '-',
                'alamat' => $p->alamat,
                'wilayah' => $p->wilayah?->nama_wilayah ?? '-',
                'paket' => $p->paket?->nama_paket ?? '-',
                'status_langganan' => $p->status_langganan,
            ]);

        return response()->json(['data' => $customers]);
    }

    public function requestSuperadminAccess(Request $request): JsonResponse
    {
        $user = $request->user();
        $target = (string) $request->input('halaman', 'Laporan Keuangan');

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'request_superadmin_access',
            'auditable_type' => 'Route',
            'auditable_id' => $user->id,
            'old_values' => ['role' => $user->role],
            'new_values' => ['halaman' => $target],
            'reason' => "Permintaan akses ke {$target} oleh {$user->nama} ({$user->role})",
        ]);

        return response()->json([
            'message' => 'Permintaan akses telah dikirim ke Superadmin dan dicatat di log keamanan.',
        ]);
    }

    /**
     * Serve uploaded public storage images/documents via /api/media/{path} with explicit CORS headers
     * so Flutter Web (Chrome CanvasKit) loads uploaded selfies, ticket proofs & PDFs reliably.
     */
    public function media(string $path): StreamedResponse|Response
    {
        $cleanPath = ltrim(str_replace('..', '', $path), '/');
        if (! Storage::disk('public')->exists($cleanPath)) {
            return response('File tidak ditemukan.', 404);
        }

        $response = Storage::disk('public')->response($cleanPath);
        $response->headers->set('Access-Control-Allow-Origin', '*');
        $response->headers->set('Access-Control-Allow-Methods', 'GET, OPTIONS');
        $response->headers->set('Cache-Control', 'public, max-age=86400');

        return $response;
    }
}
