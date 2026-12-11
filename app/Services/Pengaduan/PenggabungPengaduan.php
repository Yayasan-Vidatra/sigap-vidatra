<?php

namespace App\Services\Pengaduan;

use App\Enums\AksiAudit;
use App\Enums\StatusLaporan;
use App\Exceptions\AksiPengaduanTidakSah;
use App\Models\Laporan;
use App\Models\LogAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Gabung pengaduan ganda (F-07; log deviasi 2026-11-20), hanya pengaduan dan hanya Admin Pengaduan yang boleh
 * mengelola semua pengaduan yang dipilih. Setiap duplikat ditutup sebagai Ditolak dengan catatan petugas
 * "Digabung ke <kode utama>" dan pelapornya menerima pesan otomatis. Riwayat, pesan, dan lampiran duplikat tidak
 * dipindah atau dihapus. Pengaduan utama mendapat catatan internal berisi kode duplikat. Tercatat di log audit.
 *
 * Duplikat harus masih bisa ditolak (Diterima/Terverifikasi tanpa disposisi), sesuai alur Bagian 6.
 *
 * Kode utama tidak dikirim ke pelapor duplikat (usulan deviasi): Lacak Pengaduan hanya meminta kode lacak, sehingga
 * kode itu akan membuka pengaduan milik orang lain.
 */
class PenggabungPengaduan
{
    public const PESAN_PELAPOR = 'Pengaduan Anda membahas hal yang sama dengan pengaduan lain yang sedang ditangani, sehingga '
        .'digabung dan ditutup di sini. Penanganannya dilanjutkan bersama pengaduan tersebut. Isi dan lampiran Anda tetap '
        .'tersimpan dan ikut menjadi bahan penanganan.';

    /** Status pengaduan utama yang sudah akhir, sehingga tidak bisa menerima gabungan. */
    public const STATUS_AKHIR = [StatusLaporan::Selesai, StatusLaporan::Ditolak, StatusLaporan::DipindahKeWbs];

    public function __construct(private PengubahStatus $pengubah, private PesanLaporan $pesan) {}

    public static function catatan(Laporan $utama): string
    {
        return "Digabung ke {$utama->kode_lacak}";
    }

    /**
     * @param  iterable<Laporan>  $duplikat
     */
    public function gabung(User $oleh, Laporan $utama, iterable $duplikat): void
    {
        $duplikat = collect($duplikat)->unique(fn (Laporan $laporan) => $laporan->getKey())->values();

        if ($utama->isWbs() || $duplikat->contains(fn (Laporan $laporan): bool => $laporan->isWbs())) {
            throw new AksiPengaduanTidakSah('Laporan WBS tidak dapat digabung.');
        }

        if ($duplikat->isEmpty() || $duplikat->contains(fn (Laporan $laporan): bool => $laporan->is($utama))) {
            throw new AksiPengaduanTidakSah('Pilih satu atau lebih pengaduan lain sebagai duplikat.');
        }

        Gate::forUser($oleh)->authorize('kelolaPengaduan', $utama);
        $duplikat->each(fn (Laporan $laporan) => Gate::forUser($oleh)->authorize('kelolaPengaduan', $laporan));

        if (in_array($utama->status, self::STATUS_AKHIR, true)) {
            throw new AksiPengaduanTidakSah('Pengaduan utama sudah ditutup. Pilih pengaduan yang masih berjalan.');
        }

        DB::transaction(function () use ($oleh, $utama, $duplikat): void {
            foreach ($duplikat as $laporan) {
                $this->pengubah->ubah(
                    $laporan,
                    $oleh,
                    fn (Laporan $terkunci): ?AksiPengaduanTidakSah => PenangananPengaduan::bisa('tolak', $terkunci)
                        ? null
                        : new AksiPengaduanTidakSah("Pengaduan {$terkunci->kode_lacak} sudah didisposisikan atau ditutup, sehingga tidak dapat digabung."),
                    StatusLaporan::Ditolak,
                    AksiAudit::MenggabungkanPengaduan,
                    fn (): string => self::catatan($utama),
                    // Pelapor diberi tahu lewat pesan otomatis di bawah, tidak lewat surel status terpisah.
                    beritahuPelapor: false,
                );

                $this->pesan->kirimDariPetugas($laporan, $oleh, self::PESAN_PELAPOR, internal: false);
            }

            LogAudit::catat($oleh, AksiAudit::MenggabungkanPengaduan, $utama);
            $this->pesan->kirimDariPetugas($utama, $oleh, 'Pengaduan ganda digabung ke sini: '.$duplikat->pluck('kode_lacak')->implode(', ').'.', internal: true);
        });
    }
}
