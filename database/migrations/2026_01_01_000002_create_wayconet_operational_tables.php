<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jadwal_kerja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_teknisi')->constrained('teknisi')->cascadeOnDelete();
            $table->foreignId('id_shift')->constrained('shift')->restrictOnDelete();
            $table->foreignId('id_wilayah')->constrained('wilayah')->restrictOnDelete();
            $table->date('tanggal');
            $table->timestamps();

            $table->unique(['id_teknisi', 'id_shift', 'tanggal'], 'jadwal_teknisi_shift_tanggal_unique');
        });

        Schema::create('absensi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_teknisi')->constrained('teknisi')->cascadeOnDelete();
            $table->date('tanggal');
            $table->timestamp('jam_masuk')->nullable();
            $table->timestamp('jam_keluar')->nullable();
            $table->decimal('lat_masuk', 10, 7)->nullable();
            $table->decimal('long_masuk', 10, 7)->nullable();
            $table->string('foto_masuk')->nullable();
            $table->decimal('lat_keluar', 10, 7)->nullable();
            $table->decimal('long_keluar', 10, 7)->nullable();
            $table->string('foto_keluar')->nullable();
            $table->enum('status_kehadiran', ['hadir', 'izin', 'sakit', 'alpha'])->default('hadir');
            $table->enum('status_verifikasi', ['menunggu', 'valid', 'ditolak'])->default('menunggu');
            $table->text('alasan_penolakan')->nullable();
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->text('alasan_koreksi')->nullable();
            $table->foreignId('diubah_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('waktu_perubahan')->nullable();
            $table->timestamps();

            $table->unique(['id_teknisi', 'tanggal'], 'absensi_teknisi_tanggal_unique');
        });

        Schema::create('pengajuan_izin', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_teknisi')->constrained('teknisi')->cascadeOnDelete();
            $table->enum('jenis', ['izin', 'sakit']);
            $table->date('tgl_mulai');
            $table->date('tgl_selesai');
            $table->text('alasan');
            $table->string('lampiran')->nullable();
            $table->enum('status', ['menunggu', 'disetujui', 'ditolak'])->default('menunggu');
            $table->text('alasan_penolakan')->nullable();
            $table->foreignId('diproses_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('tiket', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_tiket')->unique();
            $table->foreignId('id_pelanggan')->constrained('pelanggan')->cascadeOnDelete();
            $table->foreignId('id_teknisi')->nullable()->constrained('teknisi')->nullOnDelete();
            $table->enum('jenis', ['instalasi', 'perbaikan', 'relokasi', 'gangguan'])->default('gangguan');
            $table->text('deskripsi');
            $table->enum('status', ['baru', 'ditugaskan', 'dikerjakan', 'selesai'])->default('baru');
            $table->timestamp('waktu_dibuat')->useCurrent();
            $table->timestamp('waktu_ditugaskan')->nullable();
            $table->timestamp('waktu_mulai')->nullable();
            $table->timestamp('waktu_selesai')->nullable();
            $table->string('foto_bukti')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tiket');
        Schema::dropIfExists('pengajuan_izin');
        Schema::dropIfExists('absensi');
        Schema::dropIfExists('jadwal_kerja');
    }
};
