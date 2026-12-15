<?php

namespace App\Services\Pengaturan;

use App\Enums\JenisLaporan;
use App\Enums\Peran;
use App\Models\Kategori;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * H-19 Pengaturan > Kategori (US-24, F-11; log deviasi 2026-11-20): Super Admin menambah, mengubah nama, SLA, dan
 * urutan, serta menonaktifkan kategori Pengaduan dan jenis pelanggaran WBS. Kategori yang sudah dipakai laporan tidak
 * bisa dihapus. Perubahan tercatat di log audit dan riwayat_pengaturan (`kategori:{id}`). SLA baru hanya berlaku untuk
 * laporan baru, karena batas waktu pengaduan disimpan saat pengaduan diterima.
 */
class PengelolaKategori
{
    public const MAKS_HARI = 365;

    public function __construct(private PencatatPerubahanPengaturan $pencatat) {}

    /**
     * @param  array{jenis?: JenisLaporan|string, nama: string, sla_tanggapan_hari?: int|string|null, sla_hari?: int|string|null, urutan?: int|string|null, aktif?: bool|null}  $data
     */
    public function simpan(User $oleh, ?Kategori $kategori, array $data): Kategori
    {
        self::pastikanSuperAdmin($oleh);

        return DB::transaction(function () use ($oleh, $kategori, $data): Kategori {
            $kategori ??= new Kategori;
            $lama = $kategori->exists ? self::isian($kategori) : [];
            // Jenis tidak berubah setelah kategori dibuat, agar laporan lama tidak pindah kanal.
            $jenis = $kategori->exists ? $kategori->jenis : JenisLaporan::from($data['jenis'] instanceof JenisLaporan ? $data['jenis']->value : (string) $data['jenis']);
            $pengaduan = $jenis === JenisLaporan::Pengaduan;

            $kategori->fill([
                'jenis' => $jenis,
                'nama' => trim($data['nama']),
                'sla_tanggapan_hari' => $pengaduan ? self::hari($data['sla_tanggapan_hari'] ?? null, 'sla_tanggapan_hari') : null,
                'sla_hari' => $pengaduan ? self::hari($data['sla_hari'] ?? null, 'sla_hari') : null,
                'urutan' => max(0, (int) ($data['urutan'] ?? $kategori->urutan ?? 0)),
                'aktif' => (bool) ($data['aktif'] ?? true),
            ])->save();

            $this->pencatat->catat($oleh, 'kategori:'.$kategori->getKey(), $lama, self::isian($kategori));

            return $kategori;
        });
    }

    public static function bolehDihapus(Kategori $kategori): bool
    {
        return ! $kategori->laporan()->exists();
    }

    public function hapus(User $oleh, Kategori $kategori): void
    {
        self::pastikanSuperAdmin($oleh);

        if (! self::bolehDihapus($kategori)) {
            throw ValidationException::withMessages(['kategori' => 'Kategori ini sudah dipakai laporan. Nonaktifkan saja agar tidak tampil di formulir.']);
        }

        DB::transaction(function () use ($oleh, $kategori): void {
            $this->pencatat->catat($oleh, 'kategori:'.$kategori->getKey(), self::isian($kategori), []);
            $kategori->delete();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private static function isian(Kategori $kategori): array
    {
        return [
            'jenis' => $kategori->jenis,
            'nama' => $kategori->nama,
            'sla_tanggapan_hari' => $kategori->sla_tanggapan_hari,
            'sla_hari' => $kategori->sla_hari,
            'urutan' => $kategori->urutan,
            'aktif' => $kategori->aktif,
        ];
    }

    private static function hari(mixed $nilai, string $kolom): int
    {
        $hari = filter_var($nilai, FILTER_VALIDATE_INT);

        if ($hari === false || $hari < 1 || $hari > self::MAKS_HARI) {
            throw ValidationException::withMessages([$kolom => 'SLA harus 1 sampai '.self::MAKS_HARI.' hari kerja.']);
        }

        return $hari;
    }

    private static function pastikanSuperAdmin(User $oleh): void
    {
        if ($oleh->peran !== Peran::SuperAdmin) {
            throw new AuthorizationException('Hanya Super Admin yang dapat mengubah kategori.');
        }
    }
}
