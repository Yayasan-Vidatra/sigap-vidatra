<?php

namespace Tests\Feature\Filament\Resources\Users;

use App\Enums\AksiAudit;
use App\Enums\JenisAkun;
use App\Enums\Peran;
use App\Exceptions\PelanggaranIntegritasData;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Mail\PemberitahuanWajib2fa;
use App\Models\LogAudit;
use App\Models\RiwayatPengaturan;
use App\Models\Unit;
use App\Models\User;
use App\Services\Pengaturan\PengelolaDataJabatan;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ManageUsersTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->peran(Peran::SuperAdmin)->denganMfa()->create();
    }

    public function test_super_admin_sees_office_holders_but_not_wbs_team_result_recipients_or_super_admins(): void
    {
        $kelolaan = collect(Peran::kelolaanPengaturan())->map(fn (Peran $peran): User => User::factory()->peran($peran)->create());
        $nonaktif = User::factory()->create(['peran' => null]);
        $tertutup = collect([Peran::KetuaTimWbs, Peran::AnggotaTimWbs, Peran::DewanPengawas, Peran::KetuaPembina, Peran::Pembina, Peran::KetuaUmum, Peran::PengurusHarian, Peran::SuperAdmin])
            ->map(fn (Peran $peran): User => User::factory()->peran($peran)->create());

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->assertCanSeeTableRecords([...$kelolaan, $nonaktif])
            ->assertCanNotSeeTableRecords([...$tertutup, $this->superAdmin]);
    }

    public function test_super_admin_replaces_a_head_of_school_and_the_audit_keeps_old_and_new_values_without_the_password(): void
    {
        $unit = Unit::factory()->create(['nama' => 'SMP YPVDP']);

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->callAction('create', data: [
                'name' => 'Bu Sari Wulandari',
                'email' => 'sari@contoh.test',
                'peran' => Peran::KepalaSekolah->value,
                'unit_id' => $unit->id,
                'password' => 'KataSandiAwal-2026!',
            ])
            ->assertHasNoFormErrors();

        $kepala = User::query()->where('email', 'sari@contoh.test')->sole();
        $this->assertSame(Peran::KepalaSekolah, $kepala->peran);
        $this->assertSame($unit->id, $kepala->unit_id);
        $this->assertSame(JenisAkun::Lokal, $kepala->jenis_akun);
        $this->assertTrue(Hash::check('KataSandiAwal-2026!', $kepala->password));

        $log = LogAudit::query()->where('aksi', AksiAudit::MengubahPengaturan->value)->where('objek', "users:{$kepala->id}")->sole();
        $riwayat = $log->riwayatPengaturan()->pluck('nilai_baru', 'kolom')->all();
        $this->assertSame('Bu Sari Wulandari', $riwayat['nama']);
        $this->assertSame('sari@contoh.test', $riwayat['surel']);
        $this->assertSame('kepala_sekolah', $riwayat['peran']);
        $this->assertSame('SMP YPVDP', $riwayat['unit']);
        $this->assertSame(RiwayatPengaturan::NILAI_RAHASIA, $riwayat['kata_sandi']);
        $this->assertDatabaseMissing('riwayat_pengaturan', ['nilai_baru' => 'KataSandiAwal-2026!']);
        $this->assertDatabaseMissing('riwayat_pengaturan', ['nilai_baru' => $kepala->password]);
    }

    public function test_super_admin_changes_the_email_of_a_pic_and_the_old_value_is_recorded(): void
    {
        $pic = User::factory()->peran(Peran::PicUnit)->create(['name' => 'Pak Anto', 'email' => 'anto.lama@contoh.test']);

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($pic), data: ['email' => 'anto.baru@contoh.test'])
            ->assertHasNoFormErrors();

        $this->assertSame('anto.baru@contoh.test', $pic->refresh()->email);
        $this->assertDatabaseHas('riwayat_pengaturan', ['kolom' => 'surel', 'nilai_lama' => 'anto.lama@contoh.test', 'nilai_baru' => 'anto.baru@contoh.test']);
        $this->assertDatabaseMissing('riwayat_pengaturan', ['kolom' => 'kata_sandi']);
    }

    public function test_super_admin_deactivates_an_account_by_clearing_its_role(): void
    {
        $komite = User::factory()->peran(Peran::KomiteEtik)->denganMfa()->create();

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($komite), data: ['peran' => null])
            ->assertHasNoFormErrors();

        $this->assertNull($komite->refresh()->peran);
        $this->actingAs($komite)->get('/panel')->assertForbidden();
    }

    public function test_a_wbs_role_cannot_be_granted_through_settings(): void
    {
        $admin = User::factory()->peran(Peran::AdminPengaduan)->create();

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($admin), data: ['peran' => Peran::KetuaTimWbs->value])
            ->assertHasFormErrors(['peran']);

        $this->assertSame(Peran::AdminPengaduan, $admin->refresh()->peran);

        $this->expectException(PelanggaranIntegritasData::class);
        app(PengelolaDataJabatan::class)->simpanPengguna($this->superAdmin, $admin, [
            'name' => $admin->name, 'email' => $admin->email, 'peran' => Peran::KetuaTimWbs,
        ]);
    }

    public function test_a_wbs_team_account_cannot_be_changed_through_settings(): void
    {
        $ketua = User::factory()->peran(Peran::KetuaTimWbs)->create(['email' => 'ketua@contoh.test']);

        $this->assertFalse($this->superAdmin->can('update', $ketua));

        $this->expectException(PelanggaranIntegritasData::class);

        try {
            app(PengelolaDataJabatan::class)->simpanPengguna($this->superAdmin, $ketua, [
                'name' => $ketua->name, 'email' => 'ambil.alih@contoh.test', 'peran' => Peran::AdminPengaduan,
            ]);
        } finally {
            $this->assertSame('ketua@contoh.test', $ketua->refresh()->email);
        }
    }

    public function test_an_sso_account_must_use_the_workspace_domain(): void
    {
        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->callAction('create', data: [
                'name' => 'Admin Baru',
                'email' => 'admin@gmail.test',
                'peran' => Peran::AdminPengaduan->value,
                'jenis_akun' => JenisAkun::Sso->value,
            ])
            ->assertHasFormErrors(['email']);
    }

    public function test_super_admin_unlocks_a_locked_account_and_it_is_audited(): void
    {
        $pic = User::factory()->peran(Peran::PicUnit)->terkunci()->create();

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('bukaKunci')->table($pic));

        $this->assertFalse($pic->refresh()->terkunci());
        $this->assertDatabaseHas('log_audit', [
            'user_id' => $this->superAdmin->id,
            'aksi' => AksiAudit::KunciAkunDibuka->value,
            'objek' => "users:{$pic->id}",
        ]);
    }

    /**
     * @return array<string, array{Peran}>
     */
    public static function peranSelainSuperAdmin(): array
    {
        return collect(Peran::cases())
            ->reject(fn (Peran $peran): bool => $peran === Peran::SuperAdmin)
            ->mapWithKeys(fn (Peran $peran): array => [$peran->value => [$peran]])
            ->all();
    }

    #[DataProvider('peranSelainSuperAdmin')]
    public function test_other_peran_are_forbidden_even_by_direct_url(Peran $peran): void
    {
        $user = User::factory()->peran($peran)->denganMfa()->create();

        $this->actingAs($user)->get('/panel/pengaturan/pengguna')->assertForbidden();
        $this->assertFalse($user->can('create', User::class));
    }

    /**
     * Unit dibuat dengan urutan Pengaturan Unit yang berbeda dari urutan abjad (SMA sebelum SMP di abjad).
     *
     * @return array{ph: Unit, sd: Unit, smp: Unit, sma: Unit, vjm: Unit}
     */
    private function buatUnit(): array
    {
        return [
            'ph' => Unit::factory()->create(['nama' => 'Pelaksana Harian']),
            'sd' => Unit::factory()->create(['nama' => 'SD YPVDP']),
            'smp' => Unit::factory()->create(['nama' => 'SMP YPVDP']),
            'sma' => Unit::factory()->create(['nama' => 'SMA YPVDP']),
            'vjm' => Unit::factory()->create(['nama' => 'PT Vidatra Jaya Makmur', 'khusus_wbs' => true]),
        ];
    }

    public function test_admin_pengaduan_gets_all_units_as_the_top_option_and_it_is_saved_without_a_unit(): void
    {
        $unit = $this->buatUnit();

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->mountAction('create')
            ->fillForm(['peran' => Peran::AdminPengaduan->value])
            ->assertFormFieldExists('unit_id', fn (Select $field): bool => $field->canSelectPlaceholder()
                && $field->getPlaceholder() === 'Semua unit (Pelaksana Harian, SD YPVDP, SMP YPVDP, SMA YPVDP)'
                && array_keys($field->getOptions()) === [$unit['ph']->id, $unit['sd']->id, $unit['smp']->id, $unit['sma']->id])
            ->fillForm(['name' => 'Admin Yayasan', 'email' => 'admin@contoh.test', 'password' => 'KataSandiAwal-2026!'])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertNull(User::query()->where('email', 'admin@contoh.test')->sole()->unit_id);
    }

    public function test_an_old_admin_without_a_unit_shows_all_units_in_the_table_and_form(): void
    {
        $this->buatUnit();
        $admin = User::factory()->peran(Peran::AdminPengaduan)->create(['unit_id' => null]);

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->assertSee('Semua unit')
            ->mountAction(TestAction::make('edit')->table($admin))
            ->assertFormFieldExists('unit_id', fn (Select $field): bool => $field->getState() === null
                && str_starts_with($field->getPlaceholder(), 'Semua unit ('))
            ->assertDontSee('Admin Pengaduan tanpa unit menangani seluruh yayasan.');
    }

    /**
     * @return array<string, array{Peran}>
     */
    public static function peranWajibUnit(): array
    {
        return ['PIC Unit' => [Peran::PicUnit], 'Kepala Sekolah' => [Peran::KepalaSekolah]];
    }

    #[DataProvider('peranWajibUnit')]
    public function test_pic_and_head_of_school_have_no_all_units_option_and_need_a_unit(Peran $peran): void
    {
        $this->buatUnit();

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->mountAction('create')
            ->fillForm([
                'name' => 'Petugas Unit',
                'email' => 'unit@contoh.test',
                'peran' => $peran->value,
                'password' => 'KataSandiAwal-2026!',
            ])
            ->assertFormFieldExists('unit_id', fn (Select $field): bool => $field->getPlaceholder() === 'Pilih unit')
            ->callMountedAction()
            ->assertHasFormErrors(['unit_id' => 'required']);

        $this->assertDatabaseMissing('users', ['email' => 'unit@contoh.test']);
    }

    public function test_a_wbs_only_unit_is_not_offered_and_is_rejected_on_the_server(): void
    {
        $unit = $this->buatUnit();
        $admin = User::factory()->peran(Peran::AdminPengaduan)->create();

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->callAction('create', data: [
                'name' => 'Admin VJM',
                'email' => 'vjm@contoh.test',
                'peran' => Peran::AdminPengaduan->value,
                'unit_id' => $unit['vjm']->id,
                'password' => 'KataSandiAwal-2026!',
            ])
            ->assertHasFormErrors(['unit_id']);

        $this->assertDatabaseMissing('users', ['email' => 'vjm@contoh.test']);

        $this->expectException(InvalidArgumentException::class);

        try {
            app(PengelolaDataJabatan::class)->simpanPengguna($this->superAdmin, $admin, [
                'name' => $admin->name, 'email' => $admin->email, 'peran' => Peran::AdminPengaduan, 'unit_id' => $unit['vjm']->id,
            ]);
        } finally {
            $this->assertNull($admin->refresh()->unit_id);
        }
    }

    public function test_super_admin_turns_off_2fa_for_an_account_which_clears_its_secret_and_is_audited_and_emailed(): void
    {
        Mail::fake();
        $pic = User::factory()->peran(Peran::PicUnit)->denganMfa()->create(['app_authentication_recovery_codes' => ['kode-1']]);

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->mountAction(TestAction::make('edit')->table($pic))
            ->assertActionDataSet(['wajib_2fa' => true])
            ->fillForm(['wajib_2fa' => false])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $pic->refresh();
        $this->assertFalse($pic->wajib_2fa);
        $this->assertNull($pic->app_authentication_secret);
        $this->assertNull($pic->app_authentication_recovery_codes);

        $log = LogAudit::query()->where('aksi', AksiAudit::MengubahWajib2fa->value)->sole();
        $this->assertSame($this->superAdmin->id, $log->user_id);
        $this->assertSame("users:{$pic->id}", $log->objek);
        $this->assertDatabaseHas('riwayat_pengaturan', ['log_audit_id' => $log->id, 'kolom' => 'wajib_2fa', 'nilai_lama' => 'ya', 'nilai_baru' => 'tidak']);
        Mail::assertQueued(PemberitahuanWajib2fa::class, fn (PemberitahuanWajib2fa $surel): bool => $surel->hasTo($pic->email) && ! $surel->wajib);

        $this->actingAs($pic)->get('/panel')->assertOk();
    }

    public function test_turning_2fa_back_on_forces_the_owner_to_set_it_up_again(): void
    {
        Mail::fake();
        $kepala = User::factory()->peran(Peran::KepalaSekolah)->create(['wajib_2fa' => false]);

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($kepala), data: ['wajib_2fa' => true])
            ->assertHasNoFormErrors();

        $this->assertTrue($kepala->refresh()->wajib_2fa);
        $this->assertDatabaseHas('riwayat_pengaturan', ['kolom' => 'wajib_2fa', 'nilai_lama' => 'tidak', 'nilai_baru' => 'ya']);
        Mail::assertQueued(PemberitahuanWajib2fa::class, fn (PemberitahuanWajib2fa $surel): bool => $surel->hasTo($kepala->email) && $surel->wajib);

        $this->actingAs($kepala)->get('/panel')->assertRedirect('/panel/multi-factor-authentication/set-up');
    }

    public function test_a_new_account_requires_2fa_by_default_and_no_2fa_change_is_recorded(): void
    {
        Mail::fake();
        $unit = Unit::factory()->create();

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->mountAction('create')
            ->assertActionDataSet(['wajib_2fa' => true])
            ->fillForm([
                'name' => 'PIC Baru',
                'email' => 'pic.baru@contoh.test',
                'peran' => Peran::PicUnit->value,
                'unit_id' => $unit->id,
                'password' => 'KataSandiAwal-2026!',
            ])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertTrue(User::query()->where('email', 'pic.baru@contoh.test')->sole()->wajib_2fa);
        $this->assertDatabaseMissing('log_audit', ['aksi' => AksiAudit::MengubahWajib2fa->value]);
        Mail::assertNothingQueued();
    }

    public function test_the_2fa_column_and_filter_show_accounts_without_2fa(): void
    {
        $wajib = User::factory()->peran(Peran::KomiteEtik)->create();
        $tidakWajib = User::factory()->peran(Peran::KomiteEtik)->create(['wajib_2fa' => false]);

        $this->actingAs($this->superAdmin);

        Livewire::test(ManageUsers::class)
            ->assertTableColumnFormattedStateSet('wajib_2fa', 'Tidak wajib', $tidakWajib)
            ->assertTableColumnFormattedStateSet('wajib_2fa', 'Wajib', $wajib)
            ->filterTable('wajib_2fa', false)
            ->assertCanSeeTableRecords([$tidakWajib])
            ->assertCanNotSeeTableRecords([$wajib]);
    }

    /**
     * @return array<string, array{Peran}>
     */
    public static function peranDiLuarPanel(): array
    {
        return [
            'Super Admin' => [Peran::SuperAdmin],
            'Ketua Tim WBS' => [Peran::KetuaTimWbs],
            'Dewan Pengawas' => [Peran::DewanPengawas],
        ];
    }

    #[DataProvider('peranDiLuarPanel')]
    public function test_2fa_of_super_admin_and_special_roles_cannot_be_changed_from_the_panel(Peran $peran): void
    {
        Mail::fake();
        $akun = $peran === Peran::SuperAdmin ? $this->superAdmin : User::factory()->peran($peran)->denganMfa()->create();

        $this->expectException(PelanggaranIntegritasData::class);

        try {
            app(PengelolaDataJabatan::class)->simpanPengguna($this->superAdmin, $akun, [
                'name' => $akun->name, 'email' => $akun->email, 'peran' => $akun->peran, 'wajib_2fa' => false,
            ]);
        } finally {
            $this->assertTrue($akun->refresh()->wajib_2fa);
            $this->assertNotNull($akun->app_authentication_secret);
            Mail::assertNothingQueued();
        }
    }
}
