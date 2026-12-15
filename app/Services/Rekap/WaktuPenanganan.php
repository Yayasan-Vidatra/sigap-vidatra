<?php

namespace App\Services\Rekap;

use App\Enums\StatusLaporan;
use App\Models\Laporan;
use App\Models\RiwayatStatus;
use App\Services\WaktuLokal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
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
     * true bila Selesai sebelum batas waktu, false bila Selesai terlambat atau masih berjalan melewati batas waktu,
     * null bila belum bisa dinilai. Batas waktu sudah digeser sebanyak masa jeda saat pelapor membalas.
     */
    public static function tepatWaktu(Laporan $laporan, ?CarbonImmutable $selesai, ?CarbonInterface $sekarang = null): ?bool
    {
        if ($laporan->batas_waktu === null) {
            return null;
        }

        if ($laporan->status === StatusLaporan::Selesai) {
            return $selesai === null ? null : $selesai->lessThanOrEqualTo($laporan->batas_waktu);
        }

        return in_array($laporan->status, RekapLaporan::STATUS_PENGADUAN_BERJALAN, true) && $laporan->batas_waktu->lessThan($sekarang ?? now())
            ? false
            : null;
    }
}
