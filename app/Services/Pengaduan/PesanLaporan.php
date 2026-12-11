<?php

namespace App\Services\Pengaduan;

use App\Enums\AksiAudit;
use App\Enums\PengirimPesan;
use App\Enums\StatusLaporan;
use App\Events\PesanLaporanTerkirim;
use App\Exceptions\AksiPengaduanTidakSah;
use App\Models\Laporan;
use App\Models\LogAudit;
use App\Models\Pesan;
use App\Models\User;
use App\Services\Lampiran\PelampirUnggahan;
use App\Services\Lampiran\PenyimpanTautanBukti;
use App\Services\WaktuLokal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Kanal pesan dua arah (UC-05, US-09, F-06): pelapor dan Admin Pengaduan saling berkirim pesan. Pelapor WBS
 * memakai kanal yang sama dari halaman Lacak; balasan Tim WBS menyusul bersama Ruang Kerja WBS (Hari 10).
 * Pelapor boleh menyertakan lampiran tambahan lewat unggah bertahap yang sudah ada (dipindai lewat queue).
 * Admin boleh menulis catatan internal yang tidak terlihat pelapor. PIC Unit tidak melihat kanal ini.
 * Setelah Selesai atau Ditolak, pelapor tidak bisa mengirim pesan lagi; Admin tetap bisa. Pengaduan yang dipindah ke
 * WBS tertutup bagi pelapor dan Admin, karena percakapannya ikut pindah ke laporan WBS. Setiap pesan
 * memicu PesanLaporanTerkirim untuk surel pemberitahuan tanpa isi pesan.
 *
 * Menunggu info pelapor (revisi 20-11, hanya pengaduan): Admin yang mengirim pertanyaan boleh sekaligus memindah
 * pengaduan ke status itu; hitungan SLA berhenti. Saat pelapor membalas di Lacak, status kembali ke status sebelumnya
 * dan batas waktu digeser sebanyak hari kerja yang terjeda. Kedua perubahan tercatat di riwayat_status.
 */
class PesanLaporan
{
    public const MAKS_ISI = 2000;

    /**
     * Status yang menutup kanal pesan bagi pelapor.
     *
     * @var list<StatusLaporan>
     */
    public const STATUS_TERTUTUP_BAGI_PELAPOR = [
        StatusLaporan::Selesai, StatusLaporan::Ditolak, StatusLaporan::TidakDitindaklanjuti, StatusLaporan::DipindahKeWbs,
    ];

    /**
     * Status asal yang boleh dijeda: sebelum unit selesai menindaklanjuti.
     *
     * @var list<StatusLaporan>
     */
    public const STATUS_BISA_DIJEDA = [StatusLaporan::Diterima, StatusLaporan::Terverifikasi, StatusLaporan::Diproses];

    /** Pengaduan yang menunggu info pelapor selama ini (hari kerja) diberi tanda di Kotak Masuk. */
    public const HARI_KERJA_TANDA_JEDA = 14;

    public function __construct(
        private PelampirUnggahan $pelampir,
        private PenyimpanTautanBukti $tautan,
        private PengubahStatus $pengubah,
    ) {}

    public static function bisaDijeda(Laporan $laporan): bool
    {
        return ! $laporan->isWbs() && in_array($laporan->status, self::STATUS_BISA_DIJEDA, true);
    }

    public static function pelaporBolehMengirim(Laporan $laporan): bool
    {
        return ! in_array($laporan->status, self::STATUS_TERTUTUP_BAGI_PELAPOR, true);
    }

    /**
     * Dipanggil halaman Lacak (H-07) setelah pelapor membuktikan kode lacaknya.
     *
     * @param  list<string>  $idUnggahan  unggahan pengaduan yang sudah selesai diperiksa
     * @param  list<string>  $tautan  tautan Google Drive yang sudah lolos validasi dan disetujui pelapor
     */
    public function kirimDariPelapor(Laporan $laporan, string $isi, array $idUnggahan = [], array $tautan = []): Pesan
    {
        $isi = $this->periksaIsi($isi);

        if (! self::pelaporBolehMengirim($laporan->fresh() ?? $laporan)) {
            throw AksiPengaduanTidakSah::laporanDitutup();
        }

        return DB::transaction(function () use ($laporan, $isi, $idUnggahan, $tautan): Pesan {
            $pesan = $laporan->pesan()->create([
                'pengirim' => PengirimPesan::Pelapor,
                'isi' => $isi,
                'internal' => false,
            ]);

            $this->pelampir->lampirkan($laporan, $idUnggahan, $pesan);
            $this->tautan->simpan($laporan, $tautan, $pesan);
            LogAudit::catat(null, AksiAudit::PelaporMengirimPesan, $laporan);
            PesanLaporanTerkirim::dispatch($pesan);
            $this->lanjutkanSetelahJeda($laporan);

            return $pesan;
        });
    }

    /**
     * Pesan Admin Pengaduan dari H-11, atau Tim WBS/penelaah dari H-13 (tampil di Lacak sebagai "Tim WBS").
     * Catatan internal tidak pernah tampil di halaman Lacak. $tungguJawaban memindah pengaduan ke Menunggu info
     * pelapor (SLA dijeda); tidak berlaku untuk WBS dan catatan internal.
     */
    public function kirimDariPetugas(Laporan $laporan, User $petugas, string $isi, bool $internal, bool $tungguJawaban = false): Pesan
    {
        Gate::forUser($petugas)->authorize($laporan->isWbs() ? 'tanganiLaporanWbs' : 'kelolaPengaduan', $laporan);

        $isi = $this->periksaIsi($isi);

        if (! $laporan->isWbs() && ($laporan->fresh() ?? $laporan)->status === StatusLaporan::DipindahKeWbs) {
            throw AksiPengaduanTidakSah::laporanDitutup();
        }

        if ($tungguJawaban && ($internal || $laporan->isWbs())) {
            throw new AksiPengaduanTidakSah('Menunggu info pelapor hanya untuk pesan pengaduan yang terlihat pelapor.');
        }

        return DB::transaction(function () use ($laporan, $petugas, $isi, $internal, $tungguJawaban): Pesan {
            $pesan = $laporan->pesan()->create([
                'pengirim' => PengirimPesan::Petugas,
                'pengirim_user_id' => $petugas->getKey(),
                'isi' => $isi,
                'internal' => $internal,
            ]);

            LogAudit::catat($petugas, AksiAudit::MembalasPesan, $laporan);

            if ($tungguJawaban) {
                // Surel "pesan baru" sudah memberi tahu pelapor, jadi perubahan status tidak dikirim terpisah.
                $this->pengubah->ubah(
                    $laporan,
                    $petugas,
                    PengubahStatus::dariStatus(self::STATUS_BISA_DIJEDA, 'dipindah ke Menunggu info pelapor'),
                    StatusLaporan::MenungguInfoPelapor,
                    AksiAudit::MemintaInfoPelapor,
                    function (Laporan $terkunci): null {
                        $terkunci->status_sebelum_jeda = $terkunci->status;
                        $terkunci->jeda_sejak = now();

                        return null;
                    },
                    beritahuPelapor: false,
                );
            }

            PesanLaporanTerkirim::dispatch($pesan);

            return $pesan;
        });
    }

    /**
     * Balasan pelapor mengakhiri jeda: status kembali dan batas waktu digeser sebanyak hari kerja yang terjeda.
     */
    private function lanjutkanSetelahJeda(Laporan $laporan): void
    {
        $terbaru = $laporan->fresh();

        if ($terbaru?->status !== StatusLaporan::MenungguInfoPelapor) {
            return;
        }

        $this->pengubah->ubah(
            $terbaru,
            null,
            PengubahStatus::dariStatus([StatusLaporan::MenungguInfoPelapor], 'dilanjutkan'),
            $terbaru->status_sebelum_jeda ?? StatusLaporan::Diterima,
            null,
            function (Laporan $terkunci): string {
                $hari = WaktuLokal::selisihHariKerja($terkunci->jeda_sejak ?? now(), now());

                if ($terkunci->batas_waktu !== null) {
                    $terkunci->batas_waktu = WaktuLokal::tambahHariKerja($terkunci->batas_waktu, $hari);
                }

                $terkunci->status_sebelum_jeda = null;
                $terkunci->jeda_sejak = null;

                return "Pelapor membalas. SLA dijeda {$hari} hari kerja"
                    .($terkunci->batas_waktu !== null ? '; batas waktu menjadi '.WaktuLokal::tampilkan($terkunci->batas_waktu, 'j M Y').'.' : '.');
            },
            beritahuPelapor: false,
        );
    }

    /**
     * Pengaduan yang sudah 14 hari kerja menunggu info pelapor tanpa balasan (tanda di Kotak Masuk; tidak ditutup
     * otomatis).
     */
    public static function jedaTerlaluLama(Laporan $laporan): bool
    {
        return $laporan->status === StatusLaporan::MenungguInfoPelapor
            && $laporan->jeda_sejak !== null
            && $laporan->jeda_sejak->lessThanOrEqualTo(self::batasTandaJeda());
    }

    /**
     * Jeda yang dimulai pada atau sebelum waktu ini sudah 14 hari kerja (tanggal WITA).
     */
    public static function batasTandaJeda(): CarbonImmutable
    {
        return WaktuLokal::keLokal(now())->startOfDay()->subWeekdays(self::HARI_KERJA_TANDA_JEDA)->endOfDay()->setTimezone(config('app.timezone'));
    }

    private function periksaIsi(string $isi): string
    {
        $isi = trim($isi);

        if ($isi === '') {
            throw AksiPengaduanTidakSah::pesanKosong();
        }

        return mb_substr($isi, 0, self::MAKS_ISI);
    }
}
