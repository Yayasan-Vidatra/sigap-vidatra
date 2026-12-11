<?php

namespace Tests\Feature;

use App\Console\Commands\KirimPengingatTenggatBesok;
use App\Enums\AksiAudit;
use App\Enums\JenisLaporan;
use App\Enums\PengirimPesan;
use App\Enums\Peran;
use App\Enums\StatusLaporan;
use App\Enums\TahapWbs;
use App\Exceptions\AksiPengaduanTidakSah;
use App\Filament\Pages\TenggatWbs;
use App\Filament\Resources\Kategori\Pages\ManageKategori;
use App\Filament\Resources\Pengaduan\Pages\ListPengaduan;
use App\Filament\Resources\Pengaduan\Pages\ViewPengaduan;
use App\Filament\Resources\TemplatBalasan\Pages\ManageTemplatBalasan;
use App\Mail\PengingatTenggatBesok;
use App\Models\Disposisi;
use App\Models\Kategori;
use App\Models\Label;
use App\Models\Laporan;
use App\Models\Pengaturan;
use App\Models\RiwayatPengaturan;
use App\Models\TemplatBalasan;
use App\Models\TerlaporWbs;
use App\Models\Unit;
use App\Models\User;
use App\Services\Pengaduan\PengelolaLabel;
use App\Services\Pengaduan\PenggabungPengaduan;
use App\Services\Pengaduan\PesanLaporan;
use App\Services\Pengaturan\PengelolaKategori;
use App\Services\Pengaturan\PengelolaTemplatBalasan;
use App\Services\Pengaturan\PengelolaTenggatWbs;
use App\Services\WaktuLokal;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Revisi 20-11 Tahap B (log deviasi: "Bagian 2, Bagian 6, F-11, US-11" dan "H-09–H-14, H-19, F-07"): kategori dan SLA,
 * tenggat WBS, status Menunggu info pelapor, templat balasan, gabung pengaduan ganda, label, pengingat H-1, dan kontak
 * bantuan formulir.
 */
class RevisiPengaturanAlatPetugasTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, Peran, int}>
     */
    public static function aksesHalamanPengaturan(): array
    {
        return [
            'kategori: Super Admin' => ['pengaturan/kategori', Peran::SuperAdmin, 200],
            'kategori: Admin Pengaduan' => ['pengaturan/kategori', Peran::AdminPengaduan, 403],
            'kategori: Ketua Tim WBS' => ['pengaturan/kategori', Peran::KetuaTimWbs, 403],
            'tenggat WBS: Super Admin' => ['pengaturan/tenggat-wbs', Peran::SuperAdmin, 200],
            'tenggat WBS: Ketua Tim WBS' => ['pengaturan/tenggat-wbs', Peran::KetuaTimWbs, 200],
            'tenggat WBS: Anggota Tim WBS' => ['pengaturan/tenggat-wbs', Peran::AnggotaTimWbs, 403],
            'tenggat WBS: Admin Pengaduan' => ['pengaturan/tenggat-wbs', Peran::AdminPengaduan, 403],
            'templat: Admin Pengaduan' => ['pengaturan/templat-balasan', Peran::AdminPengaduan, 200],
            'templat: Ketua Tim WBS' => ['pengaturan/templat-balasan', Peran::KetuaTimWbs, 200],
            'templat: Super Admin' => ['pengaturan/templat-balasan', Peran::SuperAdmin, 403],
            'templat: PIC Unit' => ['pengaturan/templat-balasan', Peran::PicUnit, 403],
            'label: Admin Pengaduan' => ['pengaturan/label', Peran::AdminPengaduan, 200],
            'label: PIC Unit' => ['pengaturan/label', Peran::PicUnit, 403],
            'label: Super Admin' => ['pengaturan/label', Peran::SuperAdmin, 403],
        ];
    }

    #[DataProvider('aksesHalamanPengaturan')]
    public function test_each_new_settings_page_opens_only_for_its_roles(string $alamat, Peran $peran, int $status): void
    {
        $user = User::factory()->peran($peran)->denganMfa()
            ->state($peran === Peran::PicUnit ? ['unit_id' => Unit::factory()] : [])
            ->create();

        $this->actingAs($user)->get("/panel/{$alamat}")->assertStatus($status);
    }

    public function test_a_used_category_cannot_be_deleted_only_deactivated_and_stays_on_old_reports(): void
    {
        $superAdmin = User::factory()->peran(Peran::SuperAdmin)->create();
        $dipakai = Kategori::factory()->create(['nama' => 'Fasilitas']);
        $laporan = Laporan::factory()->create(['kategori_id' => $dipakai->id]);
        $belumDipakai = Kategori::factory()->create();
        $pengelola = app(PengelolaKategori::class);

        try {
            $pengelola->hapus($superAdmin, $dipakai);
            $this->fail('Kategori yang sudah dipakai laporan tidak boleh terhapus.');
        } catch (ValidationException $e) {
            $this->assertSame('Kategori ini sudah dipakai laporan. Nonaktifkan saja agar tidak tampil di formulir.', $e->errors()['kategori'][0]);
        }

        $pengelola->simpan($superAdmin, $dipakai, ['nama' => 'Fasilitas', 'sla_tanggapan_hari' => 2, 'sla_hari' => 14, 'aktif' => false]);
        $pengelola->hapus($superAdmin, $belumDipakai);

        $this->assertModelExists($dipakai);
        $this->assertModelMissing($belumDipakai);
        $this->assertSame('Fasilitas', $laporan->fresh()->kategori->nama);
        $this->assertFalse($superAdmin->can('delete', $dipakai->fresh()));
        $this->get('/pengaduan')->assertInertia(fn (Assert $page) => $page->where('kategori', []));
    }

    public function test_only_super_admin_manages_categories(): void
    {
        $this->expectException(AuthorizationException::class);

        app(PengelolaKategori::class)->simpan(User::factory()->peran(Peran::AdminPengaduan)->create(), null, [
            'jenis' => JenisLaporan::Pengaduan->value, 'nama' => 'Baru', 'sla_tanggapan_hari' => 2, 'sla_hari' => 14,
        ]);
    }

    public function test_sla_change_does_not_shift_old_reports_and_is_recorded_in_settings_history(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 09:00', 'Asia/Makassar'));
        $superAdmin = User::factory()->peran(Peran::SuperAdmin)->create();
        $kategori = Kategori::factory()->create(['sla_tanggapan_hari' => 2, 'sla_hari' => 14]);
        $lama = Laporan::factory()->create(['kategori_id' => $kategori->id, 'batas_waktu' => $kategori->batasSelesai(now())]);
        $batasLama = $lama->batas_waktu->toIso8601String();

        app(PengelolaKategori::class)->simpan($superAdmin, $kategori, ['nama' => $kategori->nama, 'sla_tanggapan_hari' => 1, 'sla_hari' => 7]);

        $this->assertSame($batasLama, $lama->fresh()->batas_waktu->toIso8601String());
        $this->assertSame('2026-12-16', WaktuLokal::keLokal($kategori->fresh()->batasSelesai(now()))->toDateString());
        $this->assertDatabaseHas('log_audit', ['user_id' => $superAdmin->id, 'aksi' => AksiAudit::MengubahPengaturan->value, 'objek' => "kategori:{$kategori->id}"]);
        $this->assertDatabaseHas('riwayat_pengaturan', ['kolom' => 'sla_hari', 'nilai_lama' => '14', 'nilai_baru' => '7']);
    }

    public function test_wbs_deadline_change_is_limited_to_super_admin_and_ketua_recorded_and_not_applied_to_old_reports(): void
    {
        $ketua = User::factory()->peran(Peran::KetuaTimWbs)->denganMfa()->create();
        $lama = Laporan::factory()->wbs()->create(['tenggat_hari_kerja' => TahapWbs::salinan()]);

        $this->actingAs($ketua);
        Livewire::test(TenggatWbs::class)
            ->assertFormSet(['telaah' => 5, 'investigasi' => 30, 'perpanjangan' => 30])
            ->fillForm(['telaah' => 5, 'investigasi' => 20, 'perpanjangan' => 30])
            ->call('simpan')
            ->assertHasNoFormErrors();

        $this->assertSame(20, TahapWbs::Investigasi->hariKerja());
        $this->assertSame(30, $lama->fresh()->tenggat_hari_kerja['investigasi']);
        $this->assertSame('2026-12-28', TahapWbs::Investigasi->batasDari(CarbonImmutable::parse('2026-11-16 09:00'), $lama->fresh())->toDateString());
        $this->assertDatabaseHas('log_audit', ['user_id' => $ketua->id, 'objek' => 'pengaturan:wbs.tenggat_investigasi_hari_kerja']);
        $this->assertSame(1, RiwayatPengaturan::query()->where('nilai_lama', '30')->where('nilai_baru', '20')->count());

        $this->expectException(AuthorizationException::class);
        app(PengelolaTenggatWbs::class)->simpan(User::factory()->peran(Peran::AnggotaTimWbs)->create(), ['telaah' => 1, 'investigasi' => 1, 'perpanjangan' => 1]);
    }

    public function test_waiting_for_the_reporter_pauses_the_sla_in_working_days(): void
    {
        $admin = User::factory()->peran(Peran::AdminPengaduan)->create();
        $laporan = Laporan::factory()->berstatus(StatusLaporan::Diproses)->create([
            'batas_waktu' => CarbonImmutable::parse('2026-12-16 16:00', 'Asia/Makassar')->utc(),
        ]);
        $pesan = app(PesanLaporan::class);

        // Kamis 10 Des: petugas bertanya dan menunggu jawaban.
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00', 'Asia/Makassar'));
        $pesan->kirimDariPetugas($laporan, $admin, 'Mohon sebutkan kelas anak Anda.', internal: false, tungguJawaban: true);

        $laporan->refresh();
        $this->assertSame(StatusLaporan::MenungguInfoPelapor, $laporan->status);
        $this->assertSame(StatusLaporan::Diproses, $laporan->status_sebelum_jeda);
        $this->assertSame('Menunggu jawaban Anda', $laporan->status->labelUntukPelapor());

        // Selasa 15 Des: pelapor membalas. Jumat, Senin, Selasa = 3 hari kerja terjeda.
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Makassar'));
        $pesan->kirimDariPelapor($laporan, 'Kelas 4B.');

        $laporan->refresh();
        $this->assertSame(StatusLaporan::Diproses, $laporan->status);
        $this->assertNull($laporan->status_sebelum_jeda);
        $this->assertNull($laporan->jeda_sejak);
        $this->assertSame('2026-12-21 16:00', WaktuLokal::keLokal($laporan->batas_waktu)->format('Y-m-d H:i'));
        $this->assertSame(
            [[StatusLaporan::Diproses, StatusLaporan::MenungguInfoPelapor], [StatusLaporan::MenungguInfoPelapor, StatusLaporan::Diproses]],
            $laporan->riwayatStatus()->orderBy('id')->get()->map(fn ($riwayat) => [$riwayat->status_lama, $riwayat->status_baru])->all(),
        );
    }

    public function test_reports_waiting_fourteen_working_days_are_flagged_but_not_closed(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 08:00', 'Asia/Makassar'));
        $admin = User::factory()->peran(Peran::AdminPengaduan)->denganMfa()->create();
        $lama = Laporan::factory()->berstatus(StatusLaporan::MenungguInfoPelapor)->create([
            'status_sebelum_jeda' => StatusLaporan::Diterima, 'jeda_sejak' => CarbonImmutable::parse('2026-11-23 15:00', 'Asia/Makassar')->utc(),
        ]);
        $baru = Laporan::factory()->berstatus(StatusLaporan::MenungguInfoPelapor)->create([
            'status_sebelum_jeda' => StatusLaporan::Diterima, 'jeda_sejak' => CarbonImmutable::parse('2026-11-24 09:00', 'Asia/Makassar')->utc(),
        ]);

        $this->assertTrue(PesanLaporan::jedaTerlaluLama($lama));
        $this->assertFalse(PesanLaporan::jedaTerlaluLama($baru));

        $this->actingAs($admin);
        Livewire::test(ListPengaduan::class)
            ->filterTable('jeda_lama')
            ->assertCanSeeTableRecords([$lama])
            ->assertCanNotSeeTableRecords([$baru]);
        $this->artisan('sigap:tutup-pengaduan-otomatis');
        $this->assertSame(StatusLaporan::MenungguInfoPelapor, $lama->fresh()->status);
    }

    public function test_reply_templates_are_visible_only_for_their_own_channel(): void
    {
        $admin = User::factory()->peran(Peran::AdminPengaduan)->denganMfa()->create();
        $ketua = User::factory()->peran(Peran::KetuaTimWbs)->denganMfa()->create();
        $pengaduan = TemplatBalasan::factory()->create(['judul' => 'Minta foto']);
        $wbs = TemplatBalasan::factory()->wbs()->create(['judul' => 'Laporan diterima']);

        $this->actingAs($admin);
        Livewire::test(ManageTemplatBalasan::class)->assertCanSeeTableRecords([$pengaduan])->assertCanNotSeeTableRecords([$wbs]);
        $this->assertFalse($admin->can('update', $wbs));

        $this->actingAs($ketua);
        Livewire::test(ManageTemplatBalasan::class)->assertCanSeeTableRecords([$wbs])->assertCanNotSeeTableRecords([$pengaduan]);

        $baru = app(PengelolaTemplatBalasan::class)->simpan($ketua, null, ['judul' => 'Butuh bukti', 'isi' => 'Mohon kirim bukti.', 'jenis' => 'pengaduan']);
        $this->assertSame(JenisLaporan::Wbs, $baru->jenis);
        $this->assertSame([$baru->id => 'Butuh bukti', $wbs->id => 'Laporan diterima'], TemplatBalasan::pilihanUntuk(JenisLaporan::Wbs));

        $this->expectException(AuthorizationException::class);
        app(PengelolaTemplatBalasan::class)->hapus($ketua, $pengaduan);
    }

    public function test_merging_closes_duplicates_messages_their_reporters_and_keeps_history(): void
    {
        Mail::fake();
        $admin = User::factory()->peran(Peran::AdminPengaduan)->create();
        $utama = Laporan::factory()->create(['kode_lacak' => 'PGD-2612-0001']);
        $duplikat = Laporan::factory()->berstatus(StatusLaporan::Terverifikasi)->create();

        app(PenggabungPengaduan::class)->gabung($admin, $utama, [$duplikat]);

        $duplikat->refresh();
        $this->assertSame(StatusLaporan::Ditolak, $duplikat->status);
        $this->assertSame('Digabung ke PGD-2612-0001', $duplikat->riwayatStatus()->latest('id')->first()->catatan);
        $pesan = $duplikat->pesan()->sole();
        $this->assertSame(PengirimPesan::Petugas, $pesan->pengirim);
        $this->assertFalse($pesan->internal);
        $this->assertSame(PenggabungPengaduan::PESAN_PELAPOR, $pesan->isi);
        $this->assertStringContainsString($duplikat->kode_lacak, $utama->pesan()->where('internal', true)->sole()->isi);
        $this->assertDatabaseHas('log_audit', ['aksi' => AksiAudit::MenggabungkanPengaduan->value, 'objek' => "laporan:{$utama->id}"]);
        $this->assertDatabaseHas('log_audit', ['aksi' => AksiAudit::MenggabungkanPengaduan->value, 'objek' => "laporan:{$duplikat->id}"]);
    }

    public function test_merging_is_refused_for_wbs_on_the_server(): void
    {
        $admin = User::factory()->peran(Peran::AdminPengaduan)->create();
        $wbs = Laporan::factory()->wbs()->create();

        $this->expectException(AksiPengaduanTidakSah::class);
        $this->expectExceptionMessage('Laporan WBS tidak dapat digabung.');

        app(PenggabungPengaduan::class)->gabung($admin, Laporan::factory()->create(), [$wbs]);
    }

    public function test_labels_filter_the_inbox_but_pic_cannot_change_them(): void
    {
        $unit = Unit::factory()->create();
        $admin = User::factory()->peran(Peran::AdminPengaduan)->denganMfa()->create();
        $pic = User::factory()->peran(Peran::PicUnit)->for($unit)->create();
        $label = Label::factory()->create(['nama' => 'Berulang']);
        $berlabel = Laporan::factory()->for($unit)->berstatus(StatusLaporan::Diproses)->create();
        $lain = Laporan::factory()->create();
        Disposisi::factory()->for($berlabel)->for($unit)->create(['pic_user_id' => $pic->id]);

        app(PengelolaLabel::class)->atur($admin, $berlabel, [$label->id]);

        $this->actingAs($admin);
        Livewire::test(ListPengaduan::class)
            ->filterTable('label', [$label->id])
            ->assertCanSeeTableRecords([$berlabel])
            ->assertCanNotSeeTableRecords([$lain]);
        $this->assertDatabaseHas('log_audit', ['aksi' => AksiAudit::MengubahLabelPengaduan->value, 'objek' => "laporan:{$berlabel->id}"]);
        $this->assertFalse($pic->can('aturLabelPengaduan', $berlabel));

        $this->expectException(AuthorizationException::class);
        app(PengelolaLabel::class)->atur($pic, $berlabel, []);
    }

    public function test_reminder_covers_only_next_working_day_deadlines_and_the_wbs_email_has_no_content(): void
    {
        Mail::fake();
        $unit = Unit::factory()->create();
        $pic = User::factory()->peran(Peran::PicUnit)->for($unit)->create(['email' => 'pic@example.com']);
        $ketua = User::factory()->peran(Peran::KetuaTimWbs)->create(['email' => 'ketua@example.com']);
        $besok = $this->pengaduanDiproses($unit, $pic, '2026-12-11 16:00');
        $lusa = $this->pengaduanDiproses($unit, $pic, '2026-12-14 16:00');
        $wbs = Laporan::factory()->wbs()->berstatus(StatusLaporan::Ditelaah)->create([
            'judul' => 'Dugaan pungutan liar', 'batas_waktu' => CarbonImmutable::parse('2026-12-11 10:00', 'Asia/Makassar')->utc(),
        ]);
        TerlaporWbs::factory()->for($wbs)->create(['nama' => 'Budi Terlapor']);

        $this->jalankanPada('2026-12-10 07:00');

        Mail::assertQueued(PengingatTenggatBesok::class, 2);
        Mail::assertQueued(PengingatTenggatBesok::class, fn (PengingatTenggatBesok $surel): bool => $surel->hasTo('pic@example.com')
            && array_column($surel->butir, 'rujukan') === [$besok->kode_lacak]);
        Mail::assertQueued(PengingatTenggatBesok::class, function (PengingatTenggatBesok $surel) use ($wbs): bool {
            $isi = $surel->render();

            return $surel->hasTo('ketua@example.com')
                && str_contains($isi, "/panel/wbs/{$wbs->id}")
                && ! str_contains($isi, $wbs->kode_lacak)
                && ! str_contains($isi, 'Dugaan pungutan liar')
                && ! str_contains($isi, 'Budi Terlapor')
                && ! str_contains($isi, (string) $wbs->kronologi);
        });
        $this->assertDatabaseMissing('log_audit', ['aksi' => AksiAudit::MengirimPengingatTenggatBesok->value, 'objek' => "laporan:{$lusa->id}"]);

        // Dijalankan ulang di hari yang sama: tidak ada surel ganda. Jumat mengingatkan tenggat Senin.
        $this->jalankanPada('2026-12-10 09:00');
        Mail::assertQueued(PengingatTenggatBesok::class, 2);
        $this->jalankanPada('2026-12-11 07:00');
        Mail::assertQueued(PengingatTenggatBesok::class, fn (PengingatTenggatBesok $surel): bool => array_column($surel->butir, 'rujukan') === [$lusa->kode_lacak]);
        $this->assertContains(StatusLaporan::Ditelaah, KirimPengingatTenggatBesok::STATUS_WBS);
    }

    public function test_help_contact_appears_on_the_forms_as_plain_links_and_wbs_still_sets_no_cookie(): void
    {
        foreach ([Pengaturan::BANTUAN_NAMA => 'Bu Rina', Pengaturan::BANTUAN_WA => '0812-3456-789', Pengaturan::BANTUAN_SUREL => 'bantuan@example.com', Pengaturan::BANTUAN_JAM => 'Senin–Jumat 08.00–15.00 WITA'] as $kunci => $nilai) {
            Pengaturan::factory()->create(['kunci' => $kunci, 'nilai' => $nilai]);
        }
        $kontak = [
            'nama' => 'Bu Rina', 'wa' => '0812-3456-789', 'tautanWa' => 'https://wa.me/628123456789',
            'surel' => 'bantuan@example.com', 'jam' => 'Senin–Jumat 08.00–15.00 WITA',
        ];

        $wbs = $this->get('/wbs');

        $wbs->assertOk()->assertInertia(fn (Assert $page) => $page->component('Wbs/Jaminan')->where('kontakBantuan', $kontak));
        $this->assertSame([], $wbs->headers->getCookies());
        $this->get('/pengaduan')->assertInertia(fn (Assert $page) => $page->where('kontakBantuan', $kontak));
    }

    public function test_panel_actions_use_templates_pause_the_sla_label_and_merge(): void
    {
        Mail::fake();
        $admin = User::factory()->peran(Peran::AdminPengaduan)->denganMfa()->create();
        $laporan = Laporan::factory()->berstatus(StatusLaporan::Terverifikasi)->create();
        $duplikat = Laporan::factory()->create();
        $templat = TemplatBalasan::factory()->create(['judul' => 'Minta foto', 'isi' => 'Mohon kirim foto lokasi.']);
        $label = Label::factory()->create();

        $this->actingAs($admin);
        Livewire::test(ViewPengaduan::class, ['record' => $laporan->id])
            ->mountAction('kirimPesan')
            ->fillForm(['templat' => $templat->id])
            ->assertSchemaStateSet(['isi' => 'Mohon kirim foto lokasi.'])
            ->fillForm(['isi' => 'Mohon kirim foto lokasi, terutama atap.', 'tunggu_jawaban' => true])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Pesan terkirim. Pengaduan menunggu info pelapor.')
            ->callAction('aturLabel', data: ['label' => [$label->id]])
            ->assertNotified('Label tersimpan.')
            ->callAction('gabung', data: ['duplikat' => [$duplikat->id]])
            ->assertNotified('Pengaduan ganda sudah digabung.');

        $this->assertSame(StatusLaporan::MenungguInfoPelapor, $laporan->fresh()->status);
        $this->assertSame('Mohon kirim foto lokasi, terutama atap.', $laporan->pesan()->where('internal', false)->sole()->isi);
        $this->assertTrue($laporan->label()->whereKey($label->id)->exists());
        $this->assertSame(StatusLaporan::Ditolak, $duplikat->fresh()->status);
    }

    public function test_super_admin_adds_a_category_from_the_settings_page(): void
    {
        $this->actingAs(User::factory()->peran(Peran::SuperAdmin)->denganMfa()->create());

        Livewire::test(ManageKategori::class)
            ->callAction('create', data: ['jenis' => 'pengaduan', 'nama' => 'Transportasi', 'sla_tanggapan_hari' => 1, 'sla_hari' => 5, 'urutan' => 3, 'aktif' => true])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('kategori', ['jenis' => 'pengaduan', 'nama' => 'Transportasi', 'sla_hari' => 5, 'urutan' => 3, 'aktif' => true]);
        $this->assertDatabaseHas('riwayat_pengaturan', ['kolom' => 'nama', 'nilai_lama' => null, 'nilai_baru' => 'Transportasi']);
    }

    private function pengaduanDiproses(Unit $unit, User $pic, string $batasWita): Laporan
    {
        $laporan = Laporan::factory()->for($unit)->berstatus(StatusLaporan::Diproses)->create([
            'batas_waktu' => CarbonImmutable::parse($batasWita, 'Asia/Makassar')->utc(),
        ]);
        Disposisi::factory()->for($laporan)->for($unit)->create(['pic_user_id' => $pic->id]);

        return $laporan;
    }

    private function jalankanPada(string $waktuWita): void
    {
        $this->travelTo(CarbonImmutable::parse($waktuWita, 'Asia/Makassar')->utc());
        $this->artisan('sigap:pengingat-tenggat-besok')->assertSuccessful();
    }
}
