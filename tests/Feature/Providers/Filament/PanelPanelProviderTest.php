<?php

namespace Tests\Feature\Providers\Filament;

use App\Enums\Peran;
use App\Http\Middleware\PastikanMfaBilaWajib;
use App\Models\User;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as PenggunaGoogle;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Syarat persetujuan "login pertama tanpa 2FA": selama 2FA belum terpasang, semua halaman panel selain
 * halaman pemasangan 2FA dialihkan ke sana, termasuk setelah login SSO.
 */
class PanelPanelProviderTest extends TestCase
{
    use RefreshDatabase;

    private const HALAMAN_PASANG_2FA = '/panel/multi-factor-authentication/set-up';

    /**
     * Route yang memerlukan login tetapi harus tetap terbuka tanpa 2FA.
     */
    private const ROUTE_TANPA_2FA = [
        'filament.panel.auth.multi-factor-authentication.set-up-required',
        'filament.panel.auth.logout',
    ];

    public function test_every_signed_in_panel_route_except_2fa_setup_and_logout_requires_2fa(): void
    {
        $routeTerlindung = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_starts_with((string) $route->getName(), 'filament.panel.'))
            ->filter(fn ($route): bool => in_array(Authenticate::class, $route->gatherMiddleware(), true))
            ->reject(fn ($route): bool => in_array($route->getName(), self::ROUTE_TANPA_2FA, true));

        $routeTanpa2fa = $routeTerlindung
            ->reject(fn ($route): bool => in_array(PastikanMfaBilaWajib::class, $route->gatherMiddleware(), true))
            ->map(fn ($route): string => $route->getName())
            ->values()
            ->all();

        $this->assertContains('filament.panel.pages.dashboard', $routeTerlindung->map->getName());
        $this->assertContains('filament.panel.resources.log-audit.index', $routeTerlindung->map->getName());
        $this->assertSame([], $routeTanpa2fa);
    }

    public function test_2fa_check_also_runs_on_livewire_requests_of_open_pages(): void
    {
        $this->assertContains(PastikanMfaBilaWajib::class, Livewire::getPersistentMiddleware());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function halamanPanel(): array
    {
        return [
            'dashboard' => ['/panel'],
            'log audit' => ['/panel/log-audit'],
        ];
    }

    #[DataProvider('halamanPanel')]
    public function test_local_officer_without_2fa_is_redirected_to_2fa_setup(string $halaman): void
    {
        $superAdmin = User::factory()->peran(Peran::SuperAdmin)->create();

        $response = $this->actingAs($superAdmin)->get($halaman);

        $response->assertRedirect(self::HALAMAN_PASANG_2FA);
    }

    #[DataProvider('halamanPanel')]
    public function test_sso_officer_without_2fa_is_redirected_to_2fa_setup_after_google_login(string $halaman): void
    {
        $admin = User::factory()->peran(Peran::AdminPengaduan)->sso()->create();
        Socialite::fake('google', PenggunaGoogle::fake([
            'email' => $admin->email,
            'hd' => 'vidatra.sch.id',
            'email_verified' => true,
        ]));
        $this->get(route('filament.panel.sso.google.callback'));
        $this->assertAuthenticatedAs($admin);

        $response = $this->get($halaman);

        $response->assertRedirect(self::HALAMAN_PASANG_2FA);
    }

    public function test_2fa_setup_page_opens_without_2fa(): void
    {
        $user = User::factory()->peran(Peran::KetuaTimWbs)->create();

        $response = $this->actingAs($user)->get(self::HALAMAN_PASANG_2FA);

        $response->assertOk();
    }

    public function test_dashboard_shows_the_account_card_but_not_the_filament_info_widget(): void
    {
        $user = User::factory()->peran(Peran::AdminPengaduan)->denganMfa()->create(['name' => 'Dewi Admin']);

        $response = $this->actingAs($user)->get('/panel');

        $response->assertOk();
        $response->assertSee('Dewi Admin');
        $response->assertDontSee('filamentphp.com', false);
        $response->assertDontSee('github.com/filamentphp', false);
    }

    public function test_2fa_setup_page_is_in_indonesian(): void
    {
        $user = User::factory()->peran(Peran::KetuaTimWbs)->create();

        $response = $this->actingAs($user)->get(self::HALAMAN_PASANG_2FA);

        $response->assertOk();
        $response->assertSee('Pasang verifikasi dua langkah');
        $response->assertSee('Aplikasi autentikator');
        $response->assertDontSee('Set up two-factor authentication');
        $response->assertDontSee('authenticator');
        // Modal pemasangan dan kode masuk baru tampil setelah tombol ditekan; teksnya ikut diterjemahkan.
        $this->assertSame('Aktifkan aplikasi autentikator', __('filament-panels::auth/multi-factor/app/actions/set-up.modal.heading'));
        $this->assertSame('Masukkan kode 6 digit dari aplikasi autentikator', __('filament-panels::auth/multi-factor/app/provider.login_form.code.label'));
        $this->assertSame('Lanjutkan', __('filament-panels::auth/multi-factor/pages/set-up-required-multi-factor-authentication.actions.continue.label'));
    }

    public function test_officer_without_2fa_can_still_log_out(): void
    {
        $user = User::factory()->peran(Peran::KetuaTimWbs)->create();

        $response = $this->actingAs($user)->post('/panel/logout');

        $response->assertRedirect();
        $this->assertGuest();
    }

    #[DataProvider('halamanPanel')]
    public function test_account_that_does_not_require_2fa_opens_the_panel_without_setting_it_up(string $halaman): void
    {
        $superAdmin = User::factory()->peran(Peran::SuperAdmin)->create(['wajib_2fa' => false]);

        $this->actingAs($superAdmin)->get($halaman)->assertOk();
    }

    public function test_sso_account_that_does_not_require_2fa_signs_in_with_google_alone(): void
    {
        $admin = User::factory()->peran(Peran::AdminPengaduan)->sso()->create(['wajib_2fa' => false]);
        Socialite::fake('google', PenggunaGoogle::fake([
            'email' => $admin->email,
            'hd' => 'vidatra.sch.id',
            'email_verified' => true,
        ]));

        $this->get(route('filament.panel.sso.google.callback'))->assertRedirect('/panel');

        $this->assertAuthenticatedAs($admin);
        $this->get('/panel')->assertOk();
    }
}
