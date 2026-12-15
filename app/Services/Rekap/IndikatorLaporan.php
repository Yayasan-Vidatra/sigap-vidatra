<?php

namespace App\Services\Rekap;

use App\Enums\AksiAudit;
use App\Enums\JenisLaporan;
use App\Enums\StatusLaporan;
use App\Models\Kategori;
use App\Models\Laporan;
use App\Models\LogAudit;
use App\Models\User;
use App\Services\WaktuLokal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Indikator halaman Laporan (H-18, US-22, US-23, F-13, F-14, log deviasi 2026-11-20 "US-22, US-23, F-13, F-14, H-18").
 *
 * Pengaduan dihitung dari scope Laporan::rekapPengaduanBagi (PIC hanya unitnya), WBS dari Laporan::rekapWbsBagi (hanya
 * Pimpinan Yayasan dan Penerima Hasil). Setiap angka WBS di bawah 3, termasuk rata-rata dan persentase yang dasarnya
 * kurang dari 3 laporan, bernilai null dan tampil "< 3"; tidak ada total yang menjumlahkannya. Kolom terenkripsi WBS
 * tidak dibaca.
 *
 * shortcut: laporan satu periode dimuat ke memori sekaligus; cukup untuk ratusan sampai beberapa ribu laporan per
 * periode, ganti dengan agregasi SQL bila datanya jauh lebih besar.
 */
class IndikatorLaporan
{
    private const KOLOM_RIWAYAT = 'riwayatStatus:id,laporan_id,status_lama,status_baru,oleh_user_id,waktu';

    /** Status akhir pengaduan: tidak lagi dihitung sebagai tunggakan. */
    private const STATUS_AKHIR = [StatusLaporan::Selesai, StatusLaporan::Ditolak, StatusLaporan::DipindahKeWbs];

    /** Batas umur tunggakan, dalam hari kalender sejak masuk. */
    public const UMUR_TUNGGAKAN = [7, 14, 30];

    /**
     * @param  array{dari: string, sampai: string, unit_id?: int|null}  $filter
     * @return array{pengaduan: array<string, mixed>|null, wbs: array<string, mixed>|null}
     */
    public function hitung(User $user, array $filter): array
    {
        $pengaduan = RekapLaporan::bolehRekapPengaduan($user)
            ? $this->periode(Laporan::query()->rekapPengaduanBagi($user), $filter)
                ->with(['unit:id,nama', 'kategori:id,nama', self::KOLOM_RIWAYAT])
                ->get(['id', 'jenis', 'unit_id', 'kategori_id', 'status', 'batas_waktu', 'dibuat_pada', 'penilaian'])
            : null;

        return [
            'pengaduan' => $pengaduan === null ? null : $this->pengaduan($pengaduan, $filter),
            'wbs' => RekapLaporan::bolehRekapWbs($user) ? $this->wbs($user, $filter, $pengaduan ?? collect()) : null,
        ];
    }

    /**
     * Kinerja per PIC (jumlah ditangani, % tepat waktu, rata-rata lama penanganan, nilai kepuasan) untuk pengaduan yang
     * masuk pada periode. PIC dihitung dari disposisi terakhir pengaduan.
     *
     * @param  array{dari: string, sampai: string, unit_id?: int|null}  $filter
     * @return list<array{pic: string, unit: string, ditangani: int, tepat_persen: int|null, rata_rata_hari: float|null, kepuasan: float|null, jumlah_nilai: int}>
     */
    public function kinerjaPic(User $user, array $filter): array
    {
        Gate::forUser($user)->authorize('lihatKinerjaPic', Laporan::class);

        $sekarang = now();

        return $this->periode(Laporan::query()->where('jenis', JenisLaporan::Pengaduan->value), $filter)
            ->whereHas('disposisi')
            ->with(['disposisi.pic:id,name', 'disposisi.unit:id,nama', self::KOLOM_RIWAYAT])
            ->get(['id', 'jenis', 'unit_id', 'status', 'batas_waktu', 'dibuat_pada', 'penilaian'])
            ->groupBy(fn (Laporan $laporan): int => (int) $laporan->disposisi->sortByDesc('id')->first()?->pic_user_id)
            ->map(function (Collection $kelompok) use ($sekarang): array {
                $disposisi = $kelompok->first()->disposisi->sortByDesc('id')->first();
                $tepat = $kelompok->map(fn (Laporan $laporan): ?bool => WaktuPenanganan::tepatWaktu($laporan, WaktuPenanganan::waktuSelesai($laporan, $laporan->riwayatStatus), $sekarang))
                    ->reject(fn (?bool $nilai): bool => $nilai === null);
                $nilai = $kelompok->pluck('penilaian')->filter();

                return [
                    'pic' => $disposisi?->pic->name ?? '-',
                    'unit' => $disposisi?->unit->nama ?? '-',
                    'ditangani' => $kelompok->count(),
                    'tepat_persen' => self::persen($tepat->filter()->count(), $tepat->count()),
                    'rata_rata_hari' => self::rataRata($kelompok->map(fn (Laporan $laporan): ?int => WaktuPenanganan::lamaPenanganan($laporan, $laporan->riwayatStatus))),
                    'kepuasan' => $nilai->isEmpty() ? null : round($nilai->avg(), 1),
                    'jumlah_nilai' => $nilai->count(),
                ];
            })
            ->sortBy('pic')
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Laporan>  $semua
     * @param  array{dari: string, sampai: string}  $filter
     * @return array<string, mixed>
     */
    private function pengaduan(Collection $semua, array $filter): array
    {
        $sekarang = now();
        $laporan = $semua->reject(fn (Laporan $item): bool => $item->status === StatusLaporan::DipindahKeWbs)->values();
        $selesai = $laporan->mapWithKeys(fn (Laporan $item): array => [$item->getKey() => WaktuPenanganan::waktuSelesai($item, $item->riwayatStatus)]);
        $berjalan = $laporan->reject(fn (Laporan $item): bool => in_array($item->status, self::STATUS_AKHIR, true));

        return [
            'jumlah' => $laporan->count(),
            'tanggapan_hari' => self::rataRata($laporan->map(fn (Laporan $item): ?int => WaktuPenanganan::tanggapanPertama($item, $item->riwayatStatus))),
            'penyelesaian_hari' => self::rataRata($laporan->map(fn (Laporan $item): ?int => WaktuPenanganan::lamaPenanganan($item, $item->riwayatStatus))),
            'tren' => $this->tren($laporan, $selesai, $filter),
            'kategori_teratas' => $laporan
                ->groupBy(fn (Laporan $item): string => $item->unit->nama ?? '-')
                ->sortKeys()
                ->map(fn (Collection $unit): array => $unit
                    ->countBy(fn (Laporan $item): string => $item->kategori->nama ?? 'Belum dikategorikan')
                    ->sortDesc()
                    ->take(5)
                    ->all())
                ->all(),
            'status' => $laporan
                ->countBy(fn (Laporan $item): string => $item->status->getLabel())
                ->sortDesc()
                ->all(),
            // Gabungan +, bukan spread: spread menomori ulang kunci angka 7, 14, 30.
            'tunggakan' => ['berjalan' => $berjalan->count()] + collect(self::UMUR_TUNGGAKAN)->mapWithKeys(fn (int $hari): array => [
                $hari => $berjalan->filter(fn (Laporan $item): bool => $item->dibuat_pada->diffInDays($sekarang) > $hari)->count(),
            ])->all(),
            'kepuasan' => $laporan
                ->whereNotNull('penilaian')
                ->groupBy(fn (Laporan $item): string => $item->unit->nama ?? '-')
                ->sortKeys()
                ->map(fn (Collection $unit): array => ['nilai' => round($unit->avg('penilaian'), 1), 'jumlah' => $unit->count()])
                ->all(),
            'konfirmasi' => $this->konfirmasi($laporan),
            'kepatuhan' => self::kepatuhan($laporan, $selesai, $sekarang),
        ];
    }

    /**
     * Jumlah pengaduan masuk dan selesai per bulan (WITA) dalam periode.
     *
     * @param  Collection<int, Laporan>  $laporan
     * @param  Collection<int, CarbonImmutable|null>  $selesai
     * @param  array{dari: string, sampai: string}  $filter
     * @return list<array{bulan: string, masuk: int, selesai: int}>
     */
    private function tren(Collection $laporan, Collection $selesai, array $filter): array
    {
        $masuk = $laporan->countBy(fn (Laporan $item): string => WaktuLokal::keLokal($item->dibuat_pada)->format('Y-m'));
        $tuntas = $selesai->filter()->countBy(fn (CarbonImmutable $waktu): string => WaktuLokal::keLokal($waktu)->format('Y-m'));
        $hasil = [];

        for ($bulan = CarbonImmutable::parse($filter['dari'])->startOfMonth(); $bulan->format('Y-m') <= substr($filter['sampai'], 0, 7); $bulan = $bulan->addMonth()) {
            $kunci = $bulan->format('Y-m');
            $hasil[] = ['bulan' => $bulan->locale('id')->translatedFormat('M Y'), 'masuk' => $masuk[$kunci] ?? 0, 'selesai' => $tuntas[$kunci] ?? 0];
        }

        return $hasil;
    }

    /**
     * Kepatuhan SLA per unit dan per kategori: persentase yang selesai tepat waktu di antara yang sudah bisa dinilai
     * (selesai, atau masih berjalan melewati batas waktu).
     *
     * @param  Collection<int, Laporan>  $laporan
     * @param  Collection<int, CarbonImmutable|null>  $selesai
     * @return array{unit: array<string, array{tepat: int, dinilai: int, persen: int|null}>, kategori: array<string, array{tepat: int, dinilai: int, persen: int|null}>}
     */
    private static function kepatuhan(Collection $laporan, Collection $selesai, CarbonInterface $sekarang): array
    {
        $nilai = $laporan->map(fn (Laporan $item): array => [
            'unit' => $item->unit->nama ?? '-',
            'kategori' => $item->kategori->nama ?? 'Belum dikategorikan',
            'tepat' => WaktuPenanganan::tepatWaktu($item, $selesai[$item->getKey()] ?? null, $sekarang),
        ])->reject(fn (array $item): bool => $item['tepat'] === null);

        $ringkas = fn (string $kunci): array => $nilai->groupBy($kunci)->sortKeys()->map(fn (Collection $kelompok): array => [
            'tepat' => $kelompok->where('tepat', true)->count(),
            'dinilai' => $kelompok->count(),
            'persen' => self::persen($kelompok->where('tepat', true)->count(), $kelompok->count()),
        ])->all();

        return ['unit' => $ringkas('unit'), 'kategori' => $ringkas('kategori')];
    }

    /**
     * Tanggapan pelapor atas hasil penanganan, dari log audit pengaduan pada periode (UC-06, US-13). Menerima hasil =
     * pelapor mengonfirmasi di Lacak, atau Admin menutup pengaduan karena pelapor sudah mengonfirmasi lewat telepon
     * (PenangananPengaduan::tutupLewatTelepon, hanya dari Menunggu Konfirmasi).
     *
     * @param  Collection<int, Laporan>  $laporan
     * @return array{terima: int, tolak: int, otomatis: int, terima_persen: int|null, tolak_persen: int|null}
     */
    private function konfirmasi(Collection $laporan): array
    {
        $aksi = [
            AksiAudit::PelaporMengonfirmasiHasil->value, AksiAudit::MenutupPengaduan->value, AksiAudit::PelaporMenolakHasil->value,
            AksiAudit::MenutupPengaduanOtomatis->value,
        ];
        $jumlah = collect();

        foreach ($laporan->modelKeys() === [] ? [] : array_chunk($laporan->modelKeys(), 500) as $potongan) {
            $jumlah = $jumlah->merge(LogAudit::query()
                ->whereIn('aksi', $aksi)
                ->whereIn('objek', array_map(fn (int $id): string => "laporan:{$id}", $potongan))
                ->pluck('aksi'));
        }

        $hitung = $jumlah->countBy();
        $terima = ($hitung[AksiAudit::PelaporMengonfirmasiHasil->value] ?? 0) + ($hitung[AksiAudit::MenutupPengaduan->value] ?? 0);
        $tolak = $hitung[AksiAudit::PelaporMenolakHasil->value] ?? 0;

        return [
            'terima' => $terima,
            'tolak' => $tolak,
            'otomatis' => $hitung[AksiAudit::MenutupPengaduanOtomatis->value] ?? 0,
            'terima_persen' => self::persen($terima, $terima + $tolak),
            'tolak_persen' => self::persen($tolak, $terima + $tolak),
        ];
    }

    /**
     * @param  array{dari: string, sampai: string, unit_id?: int|null, tahun_wbs?: int|null}  $filter
     * @param  Collection<int, Laporan>  $pengaduan
     * @return array<string, mixed>
     */
    private function wbs(User $user, array $filter, Collection $pengaduan): array
    {
        $laporan = $this->periode(Laporan::query()->rekapWbsBagi($user), $filter)
            ->with(self::KOLOM_RIWAYAT)
            ->get(['id', 'jenis', 'kategori_id', 'status', 'kesimpulan', 'hasil_ditindaklanjuti_pada', 'dibuat_pada']);

        $waktuStatus = fn (Laporan $item, StatusLaporan $status): ?CarbonImmutable => ($waktu = $item->riwayatStatus->where('status_baru', $status)->min('waktu')) === null
            ? null
            : CarbonImmutable::parse($waktu);

        $keputusan = $laporan->map(fn (Laporan $item): ?CarbonImmutable => $waktuStatus($item, StatusLaporan::Diinvestigasi) ?? $waktuStatus($item, StatusLaporan::TidakDitindaklanjuti));
        $layak = $laporan->filter(fn (Laporan $item): bool => $waktuStatus($item, StatusLaporan::Diinvestigasi) !== null);
        $berkesimpulan = $laporan->whereNotNull('kesimpulan');
        $perJenis = $laporan->countBy('kategori_id');

        return [
            'per_jenis' => Kategori::query()->where('jenis', JenisLaporan::Wbs->value)->urutTampil()->get(['id', 'nama'])
                ->map(fn (Kategori $kategori): array => ['label' => $kategori->nama, 'nilai' => RekapLaporan::samarkan($perJenis[$kategori->id] ?? 0)])
                ->all(),
            'per_triwulan' => app(RekapLaporan::class)->wbsPerKategoriPerTriwulan($user, (int) ($filter['tahun_wbs'] ?? CarbonImmutable::parse($filter['sampai'])->year)),
            'tahun' => (int) ($filter['tahun_wbs'] ?? CarbonImmutable::parse($filter['sampai'])->year),
            'layak' => RekapLaporan::samarkan($layak->count()),
            'tidak_layak' => RekapLaporan::samarkan($laporan->filter(fn (Laporan $item): bool => $waktuStatus($item, StatusLaporan::TidakDitindaklanjuti) !== null)->count()),
            'lama_telaah_hari' => self::rataRataWbs($laporan->map(fn (Laporan $item, int $i): ?int => $keputusan[$i] === null ? null : WaktuLokal::selisihHariKerja($item->dibuat_pada, $keputusan[$i]))),
            'lama_investigasi_hari' => self::rataRataWbs($layak->map(function (Laporan $item) use ($waktuStatus): ?int {
                $selesai = $waktuStatus($item, StatusLaporan::Selesai);

                return $selesai === null ? null : WaktuLokal::selisihHariKerja($waktuStatus($item, StatusLaporan::Diinvestigasi), $selesai);
            })),
            'perpanjangan' => RekapLaporan::samarkan($laporan->sum(fn (Laporan $item): int => $item->riwayatStatus->where('status_baru', StatusLaporan::DiinvestigasiDiperpanjang)->count())),
            'ditindaklanjuti_persen' => $berkesimpulan->count() < RekapLaporan::MINIMAL_WBS
                ? null
                : self::persen($berkesimpulan->whereNotNull('hasil_ditindaklanjuti_pada')->count(), $berkesimpulan->count()),
            'pindah_ke_wbs' => RekapLaporan::samarkan($pengaduan->where('status', StatusLaporan::DipindahKeWbs)->count()),
        ];
    }

    /**
     * @param  Builder<Laporan>  $query
     * @param  array{dari: string, sampai: string, unit_id?: int|null}  $filter
     * @return Builder<Laporan>
     */
    private function periode(Builder $query, array $filter): Builder
    {
        return $query
            ->whereBetween('dibuat_pada', [WaktuLokal::awalHari($filter['dari']), WaktuLokal::akhirHari($filter['sampai'])])
            ->when(filled($filter['unit_id'] ?? null), fn (Builder $unit) => $unit->where('unit_id', $filter['unit_id']));
    }

    /**
     * @param  Collection<int, int|null>  $nilai
     */
    private static function rataRata(Collection $nilai): ?float
    {
        $ada = $nilai->reject(fn (?int $hari): bool => $hari === null);

        return $ada->isEmpty() ? null : round($ada->avg(), 1);
    }

    /**
     * Rata-rata WBS yang dasarnya kurang dari 3 laporan disembunyikan, seperti jumlahnya.
     *
     * @param  Collection<int, int|null>  $nilai
     */
    private static function rataRataWbs(Collection $nilai): ?float
    {
        return $nilai->reject(fn (?int $hari): bool => $hari === null)->count() < RekapLaporan::MINIMAL_WBS ? null : self::rataRata($nilai);
    }

    private static function persen(int $bagian, int $dasar): ?int
    {
        return $dasar === 0 ? null : (int) round($bagian / $dasar * 100);
    }
}
