<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Templat balasan cepat per kanal (log deviasi 2026-11-20, baris H-09–H-14/H-19/F-07). Admin Pengaduan mengelola
     * templat pengaduan, Ketua Tim WBS templat WBS. Isinya teks umum, bukan isi laporan, sehingga tidak dienkripsi.
     */
    public function up(): void
    {
        Schema::create('templat_balasan', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 20);
            $table->string('judul', 100);
            $table->text('isi');
            $table->timestamp('dibuat_pada')->nullable();
            $table->timestamp('diperbarui_pada')->nullable();

            $table->unique(['jenis', 'judul']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('templat_balasan');
    }
};
