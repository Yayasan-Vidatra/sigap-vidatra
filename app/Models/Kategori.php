<?php

namespace App\Models;

use App\Enums\JenisLaporan;
use App\Exceptions\PelanggaranIntegritasData;
use App\Services\WaktuLokal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\KategoriFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kategori pengaduan (jenis = pengaduan) atau jenis pelanggaran (jenis = wbs).
 *
 * SLA dalam hari kerja Senin–Jumat menurut tanggal WITA dan hanya ada pada kategori pengaduan; tenggat WBS mengikuti
 * tahap (App\Enums\TahapWbs). Libur nasional belum dihitung (lihat prd/log-deviasi.md).
 *
 * Sejak revisi 20-11 kategori dikelola Super Admin di Pengaturan > Kategori: kategori nonaktif tidak tampil di formulir
 * (scope dipilih()) tetapi tetap terbaca di laporan lama dan filter. "Lainnya" selalu tampil terakhir (scope urutTampil()).
 */
#[Table('kategori')]
#[Fillable(['jenis', 'nama', 'sla_tanggapan_hari', 'sla_hari', 'aktif', 'urutan'])]
class Kategori extends Model
{
    /** @use HasFactory<KategoriFactory> */
    use HasFactory;

    public const CREATED_AT = 'dibuat_pada';

    public const UPDATED_AT = 'diperbarui_pada';

    public const LAINNYA = 'Lainnya';

    protected static function booted(): void
    {
        static::saving(function (Kategori $kategori): void {
            $punyaSla = $kategori->sla_tanggapan_hari !== null || $kategori->sla_hari !== null;
            $slaLengkap = $kategori->sla_tanggapan_hari !== null && $kategori->sla_hari !== null;

            $sesuai = $kategori->jenis === JenisLaporan::Pengaduan ? $slaLengkap : ! $punyaSla;

            if (! $sesuai) {
                throw PelanggaranIntegritasData::slaKategoriTidakSesuai($kategori->jenis);
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'jenis' => JenisLaporan::class,
            'sla_tanggapan_hari' => 'integer',
            'sla_hari' => 'integer',
            'aktif' => 'boolean',
            'urutan' => 'integer',
        ];
    }

    /**
     * Urutan tampil: menurut kolom urutan, dengan "Lainnya" selalu terakhir.
     *
     * @param  Builder<Kategori>  $query
     */
    #[Scope]
    protected function urutTampil(Builder $query): void
    {
        $query->orderByRaw('case when nama = ? then 1 else 0 end', [self::LAINNYA])->orderBy('urutan')->orderBy('id');
    }

    /**
     * Kategori aktif suatu kanal dalam urutan tampil, untuk pilihan di formulir.
     *
     * @param  Builder<Kategori>  $query
     */
    #[Scope]
    protected function dipilih(Builder $query, JenisLaporan $jenis): void
    {
        $query->where('jenis', $jenis->value)->where('aktif', true)->urutTampil();
    }

    /**
     * Batas tanggapan awal pengaduan, dihitung dari waktu laporan diterima.
     */
    public function batasTanggapan(CarbonInterface $diterimaPada): CarbonImmutable
    {
        return WaktuLokal::tambahHariKerja($diterimaPada, $this->slaPengaduan('sla_tanggapan_hari'));
    }

    /**
     * Batas selesai pengaduan, dihitung dari waktu laporan diterima.
     */
    public function batasSelesai(CarbonInterface $diterimaPada): CarbonImmutable
    {
        return WaktuLokal::tambahHariKerja($diterimaPada, $this->slaPengaduan('sla_hari'));
    }

    private function slaPengaduan(string $kolom): int
    {
        if ($this->jenis !== JenisLaporan::Pengaduan) {
            throw PelanggaranIntegritasData::slaKategoriTidakSesuai($this->jenis);
        }

        return $this->{$kolom};
    }

    /**
     * @return HasMany<Laporan, $this>
     */
    public function laporan(): HasMany
    {
        return $this->hasMany(Laporan::class);
    }

    /**
     * Target waktu setiap kategori pengaduan dalam hari kerja, untuk halaman publik (/faq dan Beranda), agar angka
     * yang tampil selalu sama dengan SLA yang dipakai sistem.
     *
     * @return list<array{kategori: string, tanggapan: int, selesai: int}>
     */
    public static function targetPengaduan(): array
    {
        return self::query()
            ->dipilih(JenisLaporan::Pengaduan)
            ->get(['nama', 'sla_tanggapan_hari', 'sla_hari'])
            ->map(fn (Kategori $kategori): array => [
                'kategori' => $kategori->nama,
                'tanggapan' => (int) $kategori->sla_tanggapan_hari,
                'selesai' => (int) $kategori->sla_hari,
            ])
            ->values()
            ->all();
    }
}
