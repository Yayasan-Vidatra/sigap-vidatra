<?php

namespace Tests\Feature;

use App\Enums\AksiAudit;
use App\Enums\KedudukanTerlapor;
use App\Enums\KesimpulanWbs;
use App\Enums\Peran;
use App\Enums\StatusLaporan;
use App\Filament\Pages\KinerjaPic;
use App\Filament\Pages\RekapEkspor;
use App\Filament\Resources\HasilWbs\Pages\ListHasilWbs;
use App\Filament\Resources\LaporanWbs\LaporanWbsResource;
use App\Filament\Resources\LaporanWbs\Pages\ListLaporanWbs;
use App\Filament\Resources\Pengaduan\Pages\ListPengaduan;
use App\Filament\Resources\PengaduanUnit\Pages\ListPengaduanUnit;
use App\Models\Disposisi;
use App\Models\IdentitasPelapor;
use App\Models\Kategori;
use App\Models\Laporan;
use App\Models\LogAudit;
use App\Models\Pesan;
use App\Models\Unit;
use App\Models\User;
use App\Services\Rekap\EksporRekap;
use App\Services\Rekap\EksporTabel;
use App\Services\Rekap\IndikatorLaporan;
use App\Services\Wbs\AksesWbs;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MembacaPdf;
use Tests\TestCase;
use ZipArchive;

/**
 * Tahap C revisi 20-11: ekspor Excel baris data, halaman Laporan (H-18), dan dasbor kinerja PIC (US-22, US-23, UC-14,
 * F-13, F-14, H-10, H-18; log deviasi 2026-11-20).
 */
class RevisiEksporLaporanTest extends TestCase
{
    use MembacaPdf, RefreshDatabase;

    private Unit $sd;

    private Unit $sma;

    private Kategori $fasilitas;

    protected function setUp(): void
    {
        parent::setUp();

        // Senin, 16 November 2026, 10.00 WITA.
        $this->travelTo(CarbonImmutable::parse('2026-11-16 02:00:00'));
        $this->sd = Unit::factory()->create(['nama' => 'SD YPVDP']);
        $this->sma = Unit::factory()->create(['nama' => 'SMA YPVDP']);
        $this->fasilitas = Kategori::factory()->create(['nama' => 'Fasilitas']);
    }

    public function test_each_role_exports_only_its_own_rows(): void
    {
        $pic = $this->pengguna(Peran::PicUnit, $this->sd);
        $sdDidisposisi = $this->pengaduan($this->sd, ['judul' => 'Atap SD bocor']);
        Disposisi::factory()->for($sdDidisposisi)->create(['unit_id' => $this->sd->id, 'pic_user_id' => $pic->id]);
        $this->pengaduan($this->sd, ['judul' => 'SD belum didisposisikan']);
        $this->pengaduan($this->sma, ['judul' => 'Kantin SMA kotor']);

        $adminSd = $this->pengguna(Peran::AdminPengaduan, $this->sd);
        $isi = $this->eksporSemua($adminSd, 'pengaduan');
        $this->assertCount(2, $isi['baris']);
        $this->assertStringNotContainsString('Kantin SMA kotor', $isi['teks']);

        $isi = $this->eksporSemua($pic, 'pengaduan-unit');
        $this->assertSame([$sdDidisposisi->kode_lacak], array_column($isi['baris'], 0));

        $ketua = $this->pengguna(Peran::KetuaTimWbs);
        $terbuka = $this->wbs(KedudukanTerlapor::GuruPegawai);
        $this->wbs(KedudukanTerlapor::Pengawas);
        $isi = $this->eksporSemua($ketua, 'wbs');
        $this->assertSame([$terbuka->kode_lacak], array_column($isi['baris'], 0));

        $dewas = $this->pengguna(Peran::DewanPengawas);
        $hasil = $this->wbs(KedudukanTerlapor::GuruPegawai, StatusLaporan::Selesai, ['kesimpulan' => KesimpulanWbs::Terbukti, 'rekomendasi' => 'Teguran tertulis.']);
        $idHasil = AksesWbs::idHasilUntuk($dewas);
        $this->assertContains($hasil->id, $idHasil);
        $isi = $this->eksporSemua($dewas, 'hasil-wbs');
        $this->assertSame(array_map(fn (int $id): string => "#{$id}", $idHasil), array_column($isi['baris'], 0));

        // Peran tidak bisa mengekspor tabel milik peran lain.
        foreach ([[$pic, 'pengaduan'], [$adminSd, 'pengaduan-unit'], [$adminSd, 'wbs'], [$ketua, 'hasil-wbs']] as [$user, $tabel]) {
            $this->assertFalse($user->can('eksporTabel', [Laporan::class, $tabel]), "{$user->peran->value} {$tabel}");
        }
    }

    public function test_the_export_button_follows_the_table_filter_or_takes_all_my_data(): void
    {
        $admin = $this->pengguna(Peran::AdminPengaduan);
        $this->pengaduan($this->sd);
        $this->pengaduan($this->sma);
        $this->pengaduan($this->sma);
        $this->actingAs($admin);

        Livewire::test(ListPengaduan::class)
            ->filterTable('unit_id', $this->sma->id)
            ->callAction('eksporExcel', data: ['cakupan' => 'filter'])
            ->assertFileDownloaded()
            ->callAction('eksporExcel', data: ['cakupan' => 'semua'])
            ->assertFileDownloaded();

        $objek = LogAudit::query()->where('aksi', AksiAudit::MengeksporTabel->value)->orderBy('id')->pluck('objek')->all();
        $this->assertSame(['ekspor:pengaduan:2 baris:Unit: SMA YPVDP', 'ekspor:pengaduan:3 baris:Semua data'], $objek);

        $this->actingAs($this->pengguna(Peran::PicUnit, $this->sd));
        Livewire::test(ListPengaduanUnit::class)->assertActionVisible('eksporExcel');

        $this->wbs(KedudukanTerlapor::GuruPegawai, StatusLaporan::Diterima);
        $this->wbs(KedudukanTerlapor::GuruPegawai, StatusLaporan::Ditelaah);
        $this->actingAs($this->pengguna(Peran::KetuaTimWbs));
        Livewire::test(ListLaporanWbs::class)
            ->filterTable('status', StatusLaporan::Ditelaah->value)
            ->callAction('eksporExcel', data: ['cakupan' => 'filter'])
            ->assertFileDownloaded();
        $this->assertSame('ekspor:wbs:1 baris:Status: Ditelaah', LogAudit::query()->latest('id')->value('objek'));

        $this->actingAs($this->pengguna(Peran::DewanPengawas));
        Livewire::test(ListHasilWbs::class)->callAction('eksporExcel', data: ['cakupan' => 'semua'])->assertFileDownloaded();
    }

    public function test_exporting_everything_writes_every_row_past_pagination(): void
    {
        Laporan::factory()->count(1050)->for($this->sd)->for($this->fasilitas)->create();
        $admin = $this->pengguna(Peran::AdminPengaduan);

        $isi = $this->eksporSemua($admin, 'pengaduan');

        $this->assertCount(1050, $isi['baris']);
        $this->assertSame(1050, count(array_unique(array_column($isi['baris'], 0))));
        $this->assertStringContainsString(':1050 baris:', LogAudit::query()->latest('id')->value('objek'));
    }

    public function test_complaint_columns_count_working_days_without_the_pause_and_show_identity_only_to_the_admin(): void
    {
        $pic = $this->pengguna(Peran::PicUnit, $this->sd);
        // Masuk Senin 16 Nov, dijeda Selasa 17 sampai Kamis 19 (2 hari kerja), selesai Senin 23 Nov: 5 - 2 = 3 hari kerja.
        $laporan = $this->pengaduan($this->sd, ['status' => StatusLaporan::Selesai, 'batas_waktu' => '2026-12-04 15:59:59', 'penilaian' => 4]);
        IdentitasPelapor::factory()->for($laporan)->create(['nama' => 'Sari Pelapor']);
        Disposisi::factory()->for($laporan)->create(['unit_id' => $this->sd->id, 'pic_user_id' => $pic->id]);
        $this->riwayat($laporan, StatusLaporan::Diproses, StatusLaporan::MenungguInfoPelapor, '2026-11-17 02:00:00');
        $this->riwayat($laporan, StatusLaporan::MenungguInfoPelapor, StatusLaporan::Diproses, '2026-11-19 02:00:00');
        $this->riwayat($laporan, StatusLaporan::Diproses, StatusLaporan::Selesai, '2026-11-23 02:00:00');

        $admin = $this->eksporSemua($this->pengguna(Peran::AdminPengaduan), 'pengaduan');
        $kolom = array_combine($admin['judul'], $admin['baris'][0]);

        $this->assertSame('3', $kolom['Lama penanganan (hari kerja, tanpa masa jeda)']);
        $this->assertSame('Tepat waktu', $kolom['Ketepatan waktu']);
        $this->assertSame($pic->name, $kolom['PIC']);
        $this->assertSame('4', $kolom['Nilai kepuasan']);
        $this->assertSame('2026-11-23 10:00', $kolom['Tanggal selesai']);
        $this->assertSame('Sari Pelapor', $kolom['Nama pelapor']);

        $unit = $this->eksporSemua($pic, 'pengaduan-unit');
        $this->assertNotContains('Nama pelapor', $unit['judul']);
        $this->assertStringNotContainsString('Sari Pelapor', $unit['teks']);
    }

    public function test_wbs_columns_never_hold_forbidden_data(): void
    {
        $ketua = $this->pengguna(Peran::KetuaTimWbs);
        $laporan = $this->wbs(KedudukanTerlapor::LainLain, StatusLaporan::Diinvestigasi, [
            'judul' => 'Dana BOS dipakai pribadi',
            'kronologi' => 'Kronologi rahasia kejadian.',
            'lokasi' => 'Ruang bendahara',
            'saksi' => 'Saksi Rahasia',
        ]);
        $laporan->terlapor()->create(['nama' => 'Budi Bendahara', 'jabatan' => 'Bendahara', 'kedudukan_lain' => 'Petugas kantin']);
        IdentitasPelapor::factory()->for($laporan)->create(['nama' => 'Pelapor Rahasia']);
        $laporan->tautanBukti()->create(['url' => 'https://drive.google.com/file/d/rahasia/view']);
        Pesan::factory()->for($laporan)->create(['isi' => 'Catatan internal rahasia', 'internal' => true]);
        $this->riwayat($laporan, StatusLaporan::Ditelaah, StatusLaporan::Diinvestigasi, '2026-11-16 03:00:00');

        $isi = $this->eksporSemua($ketua, 'wbs');

        $this->assertSame(['Kode lacak', 'Jenis pelanggaran', 'Tempat kejadian', 'Kedudukan terlapor', 'Status', 'Tanggal masuk', 'Tenggat', 'Hasil telaah', 'Tanggal selesai'], $isi['judul']);
        $this->assertSame('Layak investigasi', $isi['baris'][0][7]);
        foreach (['Dana BOS', 'Kronologi rahasia', 'Ruang bendahara', 'Saksi Rahasia', 'Budi Bendahara', 'Petugas kantin', 'Pelapor Rahasia', 'drive.google.com', 'Catatan internal'] as $rahasia) {
            $this->assertStringNotContainsString($rahasia, $isi['teks'].$isi['metadata']);
        }
    }

    public function test_super_admin_cannot_export_wbs_and_gets_403(): void
    {
        $super = $this->pengguna(Peran::SuperAdmin);
        $this->wbs(KedudukanTerlapor::GuruPegawai);

        $this->actingAs($super)->get(LaporanWbsResource::getUrl())->assertForbidden();
        $this->actingAs($super)->get('/panel/hasil-wbs')->assertForbidden();

        foreach (['wbs', 'hasil-wbs'] as $tabel) {
            $this->assertFalse($super->can('eksporTabel', [Laporan::class, $tabel]));

            try {
                app(EksporTabel::class)->ekspor($super, $tabel, null, 'Semua data');
                $this->fail('Super Admin tidak boleh mengekspor WBS.');
            } catch (AuthorizationException) {
                $this->assertDatabaseMissing('log_audit', ['aksi' => AksiAudit::MengeksporTabel->value]);
            }
        }
    }

    public function test_file_metadata_and_audit_log_are_filled(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-16 06:07:00'));
        $admin = $this->pengguna(Peran::AdminPengaduan);
        $admin->forceFill(['name' => 'Rina Admin'])->save();
        $this->pengaduan($this->sd);

        $hasil = app(EksporTabel::class)->ekspor($admin, 'pengaduan', null, 'Semua data');
        $metadata = $this->metadata($hasil['path']);
        @unlink($hasil['path']);
        $log = $hasil['log'];

        $this->assertSame('sigap-pengaduan-20261116-1407.xlsx', $hasil['nama']);
        $this->assertSame(['user_id' => $admin->id, 'aksi' => AksiAudit::MengeksporTabel->value, 'objek' => 'ekspor:pengaduan:1 baris:Semua data'], $log->only(['user_id', 'aksi', 'objek']));
        $this->assertStringContainsString('<dc:creator>Rina Admin</dc:creator>', $metadata);
        $this->assertStringContainsString('<cp:lastModifiedBy>Rina Admin</cp:lastModifiedBy>', $metadata);
        $this->assertStringContainsString('<dc:title>Kotak Masuk Pengaduan</dc:title>', $metadata);
        // OpenSpout mengisi created dari jam sistem saat berkas ditulis, bukan dari jam uji Laravel.
        $this->assertMatchesRegularExpression('/<dcterms:created xsi:type="dcterms:W3CDTF">'.gmdate('Y-m-d').'T/', $metadata);
        $this->assertStringContainsString("Filter: Semua data. Jumlah baris: 1. Diekspor: 16 November 2026, 14.07 WITA. ID log audit: {$log->id}.", $metadata);
        $this->assertMatchesRegularExpression('/name="ID log audit"[^>]*><vt:lpwstr>'.$log->id.'</', $metadata);
        $this->assertStringNotContainsString('Rina', $hasil['nama']);
    }

    public function test_report_page_hides_wbs_numbers_below_three_on_screen_and_in_the_pdf(): void
    {
        $jenis = Kategori::factory()->wbs()->create(['nama' => 'Penyalahgunaan dana']);
        $lain = Kategori::factory()->wbs()->create(['nama' => 'Benturan kepentingan']);
        $this->wbs(KedudukanTerlapor::GuruPegawai, StatusLaporan::Diterima, ['kategori_id' => $jenis->id]);
        $this->wbs(KedudukanTerlapor::GuruPegawai, StatusLaporan::Diterima, ['kategori_id' => $jenis->id]);
        foreach (range(1, 4) as $urutan) {
            $this->wbs(KedudukanTerlapor::GuruPegawai, StatusLaporan::Diterima, ['kategori_id' => $lain->id]);
        }

        $user = $this->pengguna(Peran::KetuaUmum);
        $filter = ['periode' => 'tahun', 'tahun' => '2026'];
        $wbs = app(IndikatorLaporan::class)->hitung($user, EksporRekap::periksaFilter($filter))['wbs'];
        $perJenis = collect($wbs['per_jenis'])->pluck('nilai', 'label');
        $this->assertNull($perJenis['Penyalahgunaan dana']);
        $this->assertSame(4, $perJenis['Benturan kepentingan']);
        $this->assertNull($wbs['layak']);

        $this->actingAs($user);
        Livewire::test(RekapEkspor::class)
            ->fillForm($filter)
            ->assertSeeHtml('Penyalahgunaan dana</td>')
            ->assertSeeHtml('&lt; 3</td>')
            ->assertDontSeeHtml('>2</td>')
            ->assertDontSeeHtml('>6</td>')
            ->callAction('unduhPdf')
            ->assertFileDownloaded();

        $pdf = app(EksporRekap::class)->pdf($user, $filter);
        $teks = $this->teksPdf($pdf);
        $this->assertStringContainsString('< 3', $teks);
        $this->assertStringContainsString('Benturan kepentingan', $teks);
        $this->assertStringContainsString('SIGAP Vidatra', $teks);
        $this->assertStringContainsString($user->name, $teks);
        $this->assertStringContainsString('Halaman 1 dari', $teks);
        $this->assertDatabaseHas('log_audit', ['user_id' => $user->id, 'aksi' => AksiAudit::MengeksporRekap->value, 'objek' => 'rekap:pdf:2026-01-01..2026-12-31:unit=semua:kategori=semua:wbs=2026']);
        $this->assertSame(2, LogAudit::query()->where('aksi', AksiAudit::MengeksporRekap->value)->count());
    }

    public function test_pic_sees_only_their_unit_on_the_report_page(): void
    {
        $sdLain = Kategori::factory()->create(['nama' => 'Kebersihan SD']);
        $smaLain = Kategori::factory()->create(['nama' => 'Keamanan SMA']);
        $pic = $this->pengguna(Peran::PicUnit, $this->sd);
        $sd = $this->pengaduan($this->sd, ['kategori_id' => $sdLain->id]);
        Disposisi::factory()->for($sd)->create(['unit_id' => $this->sd->id, 'pic_user_id' => $pic->id]);
        $sma = $this->pengaduan($this->sma, ['kategori_id' => $smaLain->id]);
        Disposisi::factory()->for($sma)->create(['unit_id' => $this->sma->id]);

        $this->actingAs($pic)->get('/panel/laporan')->assertOk();

        Livewire::test(RekapEkspor::class)
            ->fillForm(['unit_id' => (string) $this->sma->id])
            ->assertDontSee('Keamanan SMA')
            ->assertDontSee('SMA YPVDP');

        Livewire::test(RekapEkspor::class)
            ->assertSee('Kebersihan SD')
            ->assertDontSee('Keamanan SMA')
            ->assertDontSee('WBS per jenis');
    }

    /**
     * @return array<string, array{Peran, bool}>
     */
    public static function peranKinerjaPic(): array
    {
        return [
            'ketua tim wbs' => [Peran::KetuaTimWbs, true],
            'ketua umum' => [Peran::KetuaUmum, true],
            'dewan pengawas' => [Peran::DewanPengawas, true],
            'admin pengaduan' => [Peran::AdminPengaduan, false],
            'pic unit' => [Peran::PicUnit, false],
            'anggota tim wbs' => [Peran::AnggotaTimWbs, false],
            'pengurus harian' => [Peran::PengurusHarian, false],
            'ketua pembina' => [Peran::KetuaPembina, false],
            'pembina' => [Peran::Pembina, false],
            'kepala sekolah' => [Peran::KepalaSekolah, false],
            'komite etik' => [Peran::KomiteEtik, false],
            'super admin' => [Peran::SuperAdmin, false],
        ];
    }

    #[DataProvider('peranKinerjaPic')]
    public function test_pic_performance_dashboard_is_only_for_three_roles(Peran $peran, bool $boleh): void
    {
        $user = $this->pengguna($peran, $peran->wajibUnit() ? $this->sd : null);

        $this->actingAs($user)->get('/panel/laporan/kinerja-pic')->assertStatus($boleh ? 200 : 403);

        if (! $boleh) {
            $this->expectException(AuthorizationException::class);
            app(IndikatorLaporan::class)->kinerjaPic($user, ['dari' => '2026-01-01', 'sampai' => '2026-12-31']);
        }
    }

    public function test_pic_performance_counts_handled_on_time_and_satisfaction(): void
    {
        $pic = $this->pengguna(Peran::PicUnit, $this->sd);
        $tepat = $this->pengaduan($this->sd, ['status' => StatusLaporan::Selesai, 'batas_waktu' => '2026-12-04 15:59:59', 'penilaian' => 5]);
        $this->riwayat($tepat, StatusLaporan::Diproses, StatusLaporan::Selesai, '2026-11-18 02:00:00');
        $terlambat = $this->pengaduan($this->sd, ['status' => StatusLaporan::Selesai, 'batas_waktu' => '2026-11-17 15:59:59', 'penilaian' => 3]);
        $this->riwayat($terlambat, StatusLaporan::Diproses, StatusLaporan::Selesai, '2026-11-20 02:00:00');
        foreach ([$tepat, $terlambat] as $laporan) {
            Disposisi::factory()->for($laporan)->create(['unit_id' => $this->sd->id, 'pic_user_id' => $pic->id]);
        }

        $baris = app(IndikatorLaporan::class)->kinerjaPic($this->pengguna(Peran::DewanPengawas), ['dari' => '2026-11-01', 'sampai' => '2026-11-30']);

        $this->assertSame([[
            'pic' => $pic->name, 'unit' => 'SD YPVDP', 'ditangani' => 2, 'tepat_persen' => 50,
            'rata_rata_hari' => 3.0, 'kepuasan' => 4.0, 'jumlah_nilai' => 2,
        ]], $baris);

        $this->actingAs($this->pengguna(Peran::KetuaUmum));
        Livewire::test(KinerjaPic::class)->fillForm(['periode' => 'bulan', 'tahun' => '2026', 'bulan' => '11'])->assertSee($pic->name)->assertSee('50%');
    }

    public function test_panel_guide_explains_reading_export_metadata(): void
    {
        $this->actingAs($this->pengguna(Peran::PicUnit, $this->sd))
            ->get('/panel/panduan')
            ->assertOk()
            ->assertSee('Membaca metadata berkas ekspor')
            ->assertSee('File &gt; Info', false)
            ->assertSee('File &gt; Properti', false)
            ->assertSee('Google Sheets')
            ->assertSee('Mencocokkan ID log audit');
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function pengaduan(Unit $unit, array $atribut = []): Laporan
    {
        return Laporan::factory()->for($unit)->for($this->fasilitas)->create(['status' => StatusLaporan::Diproses, ...$atribut]);
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function wbs(KedudukanTerlapor $kedudukan, StatusLaporan $status = StatusLaporan::Diterima, array $atribut = []): Laporan
    {
        return Laporan::factory()->wbs()->for($this->sd)->create(['kedudukan_terlapor' => $kedudukan, 'status' => $status, ...$atribut]);
    }

    private function riwayat(Laporan $laporan, StatusLaporan $lama, StatusLaporan $baru, string $waktu): void
    {
        $laporan->riwayatStatus()->create(['status_lama' => $lama, 'status_baru' => $baru, 'tampil_ke_pelapor' => false])
            ->forceFill(['waktu' => $waktu])
            ->save();
    }

    private function pengguna(Peran $peran, ?Unit $unit = null): User
    {
        return User::factory()->peran($peran)->denganMfa()->create(['unit_id' => $unit?->id]);
    }

    /**
     * @return array{judul: list<string>, baris: list<list<string>>, teks: string, metadata: string}
     */
    private function eksporSemua(User $user, string $tabel): array
    {
        $hasil = app(EksporTabel::class)->ekspor($user, $tabel, null, 'Semua data');
        $metadata = $this->metadata($hasil['path']);
        $reader = new Reader;
        $reader->open($hasil['path']);
        $baris = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $baris[] = array_map(fn (mixed $nilai): string => $nilai instanceof DateTimeInterface ? $nilai->format('Y-m-d H:i') : (string) $nilai, $row->toArray());
            }
        }

        $reader->close();
        @unlink($hasil['path']);
        $judul = array_shift($baris);

        return ['judul' => $judul, 'baris' => $baris, 'teks' => json_encode($baris, JSON_UNESCAPED_UNICODE), 'metadata' => $metadata];
    }

    private function metadata(string $path): string
    {
        $zip = new ZipArchive;
        $zip->open($path);
        $isi = $zip->getFromName('docProps/core.xml').$zip->getFromName('docProps/custom.xml');
        $zip->close();

        return $isi;
    }
}
