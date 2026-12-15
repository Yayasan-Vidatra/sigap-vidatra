<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Keputusan 11-12 meniadakan kode akses WBS (log deviasi 2026-11-20): hash kode dan petunjuknya dihapus dari
     * pengaturan. Jejaknya di log_audit dan riwayat_pengaturan tidak disentuh karena keduanya hanya bisa ditambah.
     */
    public function up(): void
    {
        DB::table('pengaturan')->whereIn('kunci', ['wbs.kode_akses_hash', 'wbs.petunjuk_kode_akses'])->delete();
    }

    /**
     * Kode akses tidak dikembalikan.
     */
    public function down(): void {}
};
