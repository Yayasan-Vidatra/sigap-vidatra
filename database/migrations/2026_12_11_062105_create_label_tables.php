<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Label bebas pada pengaduan untuk filter (log deviasi 2026-11-20, baris H-09–H-14/H-19/F-07). Dikelola Admin
     * Pengaduan; PIC Unit hanya melihat. Hanya untuk pengaduan, tidak untuk WBS.
     */
    public function up(): void
    {
        Schema::create('label', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 50)->unique();
            $table->timestamp('dibuat_pada')->nullable();
            $table->timestamp('diperbarui_pada')->nullable();
        });

        Schema::create('label_laporan', function (Blueprint $table) {
            $table->foreignId('label_id')->constrained('label')->cascadeOnDelete();
            $table->foreignId('laporan_id')->constrained('laporan')->cascadeOnDelete();

            $table->primary(['label_id', 'laporan_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('label_laporan');
        Schema::dropIfExists('label');
    }
};
