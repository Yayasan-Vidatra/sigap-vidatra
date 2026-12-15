<?php

namespace Tests\Feature;

use App\Enums\Peran;
use App\Enums\StatusLaporan;
use App\Enums\TujuanPengalihan;
use App\Filament\Resources\Pengaduan\Pages\ListPengaduan;
use App\Filament\Resources\Pengaduan\Pages\ViewPengaduan;
use App\Filament\Resources\Pengaduan\Tables\PengaduanTable;
use App\Http\Controllers\LacakController;
use App\Models\Kategori;
use App\Models\Label;
use App\Models\Laporan;
use App\Models\Pengalihan;
use App\Models\Pengaturan;
use App\Models\Unit;
use App\Models\User;
use App\Services\Pengaduan\KonfirmasiPelapor;
use App\Services\Pengaduan\PenangananPengaduan;
use App\Services\Rekap\EksporRekap;
use App\Services\Rekap\EksporTabel;
use App\Services\Rekap\IndikatorLaporan;
use App\Services\Rekap\RekapLaporan;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Filament\Forms\Components\CheckboxList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;
use ZipArchive;

/**
 * Perbaikan temuan uji browser revisi 20-11 (US-08, US-09, US-11, US-22, US-23, F-04, H-02, H-04, H-07, H-11, H-18).
 */
class TemuanUjiRevisiTest extends TestCase
{
    use RefreshDatabase;

    private Unit $sd;

    private Kategori $kategori;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        // Selasa, 15 Desember 2026, 12.00 WITA.
        $this->travelTo(CarbonImmutable::parse('2026-12-15 04:00:00'));
        $this->sd = Unit::factory()->create(['nama' => 'SD YPVDP']);
        $this->kategori = Kategori::factory()->create(['nama' => 'Fasilitas']);
    }

    public function test_waiting_for_your_answer_step_shows_the_latest_change_to_that_status(): void
    {
        $laporan = $this->pengaduan(['status' => StatusLaporan::MenungguInfoPelapor, 'status_sebelum_jeda' => StatusLaporan::Diproses, 'jeda_sejak' => '2026-12-15 03:27:00']);
        $this->riwayat($laporan, StatusLaporan::Terverifikasi, StatusLaporan::Diproses, '2026-11-19 06:35:00');
        $this->riwayat($laporan, StatusLaporan::Diproses, StatusLaporan::MenungguInfoPelapor, '2026-11-25 01:00:00');
        $this->riwayat($laporan, StatusLaporan::MenungguInfoPelapor, StatusLaporan::Diproses, '2026-11-26 01:00:00');
        $this->riwayat($laporan, StatusLaporan::Diproses, StatusLaporan::MenungguInfoPelapor, '2026-12-15 03:27:00');

        $langkah = collect(LacakController::dataDetail($laporan->fresh())['tahapan'])->firstWhere('label', 'Menunggu jawaban Anda');

        $this->assertSame('15 Des, 11.27 WITA', $langkah['waktu']);
    }

    public function test_lacak_text_for_waiting_differs_from_the_status_email(): void
    {
        $laporan = $this->pengaduan(['status' => StatusLaporan::MenungguInfoPelapor, 'status_sebelum_jeda' => StatusLaporan::Diproses, 'jeda_sejak' => now()]);

        $this->assertSame(
            'Baca pesan petugas di bawah, lalu balas. Penanganan dilanjutkan setelah Anda membalas.',
            LacakController::dataDetail($laporan)['status']['penjelasan'],
        );
        $this->assertStringContainsString('Buka halaman Lacak Laporan', StatusLaporan::MenungguInfoPelapor->penjelasanUntukPelapor());
    }

    public function test_drive_warning_names_the_sharing_email_from_settings_or_falls_back(): void
    {
        $cadangan = 'Bagikan akses hanya ke surel yang diberikan petugas, bukan "siapa saja yang memiliki tautan".';
        $pengaduan = $this->pengaduan();
        $wbs = Laporan::factory()->wbs()->for($this->sd)->create();

        $this->get('/pengaduan')->assertInertia(fn (AssertableInertia $halaman) => $halaman->where('berbagiDrive', $cadangan));
        $this->assertSame($cadangan, LacakController::dataDetail($wbs)['berbagiDrive']);

        Pengaturan::query()->updateOrCreate(['kunci' => Pengaturan::PENGADUAN_SUREL_DRIVE], ['nilai' => 'pengaduan@vidatra.sch.id']);
        Pengaturan::query()->updateOrCreate(['kunci' => Pengaturan::WBS_SALURAN_SUREL], ['nilai' => 'spi@vidatra.sch.id']);

        $teksPengaduan = 'Bagikan akses ke surel petugas pengaduan@vidatra.sch.id, bukan "siapa saja yang memiliki tautan".';
        $this->get('/pengaduan')->assertInertia(fn (AssertableInertia $halaman) => $halaman->where('berbagiDrive', $teksPengaduan));
        $this->assertSame($teksPengaduan, LacakController::dataDetail($pengaduan)['berbagiDrive']);
        $this->assertSame('Bagikan akses ke surel petugas spi@vidatra.sch.id, bukan "siapa saja yang memiliki tautan".', LacakController::dataDetail($wbs)['berbagiDrive']);
    }

    public function test_one_late_rule_is_shared_by_dashboard_inbox_export_and_report_and_skips_referrals(): void
    {
        $lewat = '2026-12-10 15:59:59';
        $this->pengaduan(['kode_lacak' => 'PGD-DITERIMA', 'status' => StatusLaporan::Diterima, 'batas_waktu' => $lewat]);
        $this->pengaduan(['kode_lacak' => 'PGD-DIPROSES', 'status' => StatusLaporan::Diproses, 'batas_waktu' => $lewat]);
        $this->pengaduan(['kode_lacak' => 'PGD-JEDA', 'status' => StatusLaporan::MenungguInfoPelapor, 'status_sebelum_jeda' => StatusLaporan::Diproses, 'jeda_sejak' => now(), 'batas_waktu' => $lewat]);
        $this->pengaduan(['kode_lacak' => 'PGD-DITOLAK', 'status' => StatusLaporan::Ditolak, 'batas_waktu' => $lewat]);
        $this->pengaduan(['kode_lacak' => 'PGD-KE-SEKOLAH', 'status' => StatusLaporan::DialihkanKeSekolah, 'batas_waktu' => $lewat]);
        $keEtik = $this->pengaduan(['kode_lacak' => 'PGD-KE-ETIK', 'status' => StatusLaporan::DialihkanKeKomiteEtik, 'batas_waktu' => $lewat]);
        Pengalihan::factory()->for($keEtik)->create(['tujuan' => TujuanPengalihan::KomiteEtik, 'diterima_pada' => '2026-12-01 02:00:00', 'catatan_tindak_lanjut' => 'Sudah ditindaklanjuti.']);
        $this->pengaduan(['kode_lacak' => 'PGD-BELUM', 'status' => StatusLaporan::Diproses, 'batas_waktu' => '2026-12-30 15:59:59']);
        $telat = $this->pengaduan(['kode_lacak' => 'PGD-SELESAI-TELAT', 'status' => StatusLaporan::Selesai, 'batas_waktu' => $lewat]);
        $this->riwayat($telat, StatusLaporan::Diproses, StatusLaporan::Selesai, '2026-12-11 02:00:00');
        $tepat = $this->pengaduan(['kode_lacak' => 'PGD-SELESAI-TEPAT', 'status' => StatusLaporan::Selesai, 'batas_waktu' => $lewat]);
        $this->riwayat($tepat, StatusLaporan::Diproses, StatusLaporan::Selesai, '2026-12-09 02:00:00');
        $admin = User::factory()->peran(Peran::AdminPengaduan)->denganMfa()->create();

        $kartu = collect(app(RekapLaporan::class)->ringkasan($admin))->firstWhere('label', 'Lewat batas waktu');
        $this->assertSame(2, $kartu['nilai']);

        $this->actingAs($admin);
        Livewire::test(ListPengaduan::class)
            ->filterTable('lewat_batas', true)
            ->assertCanSeeTableRecords(Laporan::query()->whereIn('kode_lacak', ['PGD-DITERIMA', 'PGD-DIPROSES'])->get())
            ->assertCountTableRecords(2);
        $this->assertSame(['PGD-DIPROSES', 'PGD-DITERIMA'], Laporan::query()->get()->filter(fn (Laporan $laporan): bool => PengaduanTable::lewatBatas($laporan))->pluck('kode_lacak')->sort()->values()->all());

        $ekspor = $this->bacaEkspor($admin);
        $ketepatan = array_column(array_map(fn (array $baris): array => [$baris[0], $baris[11]], $ekspor['baris']), 1, 0);
        $this->assertSame([
            'PGD-DITERIMA' => 'Terlambat', 'PGD-DIPROSES' => 'Terlambat', 'PGD-JEDA' => '', 'PGD-DITOLAK' => '',
            'PGD-KE-SEKOLAH' => '', 'PGD-KE-ETIK' => '', 'PGD-BELUM' => '',
            'PGD-SELESAI-TELAT' => 'Terlambat', 'PGD-SELESAI-TEPAT' => 'Tepat waktu',
        ], $ketepatan);

        $rekap = app(RekapLaporan::class)->rekapPengaduan($admin, ['dari' => '2026-12-01', 'sampai' => '2026-12-31']);
        $this->assertSame(3, array_sum(array_column($rekap, 'lewat_sla')));
        $kepatuhan = app(IndikatorLaporan::class)->hitung($admin, EksporRekap::periksaFilter(['dari' => '2026-12-01', 'sampai' => '2026-12-31']))['pengaduan']['kepatuhan']['unit']['SD YPVDP'];
        $this->assertSame(['tepat' => 1, 'dinilai' => 4, 'persen' => 25], $kepatuhan);
    }

    public function test_report_uses_working_days_without_the_pause(): void
    {
        // Masuk Senin 7 Des, dijeda Selasa 8 sampai Kamis 10 (2 hari kerja), selesai Senin 14 Des: 5 - 2 = 3 hari kerja.
        $laporan = $this->pengaduan(['status' => StatusLaporan::Selesai, 'dibuat_pada' => '2026-12-07 02:00:00']);
        $this->riwayat($laporan, StatusLaporan::Diproses, StatusLaporan::MenungguInfoPelapor, '2026-12-08 02:00:00');
        $this->riwayat($laporan, StatusLaporan::MenungguInfoPelapor, StatusLaporan::Diproses, '2026-12-10 02:00:00');
        $this->riwayat($laporan, StatusLaporan::Diproses, StatusLaporan::Selesai, '2026-12-14 02:00:00');
        $admin = User::factory()->peran(Peran::AdminPengaduan)->denganMfa()->create();
        $filter = ['dari' => '2026-12-01', 'sampai' => '2026-12-31'];

        $this->assertSame(3.0, app(RekapLaporan::class)->rekapPengaduan($admin, $filter)[0]['rata_rata_hari']);
        $this->assertSame(3.0, app(IndikatorLaporan::class)->hitung($admin, EksporRekap::periksaFilter($filter))['pengaduan']['penyelesaian_hari']);
    }

    public function test_reporter_acceptance_counts_confirmation_in_lacak_and_by_phone(): void
    {
        $admin = User::factory()->peran(Peran::AdminPengaduan)->denganMfa()->create();
        [$diLacak, $lewatTelepon, $ditolak] = collect(range(1, 3))->map(fn (): Laporan => $this->pengaduan(['status' => StatusLaporan::MenungguKonfirmasi]))->all();

        app(KonfirmasiPelapor::class)->konfirmasi($diLacak);
        app(PenangananPengaduan::class)->tutupLewatTelepon($lewatTelepon, $admin, 'Pelapor menerima hasil lewat telepon.');
        app(KonfirmasiPelapor::class)->tolakHasil($ditolak, 'Atap masih bocor.');

        $konfirmasi = app(IndikatorLaporan::class)->hitung($admin, EksporRekap::periksaFilter(['dari' => '2026-12-01', 'sampai' => '2026-12-31']))['pengaduan']['konfirmasi'];

        $this->assertSame(['terima' => 2, 'tolak' => 1, 'otomatis' => 0, 'terima_persen' => 67, 'tolak_persen' => 33], $konfirmasi);
    }

    public function test_excel_date_columns_are_date_cells_in_wita(): void
    {
        $laporan = $this->pengaduan(['status' => StatusLaporan::Selesai, 'dibuat_pada' => '2026-12-07 02:15:00', 'batas_waktu' => '2026-12-24 15:59:59']);
        $this->riwayat($laporan, StatusLaporan::Diproses, StatusLaporan::Selesai, '2026-12-14 03:30:00');
        Laporan::factory()->wbs()->for($this->sd)->create(['dibuat_pada' => '2026-12-07 02:15:00']);

        $pengaduan = $this->bacaEkspor(User::factory()->peran(Peran::AdminPengaduan)->denganMfa()->create());
        $kolom = array_combine($pengaduan['judul'], $pengaduan['mentah'][0]);
        foreach (['Tanggal masuk' => '2026-12-07 10:15', 'Tenggat' => '2026-12-24 23:59', 'Tanggal selesai' => '2026-12-14 11:30'] as $judul => $waktu) {
            $this->assertInstanceOf(DateTimeInterface::class, $kolom[$judul], $judul);
            $this->assertSame($waktu, $kolom[$judul]->format('Y-m-d H:i'), $judul);
        }
        $this->assertStringContainsString('formatCode="dd/mm/yyyy hh:mm"', $pengaduan['gaya']);
        $this->assertStringContainsString('formatCode="dd/mm/yyyy"', $pengaduan['gaya']);

        $wbs = $this->bacaEkspor(User::factory()->peran(Peran::KetuaTimWbs)->denganMfa()->create(), 'wbs');
        $this->assertInstanceOf(DateTimeInterface::class, array_combine($wbs['judul'], $wbs['mentah'][0])['Tanggal masuk']);
    }

    public function test_label_dialog_lists_many_labels_as_checkboxes_and_saves(): void
    {
        $labels = Label::factory()->count(12)->sequence(fn ($urutan): array => ['nama' => 'Label uji '.($urutan->index + 10)])->create();
        $laporan = $this->pengaduan();
        $this->actingAs(User::factory()->peran(Peran::AdminPengaduan)->denganMfa()->create());

        Livewire::test(ViewPengaduan::class, ['record' => $laporan->id])
            ->mountAction('aturLabel')
            ->assertFormFieldExists('label', checkFieldUsing: fn (mixed $isian): bool => $isian instanceof CheckboxList
                && count($isian->getOptions()) === 12
                && $isian->isSearchable())
            ->fillForm(['label' => $labels->take(11)->modelKeys()])
            ->callMountedAction()
            ->assertNotified('Label tersimpan.');

        $this->assertCount(11, $laporan->label()->get());
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function pengaduan(array $atribut = []): Laporan
    {
        return Laporan::factory()->for($this->sd)->for($this->kategori)->create(['status' => StatusLaporan::Diproses, ...$atribut]);
    }

    private function riwayat(Laporan $laporan, StatusLaporan $lama, StatusLaporan $baru, string $waktu): void
    {
        $laporan->riwayatStatus()->create(['status_lama' => $lama, 'status_baru' => $baru, 'tampil_ke_pelapor' => false])
            ->forceFill(['waktu' => $waktu])
            ->save();
    }

    /**
     * @return array{judul: list<string>, baris: list<list<string>>, mentah: list<list<mixed>>, gaya: string}
     */
    private function bacaEkspor(User $user, string $tabel = 'pengaduan'): array
    {
        $hasil = app(EksporTabel::class)->ekspor($user, $tabel, null, 'Semua data');
        $zip = new ZipArchive;
        $zip->open($hasil['path']);
        $gaya = (string) $zip->getFromName('xl/styles.xml');
        $zip->close();

        $reader = new Reader;
        $reader->open($hasil['path']);
        $mentah = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $mentah[] = $row->toArray();
            }
        }
        $reader->close();
        @unlink($hasil['path']);

        $judul = array_map('strval', array_shift($mentah));
        $baris = array_map(fn (array $isi): array => array_map(fn (mixed $nilai): string => $nilai instanceof DateTimeInterface ? $nilai->format('Y-m-d H:i') : (string) $nilai, $isi), $mentah);

        return ['judul' => $judul, 'baris' => $baris, 'mentah' => $mentah, 'gaya' => $gaya];
    }
}
