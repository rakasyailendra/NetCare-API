<?php

namespace App\Services;

use App\Models\Absensi;
use App\Models\Teknisi;
use App\Models\Tiket;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;

class OperationalReportService
{
    /**
     * KF-08 & KF-10: Operational report with real-time ticket status counts,
     * SLA compliance, weekly response trend, category comparison, and technician performance.
     */
    public function getReport(?string $periode = null, ?int $wilayahId = null, ?string $comparePeriode = null): array
    {
        $targetPeriode = ($periode && preg_match('/^\d{4}-\d{2}$/', $periode))
            ? $periode
            : Carbon::today()->format('Y-m');
        $isAllPeriods = ($periode === null || $periode === '' || $periode === 'semua');

        $targetDate = Carbon::createFromFormat('Y-m', $targetPeriode)->startOfMonth();
        $prevPeriode = ($comparePeriode && preg_match('/^\d{4}-\d{2}$/', $comparePeriode))
            ? $comparePeriode
            : $targetDate->copy()->subMonth()->format('Y-m');
        $prevDate = Carbon::createFromFormat('Y-m', $prevPeriode)->startOfMonth();

        $baseQuery = fn () => Tiket::with(['teknisi.user', 'teknisi.wilayahDefault', 'pelanggan.wilayah'])
            ->when($wilayahId, fn ($q) => $q->whereHas('pelanggan', fn ($pq) => $pq->where('id_wilayah', $wilayahId)));

        $currQuery = $baseQuery();
        if (! $isAllPeriods) {
            $currQuery->whereYear('waktu_dibuat', $targetDate->year)
                ->whereMonth('waktu_dibuat', $targetDate->month);
        }
        $tickets = $currQuery->get();

        $prevTickets = $baseQuery()
            ->whereYear('waktu_dibuat', $prevDate->year)
            ->whereMonth('waktu_dibuat', $prevDate->month)
            ->get();

        $statusCounts = [
            'baru' => $tickets->where('status', 'baru')->count(),
            'ditugaskan' => $tickets->where('status', 'ditugaskan')->count(),
            'dikerjakan' => $tickets->where('status', 'dikerjakan')->count(),
            'selesai' => $tickets->where('status', 'selesai')->count(),
            'total' => $tickets->count(),
        ];

        $calcStats = function ($collection) {
            $resp = [];
            $res = [];
            $completed = 0;
            $withinSla = 0;

            foreach ($collection as $t) {
                $slaTarget = $t->sla_target_menit ?? 45;
                $rMin = null;
                if ($t->waktu_mulai) {
                    $baseTime = $t->waktu_ditugaskan ?? $t->waktu_dibuat;
                    if ($baseTime) {
                        $rMin = max(0, $baseTime->diffInMinutes($t->waktu_mulai, false));
                        $resp[] = $rMin;
                    }
                }
                if ($t->waktu_selesai && $t->waktu_mulai) {
                    $res[] = max(0, $t->waktu_mulai->diffInMinutes($t->waktu_selesai, false));
                }
                if ($t->status === 'selesai') {
                    $completed++;
                    if ($rMin === null || $rMin <= $slaTarget) {
                        $withinSla++;
                    }
                }
            }

            return [
                'completed' => $completed,
                'within_sla' => $withinSla,
                'breached_sla' => max(0, $completed - $withinSla),
                'sla_pct' => $completed > 0 ? round(($withinSla / $completed) * 100, 1) : 100.0,
                'avg_resp' => count($resp) > 0 ? round(array_sum($resp) / count($resp), 1) : 0.0,
                'avg_res' => count($res) > 0 ? round(array_sum($res) / count($res), 1) : 0.0,
            ];
        };

        $currStats = $calcStats($tickets);
        $prevStats = $calcStats($prevTickets);

        // Attendance percentage for current and previous period
        $calcAttendancePct = function (Carbon $monthStart, bool $all = false) use ($wilayahId) {
            $q = Absensi::query();
            if (! $all) {
                $q->whereYear('tanggal', $monthStart->year)->whereMonth('tanggal', $monthStart->month);
            }
            if ($wilayahId) {
                $q->whereHas('teknisi', fn ($tq) => $tq->where('id_wilayah_default', $wilayahId));
            }
            $rows = $q->get();
            if ($rows->isEmpty()) {
                return 0.0;
            }
            $hadir = $rows->where('status_kehadiran', 'hadir')->count();
            return round(($hadir / $rows->count()) * 100, 1);
        };

        $currAttPct = $calcAttendancePct($targetDate, $isAllPeriods);
        $prevAttPct = $calcAttendancePct($prevDate, false);

        // Weekly response time trend (4 weeks of prev month + 4-5 weeks of current month)
        $buildWeekly = function ($collection, Carbon $monthStart, string $monthShort) {
            $points = [];
            for ($w = 1; $w <= 4; $w++) {
                $wStart = ($w - 1) * 7 + 1;
                $wEnd = $w === 4 ? $monthStart->daysInMonth : $w * 7;
                $slice = $collection->filter(function ($t) use ($wStart, $wEnd) {
                    if (! $t->waktu_dibuat) {
                        return false;
                    }
                    $day = (int) $t->waktu_dibuat->day;
                    return $day >= $wStart && $day <= $wEnd;
                });
                $times = [];
                foreach ($slice as $t) {
                    if ($t->waktu_mulai) {
                        $base = $t->waktu_ditugaskan ?? $t->waktu_dibuat;
                        if ($base) {
                            $times[] = max(0, $base->diffInMinutes($t->waktu_mulai, false));
                        }
                    }
                }
                $points[] = [
                    'label' => $w === 1 ? "M1 {$monthShort}" : "M{$w}",
                    'avg_minutes' => count($times) > 0 ? round(array_sum($times) / count($times), 1) : null,
                ];
            }
            return $points;
        };

        $monthNamesShort = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $prevShort = $monthNamesShort[$prevDate->month] ?? $prevDate->format('M');
        $currShort = $monthNamesShort[$targetDate->month] ?? $targetDate->format('M');

        $weeklyTrend = array_merge(
            $buildWeekly($prevTickets, $prevDate, $prevShort),
            $buildWeekly($tickets, $targetDate, $currShort)
        );
        // Fill null weeks smoothly with overall average so chart never breaks
        $fallbackResp = $currStats['avg_resp'] > 0 ? $currStats['avg_resp'] : 42.0;
        foreach ($weeklyTrend as &$pt) {
            if ($pt['avg_minutes'] === null) {
                $pt['avg_minutes'] = $fallbackResp;
            }
        }
        unset($pt);

        // Tickets per category (prev vs curr)
        $categorize = function ($collection) {
            $cats = [
                'Mati total' => 0,
                'Lambat' => 0,
                'Putus' => 0,
                'Instalasi' => 0,
                'Lainnya' => 0,
            ];
            foreach ($collection as $t) {
                $text = mb_strtolower(($t->judul ?? '') . ' ' . ($t->deskripsi ?? ''));
                if ($t->jenis === 'instalasi') {
                    $cats['Instalasi']++;
                } elseif (str_contains($text, 'mati') || str_contains($text, 'los')) {
                    $cats['Mati total']++;
                } elseif (str_contains($text, 'lambat') || str_contains($text, 'redaman') || str_contains($text, 'turun')) {
                    $cats['Lambat']++;
                } elseif (str_contains($text, 'putus') || str_contains($text, 'kabel')) {
                    $cats['Putus']++;
                } else {
                    $cats['Lainnya']++;
                }
            }
            return $cats;
        };

        $prevCats = $categorize($prevTickets);
        $currCats = $categorize($tickets);
        $kategoriComparison = [];
        foreach (array_keys($currCats) as $catName) {
            $kategoriComparison[] = [
                'kategori' => $catName,
                'sebelumnya' => $prevCats[$catName] ?? 0,
                'saat_ini' => $currCats[$catName] ?? 0,
            ];
        }

        // Per-technician performance table
        $teknisiAll = Teknisi::with(['user', 'wilayahDefault'])
            ->when($wilayahId, fn ($q) => $q->where('id_wilayah_default', $wilayahId))
            ->get();

        $kinerjaTeknisi = [];
        foreach ($teknisiAll as $tek) {
            $tekTickets = $tickets->where('id_teknisi', $tek->id);
            $tStats = $calcStats($tekTickets);

            $attQ = Absensi::where('id_teknisi', $tek->id);
            if (! $isAllPeriods) {
                $attQ->whereYear('tanggal', $targetDate->year)->whereMonth('tanggal', $targetDate->month);
            }
            $attRows = $attQ->get();
            $attPct = $attRows->count() > 0
                ? round(($attRows->where('status_kehadiran', 'hadir')->count() / $attRows->count()) * 100, 0)
                : 100;
            $terlambatKali = $attRows->where('terlambat_menit', '>', 0)->count();

            $kinerjaTeknisi[] = [
                'id_teknisi' => $tek->id,
                'kode_teknisi' => $tek->kode_teknisi ?? ('TK-' . str_pad((string) $tek->id, 3, '0', STR_PAD_LEFT)),
                'nama_teknisi' => $tek->user?->nama ?? ('Teknisi #' . $tek->id),
                'wilayah' => $tek->wilayahDefault?->nama_wilayah ?? '-',
                'status_duty' => $tek->status_duty,
                'total_tiket' => $tekTickets->count(),
                'tiket_selesai' => $tStats['completed'],
                'avg_response_time_minutes' => $tStats['avg_resp'],
                'avg_resolution_time_minutes' => $tStats['avg_res'],
                'dalam_sla_persen' => $tStats['sla_pct'],
                'kehadiran_persen' => $attPct,
                'terlambat_kali' => $terlambatKali,
            ];
        }

        usort($kinerjaTeknisi, fn ($a, $b) => $b['tiket_selesai'] <=> $a['tiket_selesai']);

        $deltaCompletedPct = $prevStats['completed'] > 0
            ? round((($currStats['completed'] - $prevStats['completed']) / $prevStats['completed']) * 100, 1)
            : 0.0;
        $deltaRespMin = round($currStats['avg_resp'] - $prevStats['avg_resp'], 1);
        $deltaAttPoin = round($currAttPct - $prevAttPct, 1);

        return [
            'periode' => $isAllPeriods ? 'semua' : $targetPeriode,
            'compare_periode' => $prevPeriode,
            'ringkasan_tiket' => $statusCounts,
            'rata_rata_global' => [
                'response_time_minutes' => $currStats['avg_resp'],
                'resolution_time_minutes' => $currStats['avg_res'],
            ],
            'kpi' => [
                'tiket_selesai' => $currStats['completed'],
                'tiket_selesai_prev' => $prevStats['completed'],
                'tiket_selesai_delta_pct' => $deltaCompletedPct,
                'dalam_sla_persen' => $currStats['sla_pct'],
                'melewati_sla_count' => $currStats['breached_sla'],
                'target_sla_persen' => 90,
                'response_time_minutes' => $currStats['avg_resp'],
                'response_time_delta_minutes' => $deltaRespMin,
                'kehadiran_teknisi_persen' => $currAttPct,
                'kehadiran_delta_poin' => $deltaAttPoin,
            ],
            'response_time_mingguan' => [
                'target_menit' => 45,
                'points' => $weeklyTrend,
            ],
            'tiket_per_kategori' => [
                'prev_label' => $prevShort,
                'curr_label' => $currShort,
                'items' => $kategoriComparison,
            ],
            'kinerja_teknisi' => $kinerjaTeknisi,
        ];
    }

    public function exportReport(?string $periode, ?int $wilayahId, string $format = 'excel'): array
    {
        $report = $this->getReport($periode, $wilayahId);
        $periodLabel = $report['periode'];
        $format = strtolower($format);

        if ($format === 'pdf') {
            $rows = '';
            foreach ($report['kinerja_teknisi'] as $k) {
                $rows .= '<tr><td>' . htmlspecialchars($k['nama_teknisi']) . '</td><td>' . htmlspecialchars($k['wilayah']) . "</td><td>{$k['tiket_selesai']}</td><td>{$k['avg_response_time_minutes']} mnt</td><td>{$k['avg_resolution_time_minutes']} mnt</td><td>{$k['dalam_sla_persen']}%</td><td>{$k['kehadiran_persen']}%</td><td>{$k['terlambat_kali']} kali</td></tr>";
            }
            $kpi = $report['kpi'];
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
<h2>Laporan Operasional Wayconet</h2>
<p>CV Warajaya Solve Techindo &mdash; Periode: {$periodLabel}</p>
<p><strong>Tiket Selesai:</strong> {$kpi['tiket_selesai']} | <strong>Dalam SLA:</strong> {$kpi['dalam_sla_persen']}% | <strong>Avg Response:</strong> {$kpi['response_time_minutes']} mnt | <strong>Kehadiran:</strong> {$kpi['kehadiran_teknisi_persen']}%</p>
<table>
<thead><tr><th>Teknisi</th><th>Wilayah</th><th>Tiket Selesai</th><th>Avg Response</th><th>Avg Penyelesaian</th><th>Dalam SLA</th><th>Kehadiran</th><th>Terlambat</th></tr></thead>
<tbody>{$rows}</tbody>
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
                'filename' => "laporan-operasional-{$periodLabel}.pdf",
            ];
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['Kode', 'Nama Teknisi', 'Wilayah', 'Total Tiket', 'Tiket Selesai', 'Avg Response (mnt)', 'Avg Resolution (mnt)', 'Dalam SLA (%)', 'Kehadiran (%)', 'Terlambat (kali)']);
        foreach ($report['kinerja_teknisi'] as $k) {
            fputcsv($handle, [
                $k['kode_teknisi'],
                $k['nama_teknisi'],
                $k['wilayah'],
                $k['total_tiket'],
                $k['tiket_selesai'],
                $k['avg_response_time_minutes'],
                $k['avg_resolution_time_minutes'],
                $k['dalam_sla_persen'],
                $k['kehadiran_persen'],
                $k['terlambat_kali'],
            ]);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return [
            'content' => $csv,
            'mime' => 'text/csv; charset=UTF-8',
            'filename' => "laporan-operasional-{$periodLabel}.csv",
        ];
    }
}
