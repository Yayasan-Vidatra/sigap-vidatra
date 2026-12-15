<?php

namespace App\Services\Rekap;

use App\Enums\AksiAudit;
use App\Enums\StatusLaporan;
use App\Filament\Support\LabelRingkas;
use App\Models\Disposisi;
use App\Models\Laporan;
use App\Models\LogAudit;
use App\Models\RiwayatStatus;
use App\Models\User;
use App\Services\WaktuLokal;
use App\Services\Wbs\AksesWbs;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Properties;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Ekspor Excel baris data tabel panel (US-23, UC-14, F-14, log deviasi 2026-11-20 "US-23, UC-14, F-14, Bagian 9").
 *
 * Sumber baris selalu scope hak akses tabel itu (cakupan()), sama dengan getEloquentQuery() resource-nya; filter tabel
 * hanya mempersempitnya. ID baris diambil sekali di awal, lalu ditulis per potongan, sehingga tidak terpotong
 * pagination dan jumlah baris berkas sama dengan jumlah yang dicatat. Kolom WBS dibatasi dan hanya kolom itu yang
 * dibaca dari basis data: tanpa identitas pelapor, terlapor, kronologi, tautan bukti, lampiran, dan catatan internal.
 * Setiap ekspor dicatat di log audit, dan ID lognya ikut ditulis di properti berkas.
 */
class EksporTabel
{
    /**
     * Tabel yang bisa diekspor, berkunci nama pendek yang dipakai di nama berkas.
     *
     * @var array<string, string>
     */
    public const TABEL = [
        'pengaduan' => 'Kotak Masuk Pengaduan',
        'pengaduan-unit' => 'Pengaduan Unit',
        'wbs' => 'Ruang Kerja WBS',
        'hasil-wbs' => 'Hasil WBS',
    ];

    private const UKURAN_POTONGAN = 500;

    /**
     * Kolom laporan yang dibaca untuk ekspor WBS. Kolom terenkripsi (judul, kronologi, lokasi, saksi, rekomendasi)
     * sengaja tidak dibaca.
     *
     * @var list<string>
     */
    private const KOLOM_WBS = ['id', 'kode_lacak', 'jenis', 'kategori_id', 'unit_id', 'kedudukan_terlapor', 'status', 'dibuat_pada', 'batas_waktu'];

    /**
     * @param  Builder<Laporan>|null  $tersaring  query tabel yang sudah difilter; null untuk "Semua data saya"
     * @return array{path: string, nama: string, baris: int, log: LogAudit}
     */
    public function ekspor(User $user, string $tabel, ?Builder $tersaring, string $keteranganFilter): array
    {
        Gate::forUser($user)->authorize('eksporTabel', [Laporan::class, $tabel]);

        $cakupan = self::cakupan($user, $tabel);
        $query = $tersaring === null
            ? $cakupan
            : $tersaring->whereIn('laporan.id', $cakupan->select('laporan.id'));

        $id = $query->reorder()->orderBy('laporan.id')->pluck('laporan.id')->all();
        $waktu = now();
        $log = LogAudit::catatObjek($user, AksiAudit::MengeksporTabel, mb_substr(
            sprintf('ekspor:%s:%d baris:%s', $tabel, count($id), $keteranganFilter),
            0,
            150,
        ));

        $path = tempnam(sys_get_temp_dir(), 'ekspor').'.xlsx';
        $writer = new Writer(self::opsi($user, $tabel, $keteranganFilter, count($id), $waktu, $log));
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName(mb_substr(self::TABEL[$tabel], 0, 31));

        $wbs = in_array($tabel, ['wbs', 'hasil-wbs'], true);
        $denganIdentitas = $tabel === 'pengaduan';
        $writer->addRow(Row::fromValues($wbs ? self::judulWbs($tabel) : self::judulPengaduan($denganIdentitas)));

        foreach (array_chunk($id, self::UKURAN_POTONGAN) as $potongan) {
            $baris = $wbs
                ? Laporan::query()->whereKey($potongan)->orderBy('id')->with(['kategori:id,nama', 'unit:id,nama', 'riwayatStatus:id,laporan_id,status_lama,status_baru,waktu'])->get(self::KOLOM_WBS)
                    ->map(fn (Laporan $laporan): array => self::barisWbs($laporan, $tabel))
                : Laporan::query()->whereKey($potongan)->orderBy('id')->with(self::relasiPengaduan($denganIdentitas))->get()
                    ->map(fn (Laporan $laporan): array => self::barisPengaduan($laporan, $denganIdentitas, $waktu));

            foreach ($baris as $nilai) {
                $writer->addRow(new Row(array_map(fn (mixed $isi): Cell => $isi instanceof Cell ? $isi : Cell::fromValue($isi), $nilai)));
            }
        }

        $writer->close();

        return ['path' => $path, 'nama' => self::namaBerkas($tabel, $waktu), 'baris' => count($id), 'log' => $log];
    }

    /**
     * Scope hak akses setiap tabel, sama dengan getEloquentQuery() resource-nya.
     *
     * @return Builder<Laporan>
     */
    public static function cakupan(User $user, string $tabel): Builder
    {
        return match ($tabel) {
            'pengaduan' => Laporan::query()->kotakMasukPengaduan($user),
            'pengaduan-unit' => Laporan::query()->pengaduanUnitPic($user),
            'wbs' => Laporan::query()->wbsTerbukaBagi($user),
            'hasil-wbs' => Laporan::query()->whereIn('id', AksesWbs::idHasilUntuk($user)),
            default => Laporan::query()->whereRaw('1 = 0'),
        };
    }

    /**
     * sigap-<tabel>-<YYYYMMDD-HHmm>.xlsx dalam WITA, tanpa nama orang.
     */
    public static function namaBerkas(string $tabel, CarbonInterface $waktu): string
    {
        return "sigap-{$tabel}-".WaktuLokal::keLokal($waktu)->format('Ymd-Hi').'.xlsx';
    }

    private static function opsi(User $user, string $tabel, string $filter, int $jumlah, CarbonInterface $waktu, LogAudit $log): Options
    {
        $waktuLokal = WaktuLokal::tampilkan($waktu, 'd F Y, H.i');
        $keterangan = "Filter: {$filter}. Jumlah baris: {$jumlah}. Diekspor: {$waktuLokal}. ID log audit: {$log->getKey()}.";

        $opsi = new Options;
        $opsi->setProperties(new Properties(
            title: self::TABEL[$tabel],
            subject: 'Ekspor SIGAP Vidatra',
            application: 'SIGAP Vidatra',
            creator: $user->name,
            lastModifiedBy: $user->name,
            keywords: "SIGAP Vidatra; {$tabel}; log audit {$log->getKey()}",
            description: $keterangan,
            category: 'Ekspor tabel',
            language: 'id-ID',
            customProperties: [
                'Filter' => $filter,
                'Jumlah baris' => (string) $jumlah,
                'Waktu ekspor' => $waktuLokal,
                'ID log audit' => (string) $log->getKey(),
            ],
        ));

        return $opsi;
    }

    /**
     * @return list<string>
     */
    private static function judulPengaduan(bool $denganIdentitas): array
    {
        return [
            'Kode lacak', 'Tanggal masuk', 'Unit', 'Kategori', 'Label', 'Judul', 'Status', 'PIC', 'Tenggat', 'Tanggal selesai',
            'Lama penanganan (hari kerja, tanpa masa jeda)', 'Ketepatan waktu', 'Nilai kepuasan',
            ...($denganIdentitas ? ['Nama pelapor', 'Surel pelapor', 'No. HP pelapor'] : []),
        ];
    }

    /**
     * @return list<string>
     */
    private static function relasiPengaduan(bool $denganIdentitas): array
    {
        return [
            'unit:id,nama', 'kategori:id,nama', 'label:id,nama', 'disposisi.pic:id,name',
            'riwayatStatus:id,laporan_id,status_lama,status_baru,oleh_user_id,waktu',
            ...($denganIdentitas ? ['identitasPelapor'] : []),
        ];
    }

    /**
     * @return list<Cell|string|int|null>
     */
    private static function barisPengaduan(Laporan $laporan, bool $denganIdentitas, CarbonInterface $sekarang): array
    {
        /** @var Collection<int, RiwayatStatus> $riwayat */
        $riwayat = $laporan->riwayatStatus;
        $selesai = WaktuPenanganan::waktuSelesai($laporan, $riwayat);
        $tepat = WaktuPenanganan::tepatWaktu($laporan, $selesai, $sekarang);
        /** @var Disposisi|null $disposisi */
        $disposisi = $laporan->disposisi->sortByDesc('id')->first();
        $identitas = $laporan->identitasPelapor;

        return [
            $laporan->kode_lacak,
            self::tanggal($laporan->dibuat_pada, true),
            $laporan->unit->nama ?? '',
            $laporan->kategori->nama ?? '',
            $laporan->label->pluck('nama')->implode(', '),
            (string) $laporan->judul,
            $laporan->status->getLabel(),
            $disposisi?->pic->name ?? '',
            self::tanggal($laporan->batas_waktu),
            self::tanggal($selesai, true),
            WaktuPenanganan::lamaPenanganan($laporan, $riwayat),
            match ($tepat) {
                true => 'Tepat waktu',
                false => 'Terlambat',
                null => '',
            },
            $laporan->penilaian,
            ...($denganIdentitas ? [$identitas->nama ?? '', $identitas?->email ?? '', $identitas->no_hp ?? ''] : []),
        ];
    }

    /**
     * @return list<string>
     */
    private static function judulWbs(string $tabel): array
    {
        return [
            $tabel === 'hasil-wbs' ? 'No.' : 'Kode lacak', 'Jenis pelanggaran', 'Tempat kejadian', 'Kedudukan terlapor', 'Status',
            'Tanggal masuk', 'Tenggat', 'Hasil telaah', 'Tanggal selesai',
        ];
    }

    /**
     * Hasil WBS untuk Saya sengaja tidak menampilkan kode lacak (HasilWbsResource), sehingga ekspornya memakai nomor.
     *
     * @return list<Cell|string>
     */
    private static function barisWbs(Laporan $laporan, string $tabel): array
    {
        return [
            $tabel === 'hasil-wbs' ? "#{$laporan->getKey()}" : $laporan->kode_lacak,
            $laporan->kategori->nama ?? '',
            $laporan->unit->nama ?? '',
            LabelRingkas::kedudukan($laporan->kedudukan_terlapor),
            $laporan->status->getLabel(),
            self::tanggal($laporan->dibuat_pada, true),
            self::tanggal($laporan->batas_waktu),
            self::hasilTelaah($laporan),
            self::tanggal(WaktuPenanganan::waktuSelesai($laporan, $laporan->riwayatStatus), true),
        ];
    }

    /**
     * Keputusan telaah dari riwayat: layak bila pernah masuk investigasi, tidak layak bila dihentikan saat telaah.
     */
    public static function hasilTelaah(Laporan $laporan): string
    {
        $status = $laporan->riwayatStatus->pluck('status_baru');

        return match (true) {
            $status->contains(StatusLaporan::Diinvestigasi) => 'Layak investigasi',
            $status->contains(StatusLaporan::TidakDitindaklanjuti) => 'Tidak layak',
            in_array($laporan->status, [StatusLaporan::DialihkanKeSekolah, StatusLaporan::DirujukKePokjaBsan, StatusLaporan::DialihkanKeKomiteEtik], true) => 'Dialihkan',
            default => 'Belum diputuskan',
        };
    }

    /**
     * Sel tanggal Excel (bukan teks) dalam waktu WITA, agar bisa difilter dan diurutkan per bulan. OpenSpout menulis jam
     * dinding objek tanggal apa adanya, sehingga nilainya diubah ke WITA lebih dulu.
     */
    private static function tanggal(?CarbonInterface $waktu, bool $denganJam = false): Cell
    {
        if ($waktu === null) {
            return Cell::fromValue(null);
        }

        return Cell::fromValue(WaktuLokal::keLokal($waktu), (new Style)->setFormat($denganJam ? 'dd/mm/yyyy hh:mm' : 'dd/mm/yyyy'));
    }
}
