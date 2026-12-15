<?php

namespace App\Services\Pengaturan;

use App\Enums\JenisLaporan;
use App\Enums\Peran;
use App\Models\TemplatBalasan;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * H-19 Pengaturan > Templat Balasan (F-07; log deviasi 2026-11-20): Admin Pengaduan mengelola templat pengaduan, Ketua
 * Tim WBS templat WBS. Kanal templat ditentukan dari peran pengelola, bukan dari isian. Perubahan tercatat di log audit
 * dan riwayat_pengaturan (`templat_balasan:{id}`).
 */
class PengelolaTemplatBalasan
{
    public function __construct(private PencatatPerubahanPengaturan $pencatat) {}

    /**
     * Kanal templat yang dikelola peran ini, atau null bila tidak boleh mengelola templat.
     */
    public static function kanalUntuk(?User $user): ?JenisLaporan
    {
        return match ($user?->peran) {
            Peran::AdminPengaduan => JenisLaporan::Pengaduan,
            Peran::KetuaTimWbs => JenisLaporan::Wbs,
            default => null,
        };
    }

    /**
     * @param  array{judul: string, isi: string}  $data
     */
    public function simpan(User $oleh, ?TemplatBalasan $templat, array $data): TemplatBalasan
    {
        $kanal = self::pastikanKanal($oleh, $templat);

        return DB::transaction(function () use ($oleh, $templat, $data, $kanal): TemplatBalasan {
            $templat ??= new TemplatBalasan(['jenis' => $kanal]);
            $lama = $templat->exists ? $templat->only(['judul', 'isi']) : [];

            $templat->fill(['judul' => trim($data['judul']), 'isi' => trim($data['isi'])])->save();
            $this->pencatat->catat($oleh, 'templat_balasan:'.$templat->getKey(), $lama, $templat->only(['judul', 'isi']));

            return $templat;
        });
    }

    public function hapus(User $oleh, TemplatBalasan $templat): void
    {
        self::pastikanKanal($oleh, $templat);

        DB::transaction(function () use ($oleh, $templat): void {
            $this->pencatat->catat($oleh, 'templat_balasan:'.$templat->getKey(), $templat->only(['judul', 'isi']), []);
            $templat->delete();
        });
    }

    private static function pastikanKanal(User $oleh, ?TemplatBalasan $templat): JenisLaporan
    {
        $kanal = self::kanalUntuk($oleh);

        if ($kanal === null || ($templat?->exists && $templat->jenis !== $kanal)) {
            throw new AuthorizationException('Templat ini tidak dapat Anda ubah.');
        }

        return $kanal;
    }
}
