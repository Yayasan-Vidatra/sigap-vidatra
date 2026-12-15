<?php

namespace Tests\Feature\Enums;

use App\Enums\TahapWbs;
use App\Models\Laporan;
use App\Models\Pengaturan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TahapWbsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Tenggat Rancangan r1 Bagian 2, dihitung dari Senin 16 November 2026 pukul 09.00.
     *
     * @return array<string, array{TahapWbs, string}>
     */
    public static function tenggat(): array
    {
        return [
            'telaah 5 hari kerja' => [TahapWbs::Telaah, '2026-11-23 09:00'],
            'investigasi 30 hari kerja' => [TahapWbs::Investigasi, '2026-12-28 09:00'],
            'perpanjangan 30 hari kerja' => [TahapWbs::Perpanjangan, '2026-12-28 09:00'],
        ];
    }

    #[DataProvider('tenggat')]
    public function test_deadline_counts_working_days_from_stage_start(TahapWbs $tahap, string $batas): void
    {
        $mulai = CarbonImmutable::parse('2026-11-16 09:00');

        $this->assertSame($batas, $tahap->batasDari($mulai)->format('Y-m-d H:i'));
    }

    public function test_deadline_follows_the_setting(): void
    {
        Pengaturan::query()->updateOrCreate(['kunci' => TahapWbs::Telaah->kunciPengaturan()], ['nilai' => '3']);

        $batas = TahapWbs::Telaah->batasDari(CarbonImmutable::parse('2026-11-20 09:00'));

        $this->assertSame('2026-11-25 09:00', $batas->format('Y-m-d H:i'));
    }

    public function test_a_report_keeps_the_deadlines_copied_when_it_was_created(): void
    {
        $laporan = new Laporan(['tenggat_hari_kerja' => ['telaah' => 5, 'investigasi' => 30, 'perpanjangan' => 30]]);
        Pengaturan::query()->updateOrCreate(['kunci' => TahapWbs::Investigasi->kunciPengaturan()], ['nilai' => '10']);

        $this->assertSame('2026-12-28 09:00', TahapWbs::Investigasi->batasDari(CarbonImmutable::parse('2026-11-16 09:00'), $laporan)->format('Y-m-d H:i'));
        $this->assertSame('2026-11-30 09:00', TahapWbs::Investigasi->batasDari(CarbonImmutable::parse('2026-11-16 09:00'))->format('Y-m-d H:i'));
    }

    public function test_initial_settings_are_five_thirty_thirty_working_days(): void
    {
        $this->assertSame(['telaah' => 5, 'investigasi' => 30, 'perpanjangan' => 30], TahapWbs::salinan());
        $this->assertSame('30', Pengaturan::nilai('wbs.tenggat_investigasi_hari_kerja'));
    }
}
