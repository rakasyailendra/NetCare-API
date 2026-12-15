<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tiket', 'catatan_penyelesaian')) {
            Schema::table('tiket', function (Blueprint $table) {
                $table->text('catatan_penyelesaian')->nullable()->after('foto_bukti');
            });
        }

        if (! Schema::hasTable('pengajuan_paket')) {
            Schema::create('pengajuan_paket', function (Blueprint $table) {
                $table->id();
                $table->foreignId('id_pelanggan')->constrained('pelanggan')->cascadeOnDelete();
                $table->foreignId('id_paket_lama')->nullable()->constrained('paket_internet')->nullOnDelete();
                $table->foreignId('id_paket_baru')->constrained('paket_internet')->restrictOnDelete();
                $table->enum('tipe', ['upgrade', 'downgrade', 'ganti_paket', 'pasang_baru'])->default('upgrade');
                $table->text('catatan')->nullable();
                $table->enum('status', ['menunggu', 'disetujui', 'ditolak'])->default('menunggu');
                $table->text('alasan_penolakan')->nullable();
                $table->foreignId('diproses_oleh')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('id_tiket_instalasi')->nullable()->constrained('tiket')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('notifikasi')) {
            Schema::create('notifikasi', function (Blueprint $table) {
                $table->id();
                $table->foreignId('id_user_tujuan')->constrained('users')->cascadeOnDelete();
                $table->foreignId('id_user_pengirim')->nullable()->constrained('users')->nullOnDelete();
                $table->enum('tipe', ['instruksi', 'absensi', 'izin', 'tiket', 'paket', 'pembayaran'])->default('instruksi');
                $table->string('judul', 180);
                $table->text('pesan');
                $table->string('route_tujuan', 120)->nullable();
                $table->string('ref_type', 80)->nullable();
                $table->unsignedBigInteger('ref_id')->nullable();
                $table->timestamp('dibaca_pada')->nullable();
                $table->timestamps();

                $table->index(['id_user_tujuan', 'dibaca_pada']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasi');
        Schema::dropIfExists('pengajuan_paket');
        if (Schema::hasColumn('tiket', 'catatan_penyelesaian')) {
            Schema::table('tiket', function (Blueprint $table) {
                $table->dropColumn('catatan_penyelesaian');
            });
        }
    }
};
