<?php

namespace App\Models;

use App\Casts\TerenkripsiBilaWbs;
use App\Enums\JenisLaporan;
use App\Enums\JenisPelapor;
use App\Enums\KedudukanTerlapor;
use App\Enums\KesimpulanWbs;
use App\Enums\Peran;
use App\Enums\Prioritas;
use App\Enums\StatusLaporan;
use App\Enums\SumberLaporan;
use App\Enums\TujuanPengalihan;
use App\Exceptions\PelanggaranIntegritasData;
use App\Services\Wbs\AksesWbs;
use Database\Factories\LaporanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Random\Randomizer;

/**
 * Laporan bersama kanal Pengaduan dan WBS (Rancangan r1 Bagian 10).
 */
#[Table('laporan')]
#[Fillable([
    'kode_lacak', 'jenis', 'sumber', 'jenis_pelapor', 'unit_id', 'kategori_id', 'judul', 'kronologi',
    'waktu_kejadian', 'lokasi', 'jabatan_pihak_dikeluhkan', 'saksi', 'kedudukan_terlapor', 'status',
    'prioritas', 'batas_waktu', 'penilaian', 'kesimpulan', 'dialihkan_ke', 'perpanjangan_disetujui_oleh',
    'pin_hash', 'investigator_user_id', 'rekomendasi', 'perpanjangan_diajukan_pada', 'hasil_ditindaklanjuti_pada',
    'hasil_ditindaklanjuti_oleh', 'tenggat_hari_kerja', 'status_sebelum_jeda', 'jeda_sejak',
])]
#[Hidden(['pin_hash'])]
class Laporan extends Model
{
    /** @use HasFactory<LaporanFactory> */
    use HasFactory;

    public const CREATED_AT = 'dibuat_pada';

    public const UPDATED_AT = 'diperbarui_pada';

    /**
     * Kolom yang hanya berlaku untuk pengaduan. Di WBS, pihak terlapor dicatat terenkripsi di
     * terlapor_wbs, sehingga jabatan_pihak_dikeluhkan tidak boleh terisi teks biasa.
     *
     * @var list<string>
     */
    public const KOLOM_KHUSUS_PENGADUAN = ['jenis_pelapor', 'jabatan_pihak_dikeluhkan', 'penilaian', 'status_sebelum_jeda', 'jeda_sejak'];

    /**
     * @var list<string>
     */
    public const KOLOM_KHUSUS_WBS = [
        'kesimpulan', 'investigator_user_id', 'rekomendasi', 'perpanjangan_diajukan_pada', 'hasil_ditindaklanjuti_pada',
        'hasil_ditindaklanjuti_oleh', 'tenggat_hari_kerja',
    ];

    protected static function booted(): void
    {
        static::saving(function (Laporan $laporan): void {
            if ($laporan->exists && $laporan->isDirty('jenis')) {
                throw PelanggaranIntegritasData::jenisLaporanTidakBolehBerubah();
            }

            if ($laporan->status !== null && ! $laporan->status->berlakuUntuk($laporan->jenis)) {
                throw PelanggaranIntegritasData::statusTidakBerlaku($laporan->status, $laporan->jenis);
            }

            $laporan->pastikanKolomSesuaiJenis();

            if ($laporan->penilaian !== null && ($laporan->penilaian < 1 || $laporan->penilaian > 5)) {
                throw PelanggaranIntegritasData::penilaianDiLuarRentang($laporan->penilaian);
            }
        });
    }

    private function pastikanKolomSesuaiJenis(): void
    {
        [$kolomTerlarang, $jenisBerlaku] = $this->isWbs()
            ? [self::KOLOM_KHUSUS_PENGADUAN, JenisLaporan::Pengaduan]
            : [self::KOLOM_KHUSUS_WBS, JenisLaporan::Wbs];

        foreach ($kolomTerlarang as $kolom) {
            if (($this->getAttributes()[$kolom] ?? null) !== null) {
                throw PelanggaranIntegritasData::hanyaUntukJenis("Kolom {$kolom}", $jenisBerlaku);
            }
        }
    }

    /**
     * Mengisi jenis lebih dulu, karena cast TerenkripsiBilaWbs membaca jenis untuk memutuskan enkripsi.
     *
     * @param  array<string, mixed>  $attributes
     * @return $this
     */
    public function fill(array $attributes)
    {
        if (array_key_exists('jenis', $attributes)) {
            $attributes = ['jenis' => $attributes['jenis']] + $attributes;
        }

        return parent::fill($attributes);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'jenis' => JenisLaporan::class,
            'sumber' => SumberLaporan::class,
            'jenis_pelapor' => JenisPelapor::class,
            'judul' => TerenkripsiBilaWbs::class,
            'kronologi' => TerenkripsiBilaWbs::class,
            'lokasi' => TerenkripsiBilaWbs::class,
            'saksi' => TerenkripsiBilaWbs::class,
            'waktu_kejadian' => 'datetime',
            'kedudukan_terlapor' => KedudukanTerlapor::class,
            'status' => StatusLaporan::class,
            'prioritas' => Prioritas::class,
            'batas_waktu' => 'datetime',
            'tenggat_hari_kerja' => 'array',
            'status_sebelum_jeda' => StatusLaporan::class,
            'jeda_sejak' => 'datetime',
            'penilaian' => 'integer',
            'kesimpulan' => KesimpulanWbs::class,
            'dialihkan_ke' => TujuanPengalihan::class,
            'pin_hash' => 'hashed',
            'rekomendasi' => 'encrypted',
            'perpanjangan_diajukan_pada' => 'datetime',
            'hasil_ditindaklanjuti_pada' => 'datetime',
        ];
    }

    public function isWbs(): bool
    {
        return $this->jenis === JenisLaporan::Wbs;
    }

    /**
     * Huruf dan angka kode lacak, tanpa karakter yang mudah tertukar (0/O, 1/I/L).
     */
    public const ALFABET_KODE_LACAK = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private static ?Randomizer $pengacakKodeLacak = null;

    /**
     * Kode lacak acak yang belum dipakai (Rancangan r1 Bagian 9, US-07). Pengaduan: PGD-{yymm}-{6 acak},
     * mengikuti contoh UC-01 dengan bagian akhir acak. WBS: WBS-{4 acak}-{4 acak}, mengikuti contoh UC-02.
     */
    public static function buatKodeLacak(JenisLaporan $jenis): string
    {
        do {
            $kode = match ($jenis) {
                JenisLaporan::Pengaduan => 'PGD-'.now()->format('ym').'-'.self::acakKodeLacak(6),
                JenisLaporan::Wbs => 'WBS-'.self::acakKodeLacak(4).'-'.self::acakKodeLacak(4),
            };
        } while (self::query()->where('kode_lacak', $kode)->exists());

        return $kode;
    }

    /**
     * Mengganti sumber acak kode lacak; hanya untuk test. null kembali ke sumber acak kriptografis.
     */
    public static function pakaiPengacakKodeLacak(?Randomizer $pengacak): void
    {
        self::$pengacakKodeLacak = $pengacak;
    }

    private static function acakKodeLacak(int $panjang): string
    {
        return (self::$pengacakKodeLacak ?? new Randomizer)->getBytesFromString(self::ALFABET_KODE_LACAK, $panjang);
    }

    /**
     * Laporan WBS yang boleh dibuka Ketua Tim WBS menurut matriks Bagian 3.1 (aturan proyek no. 2).
     * Kedudukan kosong diperlakukan seperti "Tidak tahu", yang ditelaah Tim WBS.
     *
     * @param  Builder<Laporan>  $query
     */
    #[Scope]
    protected function terbukaBagiKetuaTimWbs(Builder $query): void
    {
        $query->where('jenis', JenisLaporan::Wbs->value)
            ->where(fn (Builder $kedudukan) => $kedudukan
                ->whereNull('kedudukan_terlapor')
                ->orWhereNotIn('kedudukan_terlapor', KedudukanTerlapor::nilaiTertutupBagiKetuaTimWbs()));
    }

    /**
     * Laporan WBS yang boleh dibuka pengguna menurut matriks penerima Bagian 3.1, termasuk lapis kedua berdasarkan
     * nama terlapor dan penunjukan investigator (App\Services\Wbs\AksesWbs; F-19, aturan proyek no. 2 dan 3).
     * Super Admin dan peran di luar matriks tidak mendapat baris apa pun.
     *
     * @param  Builder<Laporan>  $query
     */
    #[Scope]
    protected function wbsTerbukaBagi(Builder $query, User $user): void
    {
        $query->where('jenis', JenisLaporan::Wbs->value)->whereIn('id', AksesWbs::idTerbukaBagi($user));
    }

    /**
     * Pengaduan di Kotak Masuk (H-11) yang boleh ditangani pengguna: Admin Pengaduan yayasan melihat
     * semua unit, Admin Sekolah (Admin Pengaduan dengan unit_id) hanya unitnya. Laporan WBS tidak pernah
     * termasuk, dan peran lain tidak mendapat baris apa pun.
     *
     * @param  Builder<Laporan>  $query
     */
    #[Scope]
    protected function kotakMasukPengaduan(Builder $query, User $user): void
    {
        if ($user->peran !== Peran::AdminPengaduan) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('jenis', JenisLaporan::Pengaduan->value)
            ->when($user->isAdminSekolah(), fn (Builder $unit) => $unit->where('unit_id', $user->unit_id));
    }

    /**
     * Pengaduan di halaman Pengaduan Unit Saya (H-12) untuk PIC Unit: hanya pengaduan yang sudah
     * didisposisikan ke unitnya. Pengaduan unit itu yang belum didisposisikan, pengaduan unit lain, dan
     * laporan WBS tidak termasuk; peran lain tidak mendapat baris apa pun.
     *
     * @param  Builder<Laporan>  $query
     */
    #[Scope]
    protected function pengaduanUnitPic(Builder $query, User $user): void
    {
        if ($user->peran !== Peran::PicUnit || $user->unit_id === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('jenis', JenisLaporan::Pengaduan->value)
            ->where('unit_id', $user->unit_id)
            ->whereHas('disposisi', fn (Builder $disposisi) => $disposisi->where('unit_id', $user->unit_id));
    }

    /**
     * Peran yang hanya melihat angka agregat (dashboard H-10 dan Rekap H-18): Pimpinan Yayasan (A7) dan Penerima
     * Hasil WBS (A6).
     *
     * @var list<Peran>
     */
    public const PERAN_REKAP_AGREGAT = [Peran::KetuaUmum, Peran::PengurusHarian, Peran::DewanPengawas, Peran::KetuaPembina, Peran::Pembina];

    /**
     * Pengaduan yang dihitung di dashboard dan rekap (H-10, H-18, F-13): Admin Pengaduan sama dengan Kotak Masuk (Admin
     * Sekolah hanya sekolahnya), PIC Unit sama dengan Pengaduan Unit Saya, Pimpinan Yayasan dan Penerima Hasil semua
     * unit (hanya agregat). Peran lain, termasuk Super Admin, tidak mendapat baris apa pun.
     *
     * @param  Builder<Laporan>  $query
     */
    #[Scope]
    protected function rekapPengaduanBagi(Builder $query, User $user): void
    {
        match (true) {
            $user->peran === Peran::AdminPengaduan => $query->kotakMasukPengaduan($user),
            $user->peran === Peran::PicUnit => $query->pengaduanUnitPic($user),
            in_array($user->peran, self::PERAN_REKAP_AGREGAT, true) => $query->where('jenis', JenisLaporan::Pengaduan->value),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * Laporan WBS yang boleh dihitung sebagai jumlah per kategori per triwulan (A7 Bagian 2, F-13): hanya untuk Pimpinan
     * Yayasan dan Penerima Hasil, dan hanya sebagai agregat yang disembunyikan bila kurang dari 3. Admin, PIC, dan Super
     * Admin tidak mendapat baris apa pun.
     *
     * @param  Builder<Laporan>  $query
     */
    #[Scope]
    protected function rekapWbsBagi(Builder $query, User $user): void
    {
        in_array($user->peran, self::PERAN_REKAP_AGREGAT, true)
            ? $query->where('jenis', JenisLaporan::Wbs->value)
            : $query->whereRaw('1 = 0');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<Kategori, $this>
     */
    public function kategori(): BelongsTo
    {
        return $this->belongsTo(Kategori::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function perpanjanganDisetujuiOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'perpanjangan_disetujui_oleh');
    }

    /**
     * Investigator laporan WBS yang ditunjuk penelaah (UC-13).
     *
     * @return BelongsTo<User, $this>
     */
    public function investigator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'investigator_user_id');
    }

    /**
     * @return HasOne<IdentitasPelapor, $this>
     */
    public function identitasPelapor(): HasOne
    {
        return $this->hasOne(IdentitasPelapor::class);
    }

    /**
     * @return HasMany<TerlaporWbs, $this>
     */
    public function terlapor(): HasMany
    {
        return $this->hasMany(TerlaporWbs::class);
    }

    /**
     * @return HasMany<Lampiran, $this>
     */
    public function lampiran(): HasMany
    {
        return $this->hasMany(Lampiran::class);
    }

    /**
     * Tautan Google Drive dari pelapor, pada laporan maupun pesan lanjutan (revisi 20-11).
     *
     * @return HasMany<TautanBukti, $this>
     */
    public function tautanBukti(): HasMany
    {
        return $this->hasMany(TautanBukti::class);
    }

    /**
     * Lampiran dari pelapor, tanpa bukti penyelesaian PIC Unit.
     *
     * @return HasMany<Lampiran, $this>
     */
    public function lampiranPelapor(): HasMany
    {
        return $this->lampiran()->whereNull('disposisi_id');
    }

    /**
     * Bukti penyelesaian yang diunggah PIC Unit lewat disposisi (UC-10).
     *
     * @return HasMany<Lampiran, $this>
     */
    public function buktiPenyelesaian(): HasMany
    {
        return $this->lampiran()->whereNotNull('disposisi_id');
    }

    /**
     * @return HasMany<Pesan, $this>
     */
    public function pesan(): HasMany
    {
        return $this->hasMany(Pesan::class);
    }

    /**
     * Pesan yang boleh dibaca pelapor: tanpa catatan internal petugas (US-09).
     *
     * @return HasMany<Pesan, $this>
     */
    public function pesanUntukPelapor(): HasMany
    {
        return $this->pesan()->where('internal', false);
    }

    /**
     * @return HasMany<RiwayatStatus, $this>
     */
    public function riwayatStatus(): HasMany
    {
        return $this->hasMany(RiwayatStatus::class);
    }

    /**
     * Label pengaduan (hanya pengaduan; dikelola Admin Pengaduan).
     *
     * @return BelongsToMany<Label, $this>
     */
    public function label(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'label_laporan')->orderBy('nama');
    }

    /**
     * @return HasMany<Disposisi, $this>
     */
    public function disposisi(): HasMany
    {
        return $this->hasMany(Disposisi::class);
    }

    /**
     * @return HasMany<Pengalihan, $this>
     */
    public function pengalihan(): HasMany
    {
        return $this->hasMany(Pengalihan::class);
    }
}
