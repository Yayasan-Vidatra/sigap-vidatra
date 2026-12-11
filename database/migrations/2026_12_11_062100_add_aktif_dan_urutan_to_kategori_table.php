<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kategori dikelola di Pengaturan (log deviasi 2026-11-20, baris Bagian 2/Bagian 6/F-11/US-11): kategori nonaktif
     * tidak tampil di formulir tetapi tetap terbaca di laporan lama dan filter; urutan menentukan urutan pilihan.
     * Kategori "Lainnya" ditambahkan untuk Pengaduan (SLA bawaan 2/14 hari kerja) dan WBS pada basis data yang sudah berisi
     * kategori; basis data baru mendapatkannya dari KategoriSeeder. "Lainnya" selalu tampil terakhir (Kategori::urutTampil()).
     */
    public function up(): void
    {
        Schema::table('kategori', function (Blueprint $table) {
            $table->boolean('aktif')->default(true)->after('sla_hari');
            $table->unsignedSmallInteger('urutan')->default(0)->after('aktif');
        });

        foreach (DB::table('kategori')->orderBy('id')->get(['id', 'jenis']) as $indeks => $kategori) {
            DB::table('kategori')->where('id', $kategori->id)->update(['urutan' => $indeks + 1]);
        }

        foreach (['pengaduan' => [2, 14], 'wbs' => [null, null]] as $jenis => [$tanggapan, $selesai]) {
            $kategori = DB::table('kategori')->where('jenis', $jenis);

            if (! $kategori->clone()->exists() || $kategori->clone()->where('nama', 'Lainnya')->exists()) {
                continue;
            }

            DB::table('kategori')->insert([
                'jenis' => $jenis,
                'nama' => 'Lainnya',
                'sla_tanggapan_hari' => $tanggapan,
                'sla_hari' => $selesai,
                'aktif' => true,
                'urutan' => (int) DB::table('kategori')->max('urutan') + 1,
                'dibuat_pada' => now(),
                'diperbarui_pada' => now(),
            ]);
        }
    }

    /**
     * "Lainnya" tidak dihapus karena mungkin sudah dipakai laporan.
     */
    public function down(): void
    {
        Schema::table('kategori', function (Blueprint $table) {
            $table->dropColumn(['aktif', 'urutan']);
        });
    }
};
