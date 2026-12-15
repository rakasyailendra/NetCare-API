<?php

namespace Database\Seeders;

use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\JadwalKerja;
use App\Models\Notifikasi;
use App\Models\PaketInternet;
use App\Models\Pelanggan;
use App\Models\PengajuanIzin;
use App\Models\PengajuanPaket;
use App\Models\Shift;
use App\Models\Tagihan;
use App\Models\Teknisi;
use App\Models\Tiket;
use App\Models\Transaksi;
use App\Models\User;
use App\Models\Wilayah;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('password123');
        $today = Carbon::today();
        $weekStart = $today->copy()->startOfWeek(Carbon::MONDAY);

        // 1. Wilayah (6 wilayah Surabaya Timur sesuai desain Figma)
        $wilayahData = [
            ['nama_wilayah' => 'Gunung Anyar', 'latitude' => -7.3384000, 'longitude' => 112.7956000, 'radius_meter' => 500],
            ['nama_wilayah' => 'Rungkut', 'latitude' => -7.3208000, 'longitude' => 112.7809000, 'radius_meter' => 500],
            ['nama_wilayah' => 'Wonokromo', 'latitude' => -7.3005000, 'longitude' => 112.7385000, 'radius_meter' => 500],
            ['nama_wilayah' => 'Tenggilis Mejoyo', 'latitude' => -7.3191000, 'longitude' => 112.7580000, 'radius_meter' => 500],
            ['nama_wilayah' => 'Medokan Ayu', 'latitude' => -7.3292000, 'longitude' => 112.8012000, 'radius_meter' => 500],
            ['nama_wilayah' => 'Sukolilo', 'latitude' => -7.2875000, 'longitude' => 112.7968000, 'radius_meter' => 500],
        ];
        $wilayah = [];
        foreach ($wilayahData as $w) {
            $wilayah[] = Wilayah::create($w);
        }

        // 2. Paket Internet (sesuai Laporan Keuangan Figma)
        $paketData = [
            ['nama_paket' => 'Home 20 Mbps', 'kecepatan_mbps' => 20, 'harga' => 185000],
            ['nama_paket' => 'Home 30 Mbps', 'kecepatan_mbps' => 30, 'harga' => 235000],
            ['nama_paket' => 'Home 50 Mbps', 'kecepatan_mbps' => 50, 'harga' => 310000],
            ['nama_paket' => 'Bisnis 100 Mbps', 'kecepatan_mbps' => 100, 'harga' => 650000],
        ];
        $paket = [];
        foreach ($paketData as $p) {
            $paket[] = PaketInternet::create($p);
        }

        // 3. Shift
        $shiftPagi = Shift::create(['nama_shift' => 'Shift Pagi', 'jam_mulai' => '07:00:00', 'jam_selesai' => '15:00:00']);
        $shiftSiang = Shift::create(['nama_shift' => 'Shift Siang', 'jam_mulai' => '13:00:00', 'jam_selesai' => '21:00:00']);
        $shiftMalam = Shift::create(['nama_shift' => 'Shift Malam', 'jam_mulai' => '21:00:00', 'jam_selesai' => '05:00:00']);

        // 4. Users (Superadmin & Admin Operasional)
        $superadmin = User::create([
            'nama' => 'Nadia Kusuma',
            'email' => 'superadmin@wayconet.id',
            'password' => $password,
            'role' => 'superadmin',
        ]);

        $admin = User::create([
            'nama' => 'Sinta Rahma',
            'email' => 'admin@wayconet.id',
            'password' => $password,
            'role' => 'admin_operasional',
        ]);

        // 5. Teknisi Users & Profiles (10 teknisi realistis, menjaga email demo teknisi1..4)
        $teknisiUsers = [
            ['kode' => 'TK-014', 'nama' => 'Bagus Pratama', 'email' => 'teknisi1@wayconet.id', 'no_hp' => '081234567801', 'wilayah' => 1, 'status_duty' => 'on_duty'],
            ['kode' => 'TK-009', 'nama' => 'Dimas Saputra', 'email' => 'teknisi2@wayconet.id', 'no_hp' => '081234567802', 'wilayah' => 0, 'status_duty' => 'on_duty'],
            ['kode' => 'TK-019', 'nama' => 'Hendra Wijaya', 'email' => 'teknisi3@wayconet.id', 'no_hp' => '081234567803', 'wilayah' => 0, 'status_duty' => 'off_duty'],
            ['kode' => 'TK-005', 'nama' => 'Fajar Nugroho', 'email' => 'teknisi4@wayconet.id', 'no_hp' => '081234567804', 'wilayah' => 5, 'status_duty' => 'off_duty'],
            ['kode' => 'TK-021', 'nama' => 'Rizky Hidayat', 'email' => 'teknisi5@wayconet.id', 'no_hp' => '081234567805', 'wilayah' => 4, 'status_duty' => 'on_duty'],
            ['kode' => 'TK-017', 'nama' => 'Yoga Prasetyo', 'email' => 'teknisi6@wayconet.id', 'no_hp' => '081234567806', 'wilayah' => 3, 'status_duty' => 'on_duty'],
            ['kode' => 'TK-002', 'nama' => 'Arif Setiawan', 'email' => 'teknisi7@wayconet.id', 'no_hp' => '081234567807', 'wilayah' => 1, 'status_duty' => 'off_duty'],
            ['kode' => 'TK-011', 'nama' => 'Ilham Maulana', 'email' => 'teknisi8@wayconet.id', 'no_hp' => '081234567808', 'wilayah' => 2, 'status_duty' => 'off_duty'],
            ['kode' => 'TK-006', 'nama' => 'Andi Kurniawan', 'email' => 'teknisi9@wayconet.id', 'no_hp' => '081234567809', 'wilayah' => 2, 'status_duty' => 'on_duty'],
            ['kode' => 'TK-008', 'nama' => 'Galih Ramadhan', 'email' => 'teknisi10@wayconet.id', 'no_hp' => '081234567810', 'wilayah' => 5, 'status_duty' => 'on_duty'],
        ];
        $teknisiList = [];
        foreach ($teknisiUsers as $tu) {
            $u = User::create([
                'nama' => $tu['nama'],
                'email' => $tu['email'],
                'password' => $password,
                'role' => 'teknisi',
            ]);
            $teknisiList[] = Teknisi::create([
                'id_user' => $u->id,
                'kode_teknisi' => $tu['kode'],
                'no_hp' => $tu['no_hp'],
                'id_wilayah_default' => $wilayah[$tu['wilayah']]->id,
                'status_duty' => $tu['status_duty'],
                'kuota_izin_tahunan' => 12,
            ]);
        }

        // 6. Pelanggan Users & Profiles (18 pelanggan tersebar di 6 wilayah)
        $pelangganUsers = [
            ['nama' => 'Dewi Anggraini', 'email' => 'pelanggan1@wayconet.id', 'alamat' => 'Jl. Ngagel Jaya Selatan No. 18, Wonokromo', 'wilayah' => 2, 'paket' => 0, 'status' => 'aktif', 'lat' => -7.2989, 'lng' => 112.7420],
            ['nama' => 'Wahyu Setiadi', 'email' => 'pelanggan2@wayconet.id', 'alamat' => 'Jl. Medokan Asri Timur IX No. 4, Medokan Ayu', 'wilayah' => 4, 'paket' => 1, 'status' => 'aktif', 'lat' => -7.3285, 'lng' => 112.8025],
            ['nama' => 'Siti Rahayu', 'email' => 'pelanggan3@wayconet.id', 'alamat' => 'Jl. Tenggilis Lama IIIB No. 12, Tenggilis Mejoyo', 'wilayah' => 3, 'paket' => 1, 'status' => 'tunggakan', 'lat' => -7.3185, 'lng' => 112.7595],
            ['nama' => 'Budi Santoso', 'email' => 'pelanggan4@wayconet.id', 'alamat' => 'Jl. Rungkut Asri Utara No. 22, Rungkut', 'wilayah' => 1, 'paket' => 2, 'status' => 'aktif', 'lat' => -7.3215, 'lng' => 112.7820],
            ['nama' => 'Rina Marlina', 'email' => 'pelanggan5@wayconet.id', 'alamat' => 'Jl. Keputih Tegal Timur No. 7, Sukolilo', 'wilayah' => 5, 'paket' => 0, 'status' => 'aktif', 'lat' => -7.2890, 'lng' => 112.7985],
            ['nama' => 'Yusuf Hakim', 'email' => 'pelanggan6@wayconet.id', 'alamat' => 'Perum Gunung Anyar Emas Blok C-9, Gunung Anyar', 'wilayah' => 0, 'paket' => 2, 'status' => 'tunggakan', 'lat' => -7.3395, 'lng' => 112.7962],
            ['nama' => 'Maya Lestari', 'email' => 'pelanggan7@wayconet.id', 'alamat' => 'Jl. Jagir Wonokromo Wetan No. 51, Wonokromo', 'wilayah' => 2, 'paket' => 1, 'status' => 'aktif', 'lat' => -7.3025, 'lng' => 112.7405],
            ['nama' => 'Surya Saputra', 'email' => 'pelanggan8@wayconet.id', 'alamat' => 'Jl. Raya Gunung Anyar Sawah No. 102, Gunung Anyar', 'wilayah' => 0, 'paket' => 0, 'status' => 'berhenti', 'lat' => -7.3402, 'lng' => 112.7990],
            ['nama' => 'Hendra Kusuma', 'email' => 'pelanggan9@wayconet.id', 'alamat' => 'Jl. Rungkut Madya No. 65, Rungkut', 'wilayah' => 1, 'paket' => 3, 'status' => 'aktif', 'lat' => -7.3240, 'lng' => 112.7850],
            ['nama' => 'Novi Andriani', 'email' => 'pelanggan10@wayconet.id', 'alamat' => 'Jl. Wiguna Tengah VII No. 14, Gunung Anyar', 'wilayah' => 0, 'paket' => 0, 'status' => 'berhenti', 'lat' => -7.3372, 'lng' => 112.7941],
            ['nama' => 'Agus Salim', 'email' => 'pelanggan11@wayconet.id', 'alamat' => 'Jl. Penjaringan Sari Blok E-5, Rungkut', 'wilayah' => 1, 'paket' => 1, 'status' => 'tunggakan', 'lat' => -7.3192, 'lng' => 112.7834],
            ['nama' => 'Lina Susanti', 'email' => 'pelanggan12@wayconet.id', 'alamat' => 'Jl. Kutisari Selatan No. 31, Tenggilis Mejoyo', 'wilayah' => 3, 'paket' => 2, 'status' => 'aktif', 'lat' => -7.3220, 'lng' => 112.7565],
            ['nama' => 'Taufik Hidayat', 'email' => 'pelanggan13@wayconet.id', 'alamat' => 'Jl. Arief Rahman Hakim No. 88, Sukolilo', 'wilayah' => 5, 'paket' => 3, 'status' => 'aktif', 'lat' => -7.2861, 'lng' => 112.7945],
            ['nama' => 'Eko Prasetyo', 'email' => 'pelanggan14@wayconet.id', 'alamat' => 'Jl. Medokan Semampir No. 17, Medokan Ayu', 'wilayah' => 4, 'paket' => 0, 'status' => 'aktif', 'lat' => -7.3304, 'lng' => 112.8035],
            ['nama' => 'Putri Maharani', 'email' => 'pelanggan15@wayconet.id', 'alamat' => 'Jl. Raya Darmo Permai No. 40, Wonokromo', 'wilayah' => 2, 'paket' => 3, 'status' => 'tunggakan', 'lat' => -7.2995, 'lng' => 112.7365],
            ['nama' => 'Feri Gunawan', 'email' => 'pelanggan16@wayconet.id', 'alamat' => 'Jl. Puri Gunung Anyar Regency B-12, Gunung Anyar', 'wilayah' => 0, 'paket' => 1, 'status' => 'aktif', 'lat' => -7.3360, 'lng' => 112.7928],
            ['nama' => 'Ratna Dewi', 'email' => 'pelanggan17@wayconet.id', 'alamat' => 'Jl. Kendangsari Industri No. 19, Tenggilis Mejoyo', 'wilayah' => 3, 'paket' => 3, 'status' => 'aktif', 'lat' => -7.3170, 'lng' => 112.7550],
            ['nama' => 'Darmawan Putra', 'email' => 'pelanggan18@wayconet.id', 'alamat' => 'Jl. Klampis Jaya No. 92, Sukolilo', 'wilayah' => 5, 'paket' => 2, 'status' => 'aktif', 'lat' => -7.2845, 'lng' => 112.7912],
        ];
        $pelangganList = [];
        foreach ($pelangganUsers as $pu) {
            $u = User::create([
                'nama' => $pu['nama'],
                'email' => $pu['email'],
                'password' => $password,
                'role' => 'pelanggan',
            ]);
            $pelangganList[] = Pelanggan::create([
                'id_user' => $u->id,
                'alamat' => $pu['alamat'],
                'latitude' => $pu['lat'],
                'longitude' => $pu['lng'],
                'id_wilayah' => $wilayah[$pu['wilayah']]->id,
                'id_paket' => $paket[$pu['paket']]->id,
                'status_langganan' => $pu['status'],
            ]);
        }

        // 7. Jadwal Kerja (minggu lalu & minggu ini: Senin-Minggu)
        foreach ($teknisiList as $idx => $tek) {
            $wId = $tek->id_wilayah_default;
            for ($dayOffset = -7; $dayOffset <= 6; $dayOffset++) {
                $date = $weekStart->copy()->addDays($dayOffset);
                $dow = $date->dayOfWeekIso; // 1=Mon .. 7=Sun
                // Give realistic days off on weekends for most technicians
                if ($dow === 6 && $idx < 6) {
                    continue;
                }
                if ($dow === 7 && $idx !== 6 && $idx !== 7) {
                    continue;
                }
                $shiftId = ($idx === 7 || ($idx === 4 && $dow <= 2) || ($idx === 0 && $dow >= 4 && $dow <= 5))
                    ? $shiftSiang->id
                    : $shiftPagi->id;

                JadwalKerja::create([
                    'id_teknisi' => $tek->id,
                    'id_shift' => $shiftId,
                    'id_wilayah' => $wId,
                    'tanggal' => $date->toDateString(),
                ]);
            }
        }

        // 8. Sample selfie PNGs in public storage when not running unit tests
        $samplePhotos = [];
        if (! app()->runningUnitTests()) {
            $png1x1 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
            foreach (['bagus_in.png', 'dimas_in.png', 'rizky_in.png', 'yoga_in.png', 'andi_in.png', 'galih_in.png'] as $fn) {
                $path = 'absensi/' . $fn;
                if (! Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->put($path, $png1x1);
                }
                $samplePhotos[$fn] = $path;
            }
            if (! Storage::disk('public')->exists('izin/surat-dokter-arif-setiawan.pdf')) {
                Storage::disk('public')->put('izin/surat-dokter-arif-setiawan.pdf', '%PDF-1.4 Sample Surat Dokter');
            }
        }

        // 9. Absensi Hari Ini (sesuai skenario Figma: Terverifikasi, Menunggu 12 mnt terlambat, Lokasi palsu, Di luar radius, Izin, Sakit, Alpha, Belum mulai)
        $absensiToday1 = Absensi::create([
            'id_teknisi' => $teknisiList[0]->id, // Bagus Pratama (Rungkut) — Terverifikasi
            'tanggal' => $today->toDateString(),
            'jam_masuk' => $today->copy()->setTime(6, 52, 18),
            'lat_masuk' => -7.3219000,
            'long_masuk' => 112.7815000,
            'akurasi_gps_masuk' => 8.0,
            'jarak_masuk_meter' => 138,
            'foto_masuk' => $samplePhotos['bagus_in.png'] ?? null,
            'terindikasi_fake_gps' => false,
            'terlambat_menit' => 0,
            'info_perangkat' => 'Android 14 · v2.3.0',
            'status_kehadiran' => 'hadir',
            'status_verifikasi' => 'valid',
            'diverifikasi_oleh' => $admin->id,
        ]);

        Absensi::create([
            'id_teknisi' => $teknisiList[1]->id, // Dimas Saputra (Gunung Anyar) — Menunggu, 12 mnt terlambat, 312m
            'tanggal' => $today->toDateString(),
            'jam_masuk' => $today->copy()->setTime(7, 12, 41),
            'lat_masuk' => -7.3358000,
            'long_masuk' => 112.7966000,
            'akurasi_gps_masuk' => 9.0,
            'jarak_masuk_meter' => 312,
            'foto_masuk' => $samplePhotos['dimas_in.png'] ?? null,
            'terindikasi_fake_gps' => false,
            'terlambat_menit' => 12,
            'info_perangkat' => 'Android 14 · v2.3.0',
            'status_kehadiran' => 'hadir',
            'status_verifikasi' => 'menunggu',
        ]);

        Absensi::create([
            'id_teknisi' => $teknisiList[2]->id, // Hendra Wijaya — Alpha
            'tanggal' => $today->toDateString(),
            'status_kehadiran' => 'alpha',
            'status_verifikasi' => 'valid',
            'diverifikasi_oleh' => $admin->id,
        ]);

        Absensi::create([
            'id_teknisi' => $teknisiList[3]->id, // Fajar Nugroho — Izin
            'tanggal' => $today->toDateString(),
            'status_kehadiran' => 'izin',
            'status_verifikasi' => 'valid',
            'diverifikasi_oleh' => $admin->id,
        ]);

        Absensi::create([
            'id_teknisi' => $teknisiList[4]->id, // Rizky Hidayat (Medokan Ayu) — Terverifikasi 140m
            'tanggal' => $today->toDateString(),
            'jam_masuk' => $today->copy()->setTime(6, 47, 12),
            'lat_masuk' => -7.3282000,
            'long_masuk' => 112.8019000,
            'akurasi_gps_masuk' => 7.5,
            'jarak_masuk_meter' => 140,
            'foto_masuk' => $samplePhotos['rizky_in.png'] ?? null,
            'terindikasi_fake_gps' => false,
            'terlambat_menit' => 0,
            'info_perangkat' => 'Android 13 · v2.3.0',
            'status_kehadiran' => 'hadir',
            'status_verifikasi' => 'valid',
            'diverifikasi_oleh' => $admin->id,
        ]);

        Absensi::create([
            'id_teknisi' => $teknisiList[5]->id, // Yoga Prasetyo (Tenggilis Mejoyo) — Terindikasi lokasi palsu!
            'tanggal' => $today->toDateString(),
            'jam_masuk' => $today->copy()->setTime(6, 58, 5),
            'lat_masuk' => -7.3191000,
            'long_masuk' => 112.7580000,
            'akurasi_gps_masuk' => 1.0,
            'jarak_masuk_meter' => 1240,
            'foto_masuk' => $samplePhotos['yoga_in.png'] ?? null,
            'terindikasi_fake_gps' => true,
            'terlambat_menit' => 0,
            'info_perangkat' => 'Android 12 · v2.2.9',
            'status_kehadiran' => 'hadir',
            'status_verifikasi' => 'menunggu',
        ]);

        Absensi::create([
            'id_teknisi' => $teknisiList[6]->id, // Arif Setiawan — Sakit
            'tanggal' => $today->toDateString(),
            'status_kehadiran' => 'sakit',
            'status_verifikasi' => 'valid',
            'diverifikasi_oleh' => $admin->id,
        ]);

        // Ilham Maulana ($teknisiList[7]) intentionally has NO record today -> "Belum mulai" (Shift Siang)

        Absensi::create([
            'id_teknisi' => $teknisiList[8]->id, // Andi Kurniawan (Wonokromo) — Menunggu, Dalam radius 88m
            'tanggal' => $today->toDateString(),
            'jam_masuk' => $today->copy()->setTime(6, 55, 22),
            'lat_masuk' => -7.3000000,
            'long_masuk' => 112.7391000,
            'akurasi_gps_masuk' => 6.0,
            'jarak_masuk_meter' => 88,
            'foto_masuk' => $samplePhotos['andi_in.png'] ?? null,
            'terindikasi_fake_gps' => false,
            'terlambat_menit' => 0,
            'info_perangkat' => 'Android 14 · v2.3.0',
            'status_kehadiran' => 'hadir',
            'status_verifikasi' => 'menunggu',
        ]);

        Absensi::create([
            'id_teknisi' => $teknisiList[9]->id, // Galih Ramadhan (Sukolilo) — Menunggu, Di luar radius 1,2 km
            'tanggal' => $today->toDateString(),
            'jam_masuk' => $today->copy()->setTime(7, 3, 15),
            'lat_masuk' => -7.2775000,
            'long_masuk' => 112.7920000,
            'akurasi_gps_masuk' => 14.0,
            'jarak_masuk_meter' => 1210,
            'foto_masuk' => $samplePhotos['galih_in.png'] ?? null,
            'terindikasi_fake_gps' => false,
            'terlambat_menit' => 3,
            'info_perangkat' => 'Android 14 · v2.3.0',
            'status_kehadiran' => 'hadir',
            'status_verifikasi' => 'menunggu',
        ]);

        // Historical attendance for current month & last month (with both check-in and check-out!)
        for ($d = 1; $d <= 12; $d++) {
            $date = $today->copy()->subDays($d);
            if ($date->isSunday()) {
                continue;
            }
            foreach ($teknisiList as $idx => $tek) {
                $status = 'hadir';
                if ($idx === 3 && $d === 2) {
                    $status = 'sakit';
                } elseif ($idx === 2 && $d === 4) {
                    $status = 'alpha';
                } elseif ($idx === 6 && $d === 5) {
                    $status = 'izin';
                }
                $wObj = $tek->wilayahDefault;
                $late = ($idx === 1 && $d % 3 === 0) ? 14 : (($idx === 2 && $d % 2 === 0) ? 19 : 0);

                Absensi::create([
                    'id_teknisi' => $tek->id,
                    'tanggal' => $date->toDateString(),
                    'jam_masuk' => $status === 'hadir' ? $date->copy()->setTime(7, $late) : null,
                    'jam_keluar' => $status === 'hadir' ? $date->copy()->setTime(15, 10 + ($idx % 15)) : null,
                    'lat_masuk' => $status === 'hadir' ? $wObj->latitude + 0.0004 : null,
                    'long_masuk' => $status === 'hadir' ? $wObj->longitude - 0.0003 : null,
                    'akurasi_gps_masuk' => $status === 'hadir' ? 8.5 : null,
                    'jarak_masuk_meter' => $status === 'hadir' ? (90 + $idx * 25) : null,
                    'foto_masuk' => $status === 'hadir' ? ($samplePhotos['bagus_in.png'] ?? null) : null,
                    'lat_keluar' => $status === 'hadir' ? $wObj->latitude + 0.0005 : null,
                    'long_keluar' => $status === 'hadir' ? $wObj->longitude - 0.0002 : null,
                    'akurasi_gps_keluar' => $status === 'hadir' ? 10.2 : null,
                    'jarak_keluar_meter' => $status === 'hadir' ? (110 + $idx * 20) : null,
                    'foto_keluar' => $status === 'hadir' ? ($samplePhotos['rizky_in.png'] ?? null) : null,
                    'terlambat_menit' => $late,
                    'info_perangkat' => 'Android 14 · v2.3.0',
                    'status_kehadiran' => $status,
                    'status_verifikasi' => 'valid',
                    'diverifikasi_oleh' => $admin->id,
                ]);
            }
        }

        // 10. Pengajuan Izin & Sakit
        PengajuanIzin::create([
            'id_teknisi' => $teknisiList[6]->id, // Arif Setiawan — Menunggu (Sakit)
            'jenis' => 'sakit',
            'tgl_mulai' => $today->copy()->addDay()->toDateString(),
            'tgl_selesai' => $today->copy()->addDays(2)->toDateString(),
            'alasan' => 'Demam tinggi sejak Minggu malam. Sudah periksa ke klinik dan disarankan istirahat dua hari.',
            'lampiran' => ! app()->runningUnitTests() ? 'izin/surat-dokter-arif-setiawan.pdf' : null,
            'lampiran_nama' => 'surat-dokter-arif-setiawan.pdf',
            'lampiran_ukuran' => 421888,
            'status' => 'menunggu',
        ]);

        PengajuanIzin::create([
            'id_teknisi' => $teknisiList[3]->id, // Fajar Nugroho — Menunggu (Izin)
            'jenis' => 'izin',
            'tgl_mulai' => $today->copy()->addDays(2)->toDateString(),
            'tgl_selesai' => $today->copy()->addDays(3)->toDateString(),
            'alasan' => 'Keperluan keluarga mendadak di luar kota.',
            'status' => 'menunggu',
        ]);

        PengajuanIzin::create([
            'id_teknisi' => $teknisiList[9]->id, // Galih Ramadhan — Menunggu (Izin)
            'jenis' => 'izin',
            'tgl_mulai' => $today->copy()->addDays(5)->toDateString(),
            'tgl_selesai' => $today->copy()->addDays(5)->toDateString(),
            'alasan' => 'Mengurus perpanjangan SIM dan STNK kendaraan dinas.',
            'status' => 'menunggu',
        ]);

        // Processed leaves (for "Diproses 7 hari terakhir" section)
        PengajuanIzin::create([
            'id_teknisi' => $teknisiList[4]->id, // Rizky Hidayat
            'jenis' => 'izin',
            'tgl_mulai' => $today->copy()->subDays(5)->toDateString(),
            'tgl_selesai' => $today->copy()->subDays(5)->toDateString(),
            'alasan' => 'Acara wisuda adik',
            'status' => 'disetujui',
            'diproses_oleh' => $superadmin->id,
        ]);

        PengajuanIzin::create([
            'id_teknisi' => $teknisiList[7]->id, // Ilham Maulana
            'jenis' => 'sakit',
            'tgl_mulai' => $today->copy()->subDays(6)->toDateString(),
            'tgl_selesai' => $today->copy()->subDays(5)->toDateString(),
            'alasan' => 'Radang tenggorokan',
            'status' => 'disetujui',
            'diproses_oleh' => $admin->id,
        ]);

        PengajuanIzin::create([
            'id_teknisi' => $teknisiList[2]->id, // Hendra Wijaya
            'jenis' => 'izin',
            'tgl_mulai' => $today->copy()->subDays(3)->toDateString(),
            'tgl_selesai' => $today->copy()->subDays(3)->toDateString(),
            'alasan' => 'Izin keperluan pribadi mendadak',
            'status' => 'ditolak',
            'alasan_penolakan' => 'Pengajuan mendadak tanpa pengganti shift di wilayah Gunung Anyar.',
            'diproses_oleh' => $admin->id,
        ]);

        // 11. Tiket (baru, ditugaskan, dikerjakan, selesai — current month & prev month!)
        $activeTickets = [
            ['no' => 'TKT-2612-0043', 'pel' => 0, 'tek' => null, 'jenis' => 'gangguan', 'judul' => 'Internet mati total', 'prio' => 'tinggi', 'desc' => 'Lampu LOS di modem merah sejak 10.10, semua perangkat tidak bisa terhubung.', 'status' => 'baru', 'minsAgo' => 12],
            ['no' => 'TKT-2612-0042', 'pel' => 1, 'tek' => null, 'jenis' => 'perbaikan', 'judul' => 'Internet lambat', 'prio' => 'sedang', 'desc' => 'Kecepatan unduh turun di bawah 4 Mbps sejak pagi, streaming terputus-putus.', 'status' => 'baru', 'minsAgo' => 44],
            ['no' => 'TKT-2612-0040', 'pel' => 2, 'tek' => null, 'jenis' => 'gangguan', 'judul' => 'Putus-nyambung', 'prio' => 'sedang', 'desc' => 'Koneksi WiFi sering putus setiap 10 menit lalu tersambung lagi.', 'status' => 'baru', 'minsAgo' => 51],
            ['no' => 'TKT-2612-0038', 'pel' => 3, 'tek' => null, 'jenis' => 'relokasi', 'judul' => 'Pindah lokasi modem', 'prio' => 'rendah', 'desc' => 'Mohon bantuan pemindahan router ONT dari ruang tamu ke ruang kerja lantai 2.', 'status' => 'baru', 'minsAgo' => 80],
            ['no' => 'TKT-2612-0037', 'pel' => 4, 'tek' => null, 'jenis' => 'gangguan', 'judul' => 'Internet mati total', 'prio' => 'tinggi', 'desc' => 'Kabel fiber di depan rumah tertarik truk sehingga internet mati total.', 'status' => 'baru', 'minsAgo' => 94],
            ['no' => 'TKT-2612-0036', 'pel' => 5, 'tek' => null, 'jenis' => 'instalasi', 'judul' => 'Upgrade paket & ganti ONT', 'prio' => 'rendah', 'desc' => 'Penggantian perangkat ONT dual-band untuk paket Home 50 Mbps.', 'status' => 'baru', 'minsAgo' => 125],
            ['no' => 'TKT-2612-0035', 'pel' => 6, 'tek' => null, 'jenis' => 'perbaikan', 'judul' => 'Internet lambat', 'prio' => 'sedang', 'desc' => 'Latency tinggi saat video conference kerja dari rumah.', 'status' => 'baru', 'minsAgo' => 160],
        ];
        foreach ($activeTickets as $at) {
            Tiket::create([
                'nomor_tiket' => $at['no'],
                'id_pelanggan' => $pelangganList[$at['pel']]->id,
                'id_teknisi' => null,
                'jenis' => $at['jenis'],
                'judul' => $at['judul'],
                'prioritas' => $at['prio'],
                'sla_target_menit' => $at['prio'] === 'tinggi' ? 30 : ($at['prio'] === 'rendah' ? 60 : 45),
                'deskripsi' => $at['desc'],
                'status' => 'baru',
                'waktu_dibuat' => now()->subMinutes($at['minsAgo']),
            ]);
        }

        // Assigned & In-progress tickets
        Tiket::create([
            'nomor_tiket' => 'TKT-2612-0031',
            'id_pelanggan' => $pelangganList[8]->id,
            'id_teknisi' => $teknisiList[0]->id, // Bagus Pratama
            'jenis' => 'gangguan',
            'judul' => 'Kabel dropcore putus',
            'prioritas' => 'tinggi',
            'sla_target_menit' => 30,
            'deskripsi' => 'Kabel dropcore terputus terkena dahan pohon di depan rumah.',
            'status' => 'ditugaskan',
            'waktu_dibuat' => now()->subHours(2),
            'waktu_ditugaskan' => now()->subHours(1)->subMinutes(40),
        ]);

        Tiket::create([
            'nomor_tiket' => 'TKT-2612-0030',
            'id_pelanggan' => $pelangganList[12]->id,
            'id_teknisi' => $teknisiList[9]->id, // Galih Ramadhan
            'jenis' => 'instalasi',
            'judul' => 'Instalasi baru Bisnis 100 Mbps',
            'prioritas' => 'sedang',
            'sla_target_menit' => 45,
            'deskripsi' => 'Pemasangan titik baru paket Bisnis 100 Mbps kantor cabang Sukolilo.',
            'status' => 'dikerjakan',
            'waktu_dibuat' => now()->subHours(3),
            'waktu_ditugaskan' => now()->subHours(2)->subMinutes(45),
            'waktu_mulai' => now()->subHours(2)->subMinutes(15),
        ]);

        Tiket::create([
            'nomor_tiket' => 'TKT-2612-0029',
            'id_pelanggan' => $pelangganList[5]->id,
            'id_teknisi' => $teknisiList[0]->id, // Bagus Pratama (2 active tickets)
            'jenis' => 'perbaikan',
            'judul' => 'Redaman tinggi ODP Gunung Anyar',
            'prioritas' => 'tinggi',
            'sla_target_menit' => 30,
            'deskripsi' => 'Redaman sinyal mencapai -29 dBm, perlu splicing ulang di ODP.',
            'status' => 'dikerjakan',
            'waktu_dibuat' => now()->subHours(4),
            'waktu_ditugaskan' => now()->subHours(3)->subMinutes(45),
            'waktu_mulai' => now()->subHours(3)->subMinutes(10),
        ]);

        // Completed tickets across current month and previous month for rich operational & regional analytics
        $completedDefs = [
            // Current month
            ['pel' => 0, 'tek' => 4, 'jenis' => 'gangguan', 'judul' => 'Internet mati total', 'prio' => 'tinggi', 'daysAgo' => 1, 'resp' => 24, 'res' => 48],
            ['pel' => 5, 'tek' => 1, 'jenis' => 'gangguan', 'judul' => 'Internet mati total', 'prio' => 'tinggi', 'daysAgo' => 2, 'resp' => 52, 'res' => 64],
            ['pel' => 7, 'tek' => 1, 'jenis' => 'perbaikan', 'judul' => 'Internet lambat', 'prio' => 'sedang', 'daysAgo' => 2, 'resp' => 48, 'res' => 60],
            ['pel' => 9, 'tek' => 2, 'jenis' => 'gangguan', 'judul' => 'Putus-nyambung', 'prio' => 'tinggi', 'daysAgo' => 3, 'resp' => 61, 'res' => 79],
            ['pel' => 15, 'tek' => 1, 'jenis' => 'gangguan', 'judul' => 'Internet mati total', 'prio' => 'tinggi', 'daysAgo' => 4, 'resp' => 38, 'res' => 55],
            ['pel' => 3, 'tek' => 0, 'jenis' => 'perbaikan', 'judul' => 'Internet lambat', 'prio' => 'sedang', 'daysAgo' => 3, 'resp' => 32, 'res' => 58],
            ['pel' => 8, 'tek' => 0, 'jenis' => 'instalasi', 'judul' => 'Instalasi baru', 'prio' => 'rendah', 'daysAgo' => 5, 'resp' => 35, 'res' => 62],
            ['pel' => 10, 'tek' => 0, 'jenis' => 'gangguan', 'judul' => 'Kabel putus', 'prio' => 'tinggi', 'daysAgo' => 6, 'resp' => 47, 'res' => 70],
            ['pel' => 6, 'tek' => 8, 'jenis' => 'relokasi', 'judul' => 'Pindah lokasi modem', 'prio' => 'rendah', 'daysAgo' => 4, 'resp' => 36, 'res' => 61],
            ['pel' => 14, 'tek' => 8, 'jenis' => 'gangguan', 'judul' => 'Internet mati total', 'prio' => 'tinggi', 'daysAgo' => 5, 'resp' => 28, 'res' => 54],
            ['pel' => 2, 'tek' => 5, 'jenis' => 'perbaikan', 'judul' => 'Internet lambat', 'prio' => 'sedang', 'daysAgo' => 6, 'resp' => 41, 'res' => 57],
            ['pel' => 1, 'tek' => 4, 'jenis' => 'gangguan', 'judul' => 'Putus-nyambung', 'prio' => 'sedang', 'daysAgo' => 7, 'resp' => 31, 'res' => 52],
            ['pel' => 12, 'tek' => 9, 'jenis' => 'instalasi', 'judul' => 'Instalasi baru', 'prio' => 'rendah', 'daysAgo' => 8, 'resp' => 34, 'res' => 50],
            // Previous month (for comparison charts!)
            ['pel' => 5, 'tek' => 1, 'jenis' => 'gangguan', 'judul' => 'Internet mati total', 'prio' => 'tinggi', 'daysAgo' => 34, 'resp' => 55, 'res' => 68],
            ['pel' => 7, 'tek' => 2, 'jenis' => 'perbaikan', 'judul' => 'Internet lambat', 'prio' => 'sedang', 'daysAgo' => 36, 'resp' => 58, 'res' => 75],
            ['pel' => 3, 'tek' => 0, 'jenis' => 'gangguan', 'judul' => 'Internet mati total', 'prio' => 'tinggi', 'daysAgo' => 38, 'resp' => 44, 'res' => 60],
            ['pel' => 1, 'tek' => 4, 'jenis' => 'gangguan', 'judul' => 'Putus-nyambung', 'prio' => 'sedang', 'daysAgo' => 40, 'resp' => 42, 'res' => 54],
            ['pel' => 0, 'tek' => 8, 'jenis' => 'perbaikan', 'judul' => 'Internet lambat', 'prio' => 'sedang', 'daysAgo' => 42, 'resp' => 46, 'res' => 59],
            ['pel' => 12, 'tek' => 9, 'jenis' => 'instalasi', 'judul' => 'Instalasi baru', 'prio' => 'rendah', 'daysAgo' => 45, 'resp' => 49, 'res' => 63],
            ['pel' => 11, 'tek' => 5, 'jenis' => 'relokasi', 'judul' => 'Pindah lokasi modem', 'prio' => 'rendah', 'daysAgo' => 47, 'resp' => 51, 'res' => 66],
            ['pel' => 9, 'tek' => 2, 'jenis' => 'gangguan', 'judul' => 'Internet mati total', 'prio' => 'tinggi', 'daysAgo' => 49, 'resp' => 53, 'res' => 78],
        ];
        foreach ($completedDefs as $i => $ct) {
            $created = $today->copy()->subDays($ct['daysAgo'])->setTime(9, 0);
            $assigned = $created->copy()->addMinutes(8);
            $started = $assigned->copy()->addMinutes($ct['resp']);
            $finished = $started->copy()->addMinutes($ct['res']);
            Tiket::create([
                'nomor_tiket' => 'TKT-' . $created->format('ym') . '-' . str_pad((string) ($i + 100), 4, '0', STR_PAD_LEFT),
                'id_pelanggan' => $pelangganList[$ct['pel']]->id,
                'id_teknisi' => $teknisiList[$ct['tek']]->id,
                'jenis' => $ct['jenis'],
                'judul' => $ct['judul'],
                'prioritas' => $ct['prio'],
                'sla_target_menit' => $ct['prio'] === 'tinggi' ? 30 : ($ct['prio'] === 'rendah' ? 60 : 45),
                'deskripsi' => $ct['judul'] . ' — penanganan selesai di lokasi pelanggan.',
                'status' => 'selesai',
                'waktu_dibuat' => $created,
                'waktu_ditugaskan' => $assigned,
                'waktu_mulai' => $started,
                'waktu_selesai' => $finished,
            ]);
        }

        // 12. Tagihan & Transaksi (4 bulan terakhir: QRIS, Virtual Account, Minimarket)
        $months = [
            $today->copy()->subMonths(3),
            $today->copy()->subMonths(2),
            $today->copy()->subMonth(),
            $today->copy(),
        ];
        $methods = ['QRIS', 'QRIS', 'QRIS', 'Virtual Account', 'Virtual Account', 'Minimarket'];

        foreach ($months as $mIdx => $monthDate) {
            $periode = $monthDate->format('Y-m');
            $tglTerbit = $monthDate->copy()->day(1);
            $jatuhTempo = $monthDate->copy()->day(15);

            foreach ($pelangganList as $pIdx => $pel) {
                $harga = $pel->paket->harga;
                $isCurrentMonth = $mIdx === 3;
                $isOverdueCustomer = in_array($pel->status_langganan, ['tunggakan', 'berhenti'], true);

                $isPaid = true;
                // pelanggan1 always has 1 unpaid bill in current month for payment demo & tests
                if ($isCurrentMonth && ($pIdx === 0 || $isOverdueCustomer)) {
                    $isPaid = false;
                } elseif ($mIdx === 2 && $pel->status_langganan === 'tunggakan') {
                    $isPaid = false;
                }

                $tagihan = Tagihan::create([
                    'id_pelanggan' => $pel->id,
                    'periode' => $periode,
                    'jumlah' => $harga,
                    'tanggal_terbit' => $tglTerbit->toDateString(),
                    'jatuh_tempo' => $jatuhTempo->toDateString(),
                    'status' => $isPaid ? 'lunas' : 'belum_bayar',
                ]);

                if ($isPaid) {
                    $metode = $methods[($pIdx + $mIdx) % count($methods)];
                    $daysToPay = match ($metode) {
                        'QRIS' => 2 + ($pIdx % 3),
                        'Virtual Account' => 6 + ($pIdx % 4),
                        default => 9 + ($pIdx % 4),
                    };
                    Transaksi::create([
                        'id_tagihan' => $tagihan->id,
                        'metode_bayar' => $metode,
                        'jumlah_bayar' => $harga,
                        'waktu_bayar' => $tglTerbit->copy()->addDays($daysToPay)->setTime(10 + ($pIdx % 8), 15),
                        'status' => 'sukses',
                    ]);
                }
            }
        }

        // Sample Audit Log
        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'verify_attendance',
            'auditable_type' => Absensi::class,
            'auditable_id' => $absensiToday1->id,
            'old_values' => ['status_verifikasi' => 'menunggu'],
            'new_values' => ['status_verifikasi' => 'valid'],
            'reason' => 'Lokasi GPS sesuai radius wilayah Rungkut (138 m)',
        ]);

        // 13. Sample Pengajuan Paket Pelanggan (terhubung ke Admin Dashboard)
        PengajuanPaket::create([
            'id_pelanggan' => $pelangganList[1]->id, // Wahyu Setiadi: Home 30 -> Home 50
            'id_paket_lama' => $paket[1]->id,
            'id_paket_baru' => $paket[2]->id,
            'tipe' => 'upgrade',
            'catatan' => 'Butuh bandwidth lebih stabil untuk WFH dan meeting video harian.',
            'status' => 'menunggu',
        ]);

        PengajuanPaket::create([
            'id_pelanggan' => $pelangganList[3]->id, // Budi Santoso: Home 30 -> Home 50 (sudah disetujui)
            'id_paket_lama' => $paket[1]->id,
            'id_paket_baru' => $paket[2]->id,
            'tipe' => 'upgrade',
            'catatan' => 'Upgrade paket keluarga.',
            'status' => 'disetujui',
            'diproses_oleh' => $admin->id,
        ]);

        // 14. Sample Notifikasi & Instruksi Awal Antar Role
        Notifikasi::create([
            'id_user_tujuan' => $teknisiList[0]->id_user,
            'id_user_pengirim' => $admin->id,
            'tipe' => 'absensi',
            'judul' => 'Absensi Masuk Terverifikasi',
            'pesan' => 'Absensi masuk Anda pukul 06:52 WIB di wilayah Rungkut dinyatakan VALID. Selamat bertugas!',
            'route_tujuan' => 'absensi',
        ]);

        Notifikasi::create([
            'id_user_tujuan' => $teknisiList[2]->id_user,
            'id_user_pengirim' => $admin->id,
            'tipe' => 'instruksi',
            'judul' => 'Instruksi Admin: Segera Cek Absensi',
            'pesan' => 'Halo Hendra, Anda belum tercatat absen masuk hari ini. Mohon segera lakukan absensi atau ajukan izin jika berhalangan.',
            'route_tujuan' => 'absensi',
        ]);

        Notifikasi::create([
            'id_user_tujuan' => $pelangganList[0]->id_user,
            'id_user_pengirim' => $admin->id,
            'tipe' => 'pembayaran',
            'judul' => 'Pengingat Tagihan Bulan Ini',
            'pesan' => 'Tagihan layanan Home 20 Mbps periode bulan ini sudah tersedia. Bayar mudah via QRIS atau Virtual Account.',
            'route_tujuan' => 'tagihan',
        ]);

        Notifikasi::create([
            'id_user_tujuan' => $admin->id,
            'id_user_pengirim' => $pelangganList[1]->id_user,
            'tipe' => 'paket',
            'judul' => 'Pengajuan Upgrade Paket — Wahyu Setiadi',
            'pesan' => 'Wahyu Setiadi mengajukan upgrade paket ke Home 50 Mbps. Silakan tinjau di menu Pengajuan Paket.',
            'route_tujuan' => '/admin/package-requests',
        ]);
    }
}
