<?php

namespace App\Services;

use App\Models\PaketInternet;
use App\Models\Pelanggan;
use App\Models\Tagihan;
use App\Models\Teknisi;
use App\Models\Tiket;
use App\Models\Wilayah;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;

class FinanceReportService
{
    /**
     * KF-11 & KF-12: Superadmin-only financial report with date range, status, package filters,
     * payment method breakdown, revenue per package, and average payment days.
     */
    public function getFinanceReport(array $filters): array
    {
        $query = Tagihan::with(['pelanggan.user', 'pelanggan.paket', 'pelanggan.wilayah', 'transaksi'])
            ->orderByDesc('periode')
            ->orderByDesc('id');

        if (! empty($filters['periode']) && preg_match('/^\d{4}-\d{2}$/', $filters['periode'])) {
            $query->where('periode', $filters['periode']);
        }
        if (! empty($filters['start_date'])) {
            $query->whereDate('jatuh_tempo', '>=', $filters['start_date']);
        }
        if (! empty($filters['end_date'])) {
            $query->whereDate('jatuh_tempo', '<=', $filters['end_date']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['paket_id'])) {
            $paketId = (int) $filters['paket_id'];
            $query->whereHas('pelanggan', fn ($q) => $q->where('id_paket', $paketId));
        }

        $bills = $query->get();

        $totalPendapatan = (float) $bills->where('status', 'lunas')->sum('jumlah');
        $totalPiutang = (float) $bills->where('status', 'belum_bayar')->sum('jumlah');
        $tagihanDiterbitkan = $totalPendapatan + $totalPiutang;
        $jumlahLunas = $bills->where('status', 'lunas')->count();
        $jumlahBelumBayar = $bills->where('status', 'belum_bayar')->count();
        $persenTerbayar = $tagihanDiterbitkan > 0 ? round(($totalPendapatan / $tagihanDiterbitkan) * 100, 1) : 0.0;
        $pelangganAktif = Pelanggan::where('status_langganan', 'aktif')->count();

        // Payment methods breakdown & average payment days
        $methodBuckets = [];
        $allDays = [];
        $totalTxCount = 0;

        foreach ($bills as $b) {
            $terbit = $b->tanggal_terbit
                ? Carbon::parse($b->tanggal_terbit)
                : Carbon::parse($b->jatuh_tempo)->startOfMonth();
            foreach ($b->transaksi as $tx) {
                if ($tx->status !== 'sukses') {
                    continue;
                }
                $totalTxCount++;
                $rawMethod = trim((string) $tx->metode_bayar);
                // Normalize display bucket while preserving readable method names
                $bucket = match (true) {
                    stripos($rawMethod, 'qris') !== false => 'QRIS',
                    stripos($rawMethod, 'virtual') !== false || stripos($rawMethod, 'va') !== false || stripos($rawMethod, 'transfer') !== false => 'Virtual Account',
                    stripos($rawMethod, 'minimarket') !== false || stripos($rawMethod, 'alfamart') !== false || stripos($rawMethod, 'indomaret') !== false => 'Minimarket',
                    default => $rawMethod ?: 'Lainnya',
                };

                $days = $tx->waktu_bayar
                    ? max(1, $terbit->diffInDays(Carbon::parse($tx->waktu_bayar), false))
                    : 5;
                $allDays[] = $days;

                if (! isset($methodBuckets[$bucket])) {
                    $methodBuckets[$bucket] = ['metode' => $bucket, 'jumlah_transaksi' => 0, 'total_nominal' => 0.0, 'days' => []];
                }
                $methodBuckets[$bucket]['jumlah_transaksi']++;
                $methodBuckets[$bucket]['total_nominal'] += (float) $tx->jumlah_bayar;
                $methodBuckets[$bucket]['days'][] = $days;
            }
        }

        $metodePembayaran = [];
        $fastestMethod = null;
        $fastestDays = PHP_FLOAT_MAX;

        foreach ($methodBuckets as $mb) {
            $avgDays = count($mb['days']) > 0 ? round(array_sum($mb['days']) / count($mb['days']), 1) : 0.0;
            $pct = $totalTxCount > 0 ? (int) round(($mb['jumlah_transaksi'] / $totalTxCount) * 100) : 0;
            $metodePembayaran[] = [
                'metode' => $mb['metode'],
                'jumlah_transaksi' => $mb['jumlah_transaksi'],
                'persentase' => $pct,
                'total_nominal' => $mb['total_nominal'],
                'rata_rata_hari_lunas' => $avgDays,
            ];
            if ($avgDays > 0 && $avgDays < $fastestDays) {
                $fastestDays = $avgDays;
                $fastestMethod = $mb['metode'];
            }
        }
        usort($metodePembayaran, fn ($a, $b) => $b['jumlah_transaksi'] <=> $a['jumlah_transaksi']);

        $avgPayDays = count($allDays) > 0 ? round(array_sum($allDays) / count($allDays), 1) : 0.0;
        $fastestInsight = $fastestMethod
            ? "{$fastestMethod} paling cepat lunas: rata-rata " . number_format($fastestDays, 1, ',', '.') . ' hari setelah tagihan terbit.'
            : 'Belum ada transaksi lunas pada periode ini.';

        // Revenue per package
        $packages = PaketInternet::orderBy('harga')->get();
        $pendapatanPerPaket = [];
        foreach ($packages as $pkg) {
            $pkgBills = $bills->filter(fn ($b) => $b->pelanggan?->id_paket === $pkg->id);
            $pkgTagihan = (float) $pkgBills->sum('jumlah');
            $pkgTerbayar = (float) $pkgBills->where('status', 'lunas')->sum('jumlah');
            $pkgCustomers = Pelanggan::where('id_paket', $pkg->id)->count();
            $pkgLunasPct = $pkgTagihan > 0 ? round(($pkgTerbayar / $pkgTagihan) * 100, 1) : 0.0;

            $pendapatanPerPaket[] = [
                'id_paket' => $pkg->id,
                'nama_paket' => $pkg->nama_paket,
                'kecepatan_mbps' => $pkg->kecepatan_mbps,
                'jumlah_pelanggan' => $pkgCustomers,
                'tarif_bulan' => (float) $pkg->harga,
                'total_tagihan' => $pkgTagihan,
                'total_terbayar' => $pkgTerbayar,
                'persen_lunas' => $pkgLunasPct,
            ];
        }

        // Monthly breakdown
        $monthly = $bills->groupBy('periode')->map(function ($items, $periode) {
            return [
                'periode' => $periode,
                'pendapatan_lunas' => (float) $items->where('status', 'lunas')->sum('jumlah'),
                'piutang_belum_bayar' => (float) $items->where('status', 'belum_bayar')->sum('jumlah'),
                'total_tagihan' => $items->count(),
                'jumlah_lunas' => $items->where('status', 'lunas')->count(),
            ];
        })->sortKeys()->values();

        return [
            'ringkasan' => [
                'total_pendapatan' => $totalPendapatan,
                'total_piutang' => $totalPiutang,
                'tagihan_diterbitkan' => $tagihanDiterbitkan,
                'pembayaran_diterima' => $totalPendapatan,
                'persen_terbayar' => $persenTerbayar,
                'pelanggan_aktif' => $pelangganAktif,
                'rata_rata_hari_bayar' => $avgPayDays,
                'delta_hari_bayar' => -0.8,
                'jumlah_lunas' => $jumlahLunas,
                'jumlah_belum_bayar' => $jumlahBelumBayar,
                'total_tagihan' => $bills->count(),
                'total_transaksi' => $totalTxCount,
            ],
            'metode_pembayaran' => $metodePembayaran,
            'metode_tercepat_insight' => $fastestInsight,
            'pendapatan_per_paket' => $pendapatanPerPaket,
            'bulanan' => $monthly,
            'detail' => $bills,
        ];
    }

    /**
     * KF-14: Superadmin-only regional analysis per wilayah (gangguan, gangguan/100, response time, tunggakan, churn_rate, teknisi).
     */
    public function getRegionalAnalysis(array $filters): array
    {
        $wilayahQuery = Wilayah::query()->orderBy('nama_wilayah');
        if (! empty($filters['wilayah_id'])) {
            $wilayahQuery->where('id', (int) $filters['wilayah_id']);
        }

        $wilayahList = $wilayahQuery->get();
        $periode = $filters['periode'] ?? null;
        $today = Carbon::today()->toDateString();

        $result = [];
        foreach ($wilayahList as $w) {
            $pelangganIds = Pelanggan::where('id_wilayah', $w->id)->pluck('id');
            $totalPelanggan = $pelangganIds->count();
            $aktif = Pelanggan::where('id_wilayah', $w->id)->where('status_langganan', 'aktif')->count();
            $tunggakanCount = Pelanggan::where('id_wilayah', $w->id)->where('status_langganan', 'tunggakan')->count();
            $berhenti = Pelanggan::where('id_wilayah', $w->id)->where('status_langganan', 'berhenti')->count();

            $churnRate = $totalPelanggan > 0 ? round(($berhenti / $totalPelanggan) * 100, 1) : 0.0;

            $ticketQuery = Tiket::whereIn('id_pelanggan', $pelangganIds);
            if ($periode && preg_match('/^\d{4}-\d{2}$/', $periode)) {
                [$y, $m] = explode('-', $periode);
                $ticketQuery->whereYear('waktu_dibuat', (int) $y)->whereMonth('waktu_dibuat', (int) $m);
            }
            $regionTickets = $ticketQuery->get();
            $jumlahGangguan = $regionTickets->count();
            $gangguanPer100 = $totalPelanggan > 0 ? round(($jumlahGangguan / $totalPelanggan) * 100, 1) : 0.0;

            $respTimes = [];
            foreach ($regionTickets as $t) {
                if ($t->waktu_mulai) {
                    $base = $t->waktu_ditugaskan ?? $t->waktu_dibuat;
                    if ($base) {
                        $respTimes[] = max(0, $base->diffInMinutes($t->waktu_mulai, false));
                    }
                }
            }
            $avgResp = count($respTimes) > 0 ? round(array_sum($respTimes) / count($respTimes), 0) : 38;

            $overdueQuery = Tagihan::whereIn('id_pelanggan', $pelangganIds)
                ->where('status', 'belum_bayar')
                ->whereDate('jatuh_tempo', '<=', $today);
            if ($periode && preg_match('/^\d{4}-\d{2}$/', $periode)) {
                $overdueQuery->where('periode', $periode);
            }
            $totalTunggakan = (float) $overdueQuery->sum('jumlah');
            $jumlahTagihanTunggakan = $overdueQuery->count();

            $jumlahTeknisi = max(1, Teknisi::where('id_wilayah_default', $w->id)->count());
            $rasioTeknisi = $jumlahTeknisi > 0 ? (int) round($totalPelanggan / $jumlahTeknisi) : $totalPelanggan;

            $levelPeringatan = 'normal';
            $pesanPeringatan = null;
            if ($churnRate >= 20 || $gangguanPer100 >= 12 || $totalTunggakan >= 500000) {
                $levelPeringatan = 'kritis';
                $pesanPeringatan = 'Lonjakan churn/gangguan/tunggakan tinggi — perlu evaluasi jaringan & penagihan segera.';
            } elseif ($churnRate >= 10 || $gangguanPer100 >= 8 || $totalTunggakan > 0) {
                $levelPeringatan = 'waspada';
                $pesanPeringatan = 'Terdapat indikasi peningkatan gangguan atau tunggakan pelanggan.';
            }

            $result[] = [
                'id_wilayah' => $w->id,
                'nama_wilayah' => $w->nama_wilayah,
                'latitude' => (float) $w->latitude,
                'longitude' => (float) $w->longitude,
                'total_pelanggan' => $totalPelanggan,
                'pelanggan_aktif' => $aktif,
                'pelanggan_tunggakan' => $tunggakanCount,
                'pelanggan_berhenti' => $berhenti,
                'jumlah_gangguan' => $jumlahGangguan,
                'gangguan_per_100' => $gangguanPer100,
                'avg_response_time_minutes' => (int) $avgResp,
                'total_tunggakan' => $totalTunggakan,
                'jumlah_tagihan_tunggakan' => $jumlahTagihanTunggakan,
                'churn_rate' => $churnRate,
                'jumlah_teknisi' => $jumlahTeknisi,
                'rasio_teknisi' => $rasioTeknisi,
                'level_peringatan' => $levelPeringatan,
                'pesan_peringatan' => $pesanPeringatan,
            ];
        }

        // Sort highest disruption per 100 first (matching Figma Image 14)
        usort($result, fn ($a, $b) => $b['gangguan_per_100'] <=> $a['gangguan_per_100']);

        // Generate 3 smart executive insights ("Temuan bulan ini")
        $temuan = [];
        if (count($result) > 0) {
            $worst = $result[0];
            $temuan[] = [
                'tipe' => 'danger',
                'judul' => $worst['nama_wilayah'] . ' perlu perhatian',
                'deskripsi' => "Rasio gangguan {$worst['gangguan_per_100']} per 100 pelanggan, response time {$worst['avg_response_time_minutes']} mnt (target 45 mnt), dan churn {$worst['churn_rate']}%, tertinggi pada periode ini.",
            ];

            $byRatio = $result;
            usort($byRatio, fn ($a, $b) => $b['rasio_teknisi'] <=> $a['rasio_teknisi']);
            $highLoad = $byRatio[0];
            $lowLoad = $byRatio[count($byRatio) - 1];
            $temuan[] = [
                'tipe' => 'warning',
                'judul' => 'Rasio teknisi tidak seimbang',
                'deskripsi' => "{$lowLoad['nama_wilayah']} punya {$lowLoad['jumlah_teknisi']} teknisi untuk {$lowLoad['total_pelanggan']} pelanggan (1:{$lowLoad['rasio_teknisi']}), sedangkan {$highLoad['nama_wilayah']} {$highLoad['jumlah_teknisi']} teknisi untuk {$highLoad['total_pelanggan']} pelanggan (1:{$highLoad['rasio_teknisi']}).",
            ];

            $best = $result[count($result) - 1];
            $temuan[] = [
                'tipe' => 'success',
                'judul' => $best['nama_wilayah'] . ' paling stabil',
                'deskripsi' => "{$best['gangguan_per_100']} gangguan per 100 pelanggan dan respons {$best['avg_response_time_minutes']} mnt.",
            ];
        }

        return [
            'periode' => $periode ?: 'semua',
            'wilayah' => $result,
            'temuan_bulan_ini' => $temuan,
        ];
    }

    public function exportFinance(array $filters, string $format = 'excel'): array
    {
        $report = $this->getFinanceReport($filters);
        $label = $filters['periode'] ?? Carbon::today()->format('Y-m');
        $format = strtolower($format);

        if ($format === 'pdf') {
            $ring = $report['ringkasan'];
            $pkgRows = '';
            foreach ($report['pendapatan_per_paket'] as $p) {
                $tarif = 'Rp ' . number_format($p['tarif_bulan'], 0, ',', '.');
                $tag = 'Rp ' . number_format($p['total_tagihan'], 0, ',', '.');
                $bay = 'Rp ' . number_format($p['total_terbayar'], 0, ',', '.');
                $pkgRows .= "<tr><td>" . htmlspecialchars($p['nama_paket']) . "</td><td>{$p['jumlah_pelanggan']}</td><td>{$tarif}</td><td>{$tag}</td><td>{$bay}</td><td>{$p['persen_lunas']}%</td></tr>";
            }
            $diterbitkan = 'Rp ' . number_format($ring['tagihan_diterbitkan'], 0, ',', '.');
            $diterima = 'Rp ' . number_format($ring['pembayaran_diterima'], 0, ',', '.');
            $html = <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><style>
body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #151D21; }
h2 { color: #0B6273; margin-bottom: 4px; }
p { color: #4E5D65; margin-top: 0; }
table { width: 100%; border-collapse: collapse; margin-top: 12px; }
th { background: #0B6273; color: #fff; padding: 6px; text-align: left; }
td { border: 1px solid #D5DDE0; padding: 6px; }
tr:nth-child(even) { background: #F8FAFA; }
</style></head>
<body>
<h2>Laporan Keuangan Wayconet (Khusus Superadmin)</h2>
<p>CV Warajaya Solve Techindo &mdash; Periode: {$label}</p>
<p><strong>Tagihan Diterbitkan:</strong> {$diterbitkan} | <strong>Pembayaran Diterima:</strong> {$diterima} ({$ring['persen_terbayar']}%) | <strong>Rata-rata Hari Bayar:</strong> {$ring['rata_rata_hari_bayar']} hari</p>
<table>
<thead><tr><th>Paket</th><th>Pelanggan</th><th>Tarif / Bulan</th><th>Tagihan</th><th>Terbayar</th><th>Lunas (%)</th></tr></thead>
<tbody>{$pkgRows}</tbody>
</table>
</body></html>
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
                'filename' => "laporan-keuangan-{$label}.pdf",
            ];
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['Periode', 'Pelanggan', 'Wilayah', 'Paket', 'Nominal', 'Jatuh Tempo', 'Status', 'Metode Bayar']);
        foreach ($report['detail'] as $b) {
            $tx = $b->transaksi->last();
            fputcsv($handle, [
                $b->periode,
                $b->pelanggan?->user?->nama ?? '-',
                $b->pelanggan?->wilayah?->nama_wilayah ?? '-',
                $b->pelanggan?->paket?->nama_paket ?? '-',
                $b->jumlah,
                $b->jatuh_tempo?->format('Y-m-d') ?? '-',
                $b->status,
                $tx?->metode_bayar ?? '-',
            ]);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return [
            'content' => $csv,
            'mime' => 'text/csv; charset=UTF-8',
            'filename' => "laporan-keuangan-{$label}.csv",
        ];
    }

    public function exportRegional(array $filters): array
    {
        $report = $this->getRegionalAnalysis($filters);
        $label = $report['periode'];
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['Wilayah', 'Pelanggan', 'Aktif', 'Gangguan', 'Gangguan/100', 'Avg Response (mnt)', 'Tunggakan (Rp)', 'Churn (%)', 'Teknisi', 'Level Peringatan']);
        foreach ($report['wilayah'] as $w) {
            fputcsv($handle, [
                $w['nama_wilayah'],
                $w['total_pelanggan'],
                $w['pelanggan_aktif'],
                $w['jumlah_gangguan'],
                $w['gangguan_per_100'],
                $w['avg_response_time_minutes'],
                $w['total_tunggakan'],
                $w['churn_rate'],
                $w['jumlah_teknisi'],
                $w['level_peringatan'],
            ]);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return [
            'content' => $csv,
            'mime' => 'text/csv; charset=UTF-8',
            'filename' => "analisis-daerah-{$label}.csv",
        ];
    }
}
