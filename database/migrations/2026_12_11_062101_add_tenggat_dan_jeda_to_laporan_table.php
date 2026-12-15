<?php

use App\Models\Kategori;
use App\Services\WaktuLokal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tenggat WBS dan SLA dikelola di Pengaturan dan hanya berlaku untuk laporan baru (log deviasi 2026-11-20):
     * - tenggat_hari_kerja: salinan tenggat tahap WBS (telaah, investigasi, perpanjangan) saat laporan dibuat;
     * - batas_waktu pengaduan kini dihitung saat laporan diterima, tidak lagi saat disposisi. Pengaduan lama yang
     *   belum didisposisikan diisi dari SLA kategorinya sekarang;
     * - status_sebelum_jeda dan jeda_sejak untuk status "Menunggu info pelapor" (hitungan SLA berhenti).
     * Nilai awal tenggat WBS (5/30/30 hari kerja, sebelumnya di config/sigap.php) disimpan di tabel pengaturan.
     */
    public function up(): void
    {
        Schema::table('laporan', function (Blueprint $table) {
            $table->json('tenggat_hari_kerja')->nullable()->after('batas_waktu');
            $table->string('status_sebelum_jeda', 40)->nullable()->after('status');
            $table->timestamp('jeda_sejak')->nullable()->after('status_sebelum_jeda');
        });

        $tenggatAwal = ['telaah' => 5, 'investigasi' => 30, 'perpanjangan' => 30];

        foreach ($tenggatAwal as $tahap => $hari) {
            DB::table('pengaturan')->insertOrIgnore([
                'kunci' => "wbs.tenggat_{$tahap}_hari_kerja",
                'nilai' => (string) $hari,
                'dibuat_pada' => now(),
                'diperbarui_pada' => now(),
            ]);
        }

        DB::table('laporan')->where('jenis', 'wbs')->update(['tenggat_hari_kerja' => json_encode($tenggatAwal)]);

        DB::table('laporan')
            ->where('jenis', 'pengaduan')
            ->whereIn('status', ['diterima', 'terverifikasi'])
            ->whereNull('batas_waktu')
            ->whereNotNull('kategori_id')
            ->orderBy('id')
            ->each(function (object $laporan): void {
                $kategori = Kategori::query()->find($laporan->kategori_id);

                if ($kategori?->sla_hari === null) {
                    return;
                }

                $diterima = CarbonImmutable::parse($laporan->dibuat_pada, (string) config('app.timezone'));

                DB::table('laporan')->where('id', $laporan->id)->update([
                    'batas_waktu' => WaktuLokal::tambahHariKerja($diterima, (int) $kategori->sla_hari),
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('laporan', function (Blueprint $table) {
            $table->dropColumn(['tenggat_hari_kerja', 'status_sebelum_jeda', 'jeda_sejak']);
        });

        DB::table('pengaturan')->where('kunci', 'like', 'wbs.tenggat_%_hari_kerja')->delete();
    }
};
