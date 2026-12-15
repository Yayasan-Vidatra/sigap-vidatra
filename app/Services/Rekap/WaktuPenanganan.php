<?php

namespace App\Services\Rekap;

use App\Enums\StatusLaporan;
use App\Models\Laporan;
use App\Models\RiwayatStatus;
use App\Services\WaktuLokal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Waktu penanganan satu laporan dari riwayat_status-nya, untuk ekspor Excel dan halaman Laporan (H-18, F-14). Semua
 * hitungan hari memakai hari kerja WITA (WaktuLokal::selisihHariKerja). Masa jeda "Menunggu info pelapor" tidak ikut
 * dihitung sebagai lama penanganan.
 */
final class WaktuPenanganan
{
    /**
     * Waktu terakhir laporan berstatus Selesai.
     *
     * @param  Collection<int, RiwayatStatus>  $riwayat
     */
    public static function waktuSelesai(Laporan $laporan, Collection $riwayat): ?CarbonImmutable
    {
        if ($laporan->status !== StatusLaporan::Selesai) {
            return null;
        }

        $waktu = $riwayat->where('status_baru', StatusLaporan::Selesai)->max('waktu');

        return $waktu === null ? null : CarbonImmutable::parse($waktu);
    }

    /**
     * Jumlah hari kerja laporan berstatus Menunggu info pelapor; jeda yang masih berjalan dihitung sampai $sekarang.
     *
     * @param  Collection<int, RiwayatStatus>  $riwayat
     */
    public static function hariJeda(Collection $riwayat, ?CarbonInterface $sekarang = null): int
    {
        $hari = 0;
        $mulai = null;

        foreach ($riwayat->sortBy('id') as $baris) {
            if ($baris->status_baru === StatusLaporan::MenungguInfoPelapor) {
                $mulai = $baris->waktu;
            } elseif ($mulai !== null && $baris->status_lama === StatusLaporan::MenungguInfoPelapor) {
                $hari += WaktuLokal::selisihHariKerja($mulai, $baris->waktu);
                $mulai = null;
            }
        }

        return $mulai === null ? $hari : $hari + WaktuLokal::selisihHariKerja($mulai, $sekarang ?? now());
    }

    /**
     * Lama penanganan pengaduan Selesai: hari kerja sejak masuk sampai Selesai, dikurangi masa jeda.
     *
     * @param  Collection<int, RiwayatStatus>  $riwayat
     */
    public static function lamaPenanganan(Laporan $laporan, Collection $riwayat): ?int
    {
        $selesai = self::waktuSelesai($laporan, $riwayat);

        return $selesai === null ? null : max(0, WaktuLokal::selisihHariKerja($laporan->dibuat_pada, $selesai) - self::hariJeda($riwayat, $selesai));
    }

    /**
     * Hari kerja sejak masuk sampai petugas pertama kali mengubah status laporan (tanggapan pertama).
     *
     * @param  Collection<int, RiwayatStatus>  $riwayat
     */
    public static function tanggapanPertama(Laporan $laporan, Collection $riwayat): ?int
    {
        $pertama = $riwayat->whereNotNull('oleh_user_id')->sortBy('id')->first();

        return $pertama === null ? null : WaktuLokal::selisihHariKerja($laporan->dibuat_pada, $pertama->waktu);
    }

    /**
     * Status pengaduan yang tidak dihitung lewat batas waktu: sudah ditolak, dipindah ke WBS, atau dialihkan ke Kepala
     * Sekolah/Komite Etik (penanganannya di luar alur SLA pengaduan; status pengalihan tetap sampai tindak lanjutnya
     * dicatat), atau sedang dijeda menunggu jawaban pelapor. Selesai dinilai dari waktu selesainya. Log deviasi 15-12.
     *
     * @var list<StatusLaporan>
     */
    public const STATUS_TANPA_BATAS = [
        StatusLaporan::Ditolak, StatusLaporan::DipindahKeWbs, StatusLaporan::DialihkanKeSekolah, StatusLaporan::DialihkanKeKomiteEtik,
        StatusLaporan::MenungguInfoPelapor,
    ];

    /**
     * Satu-satunya aturan lewat batas waktu pengaduan, dipakai Dasbor, Kotak Masuk, ekspor Excel, dan halaman Laporan:
     * Selesai sesudah batas waktu, atau belum selesai (kecuali STATUS_TANPA_BATAS) dan batas waktunya
     * sudah lewat. Batas waktu sudah digeser sebanyak masa jeda saat pelapor membalas.
     */
    public static function terlambat(Laporan $laporan, ?CarbonImmutable $selesai = null, ?CarbonInterface $sekarang = null): bool
    {
        if ($laporan->batas_waktu === null || in_array($laporan->status, self::STATUS_TANPA_BATAS, true)) {
            return false;
        }

        if ($laporan->status === StatusLaporan::Selesai) {
            return $selesai !== null && $selesai->greaterThan($laporan->batas_waktu);
        }

        return $laporan->batas_waktu->lessThan($sekarang ?? now());
    }

    /**
     * Bentuk query dari terlambat() untuk pengaduan yang belum selesai (kartu Dasbor dan filter Kotak Masuk).
     *
     * @param  Builder<Laporan>  $query
     * @return Builder<Laporan>
     */
    public static function berjalanLewatBatas(Builder $query, ?CarbonInterface $sekarang = null): Builder
    {
        return $query
            ->whereNotIn('status', array_map(fn (StatusLaporan $status): string => $status->value, [StatusLaporan::Selesai, ...self::STATUS_TANPA_BATAS]))
            ->where('batas_waktu', '<', $sekarang ?? now());
    }

    /**
     * true bila Selesai tepat waktu, false bila terlambat(), null bila belum bisa dinilai.
     */
    public static function tepatWaktu(Laporan $laporan, ?CarbonImmutable $selesai, ?CarbonInterface $sekarang = null): ?bool
    {
        if (self::terlambat($laporan, $selesai, $sekarang)) {
            return false;
        }

        return $laporan->status === StatusLaporan::Selesai && $laporan->batas_waktu !== null && $selesai !== null ? true : null;
    }
}
