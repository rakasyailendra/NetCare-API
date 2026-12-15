<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teknisi', function (Blueprint $table) {
            $table->string('kode_teknisi', 20)->nullable()->after('id_user');
            $table->foreignId('id_wilayah_default')->nullable()->after('no_hp')->constrained('wilayah')->nullOnDelete();
            $table->unsignedInteger('kuota_izin_tahunan')->default(12)->after('status_duty');
            $table->index('kode_teknisi');
        });

        Schema::table('pelanggan', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('alamat');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
        });

        Schema::table('absensi', function (Blueprint $table) {
            $table->decimal('akurasi_gps_masuk', 8, 2)->nullable()->after('long_masuk');
            $table->unsignedInteger('jarak_masuk_meter')->nullable()->after('akurasi_gps_masuk');
            $table->decimal('akurasi_gps_keluar', 8, 2)->nullable()->after('long_keluar');
            $table->unsignedInteger('jarak_keluar_meter')->nullable()->after('akurasi_gps_keluar');
            $table->boolean('terindikasi_fake_gps')->default(false)->after('foto_keluar');
            $table->unsignedInteger('terlambat_menit')->default(0)->after('terindikasi_fake_gps');
            $table->string('info_perangkat', 120)->nullable()->after('terlambat_menit');
        });

        Schema::table('pengajuan_izin', function (Blueprint $table) {
            $table->string('lampiran_nama', 255)->nullable()->after('lampiran');
            $table->unsignedInteger('lampiran_ukuran')->nullable()->after('lampiran_nama');
            $table->boolean('izinkan_ajukan_ulang')->default(true)->after('alasan_penolakan');
        });

        Schema::table('tiket', function (Blueprint $table) {
            $table->string('judul', 160)->nullable()->after('jenis');
            $table->enum('prioritas', ['tinggi', 'sedang', 'rendah'])->default('sedang')->after('judul');
            $table->unsignedInteger('sla_target_menit')->default(45)->after('prioritas');
        });

        Schema::table('tagihan', function (Blueprint $table) {
            $table->date('tanggal_terbit')->nullable()->after('jumlah');
        });
    }

    public function down(): void
    {
        Schema::table('tagihan', function (Blueprint $table) {
            $table->dropColumn('tanggal_terbit');
        });

        Schema::table('tiket', function (Blueprint $table) {
            $table->dropColumn(['judul', 'prioritas', 'sla_target_menit']);
        });

        Schema::table('pengajuan_izin', function (Blueprint $table) {
            $table->dropColumn(['lampiran_nama', 'lampiran_ukuran', 'izinkan_ajukan_ulang']);
        });

        Schema::table('absensi', function (Blueprint $table) {
            $table->dropColumn([
                'akurasi_gps_masuk',
                'jarak_masuk_meter',
                'akurasi_gps_keluar',
                'jarak_keluar_meter',
                'terindikasi_fake_gps',
                'terlambat_menit',
                'info_perangkat',
            ]);
        });

        Schema::table('pelanggan', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude']);
        });

        Schema::table('teknisi', function (Blueprint $table) {
            $table->dropForeign(['id_wilayah_default']);
            $table->dropColumn(['kode_teknisi', 'id_wilayah_default', 'kuota_izin_tahunan']);
        });
    }
};
