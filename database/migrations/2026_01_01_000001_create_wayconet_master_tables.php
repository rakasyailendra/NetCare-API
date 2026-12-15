<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wilayah', function (Blueprint $table) {
            $table->id();
            $table->string('nama_wilayah');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius_meter')->default(500);
            $table->timestamps();
        });

        Schema::create('paket_internet', function (Blueprint $table) {
            $table->id();
            $table->string('nama_paket');
            $table->unsignedInteger('kecepatan_mbps');
            $table->decimal('harga', 12, 2);
            $table->timestamps();
        });

        Schema::create('shift', function (Blueprint $table) {
            $table->id();
            $table->string('nama_shift');
            $table->time('jam_mulai');
            $table->time('jam_selesai');
            $table->timestamps();
        });

        Schema::create('teknisi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_user')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('no_hp', 30);
            $table->enum('status_duty', ['on_duty', 'off_duty'])->default('off_duty');
            $table->timestamps();
        });

        Schema::create('pelanggan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_user')->unique()->constrained('users')->cascadeOnDelete();
            $table->text('alamat');
            $table->foreignId('id_wilayah')->constrained('wilayah')->restrictOnDelete();
            $table->foreignId('id_paket')->constrained('paket_internet')->restrictOnDelete();
            $table->enum('status_langganan', ['aktif', 'tunggakan', 'berhenti'])->default('aktif');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pelanggan');
        Schema::dropIfExists('teknisi');
        Schema::dropIfExists('shift');
        Schema::dropIfExists('paket_internet');
        Schema::dropIfExists('wilayah');
    }
};
