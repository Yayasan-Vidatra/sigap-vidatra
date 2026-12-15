<?php

namespace App\Models;

use App\Enums\JenisLaporan;
use Database\Factories\TemplatBalasanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Templat balasan cepat untuk kotak pesan panel (H-19 > H-11, H-13). Setiap templat milik satu kanal: Admin
 * Pengaduan mengelola templat pengaduan, Ketua Tim WBS templat WBS (TemplatBalasanPolicy).
 */
#[Table('templat_balasan')]
#[Fillable(['jenis', 'judul', 'isi'])]
class TemplatBalasan extends Model
{
    /** @use HasFactory<TemplatBalasanFactory> */
    use HasFactory;

    public const CREATED_AT = 'dibuat_pada';

    public const UPDATED_AT = 'diperbarui_pada';

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['jenis' => JenisLaporan::class];
    }

    /**
     * Pilihan templat untuk kotak pesan laporan berjenis ini: judul => isi diambil terpisah lewat id.
     *
     * @return array<int, string>
     */
    public static function pilihanUntuk(JenisLaporan $jenis): array
    {
        return self::query()->where('jenis', $jenis->value)->orderBy('judul')->pluck('judul', 'id')->all();
    }
}
