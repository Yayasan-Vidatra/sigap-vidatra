<?php

namespace App\Enums;

use App\Models\Laporan;
use App\Models\Pengaturan;
use App\Services\WaktuLokal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Support\Contracts\HasLabel;

/**
 * Tahap penanganan WBS yang memiliki tenggat hari kerja. Sejak revisi 20-11 tenggatnya diatur di Pengaturan > Tenggat
 * WBS (tabel pengaturan, nilai awal 5/30/30) dan disalin ke laporan.tenggat_hari_kerja saat laporan dibuat, sehingga
 * perubahan tenggat hanya berlaku untuk laporan baru.
 */
enum TahapWbs: string implements HasLabel
{
    case Telaah = 'telaah';
    case Investigasi = 'investigasi';
    case Perpanjangan = 'perpanjangan';

    /** Tenggat bawaan bila pengaturan belum ada (Rancangan r1 Bagian 6). */
    public function bawaan(): int
    {
        return match ($this) {
            self::Telaah => 5,
            self::Investigasi, self::Perpanjangan => 30,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Telaah => 'Telaah',
            self::Investigasi => 'Investigasi',
            self::Perpanjangan => 'Perpanjangan investigasi',
        };
    }

    public function kunciPengaturan(): string
    {
        return "wbs.tenggat_{$this->value}_hari_kerja";
    }

    /**
     * Tenggat yang berlaku sekarang untuk laporan baru.
     */
    public function hariKerja(): int
    {
        $nilai = (int) Pengaturan::nilai($this->kunciPengaturan());

        return $nilai > 0 ? $nilai : $this->bawaan();
    }

    /**
     * Salinan tenggat semua tahap untuk disimpan di laporan baru.
     *
     * @return array<string, int>
     */
    public static function salinan(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $tahap): array => [$tahap->value => $tahap->hariKerja()])->all();
    }

    /**
     * Batas waktu tahap ini dihitung dari awal tahap (Senin–Jumat menurut tanggal WITA; libur nasional belum dihitung),
     * memakai tenggat yang tersalin di laporan bila ada.
     */
    public function batasDari(CarbonInterface $mulai, ?Laporan $laporan = null): CarbonImmutable
    {
        $hari = (int) ($laporan?->tenggat_hari_kerja[$this->value] ?? $this->hariKerja());

        return WaktuLokal::tambahHariKerja($mulai, $hari);
    }
}
