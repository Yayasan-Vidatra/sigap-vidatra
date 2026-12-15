<?php

namespace App\Filament\Pages;

use App\Filament\Support\FilterPeriode;
use App\Models\Laporan;
use App\Models\User;
use App\Services\Rekap\EksporRekap;
use App\Services\Rekap\IndikatorLaporan;
use App\Services\Rekap\RekapLaporan;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Dasbor kinerja per PIC di Laporan (H-18, log deviasi 2026-11-20): jumlah pengaduan ditangani, persentase tepat waktu,
 * rata-rata lama penanganan, dan nilai kepuasan. Hanya untuk Ketua Tim WBS (SPI), Ketua Umum, dan Dewan Pengawas,
 * ditegakkan di LaporanPolicy::lihatKinerjaPic (halaman 403 dan IndikatorLaporan::kinerjaPic menolak).
 *
 * @property-read Schema $form
 */
class KinerjaPic extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Kinerja PIC';

    protected static ?string $title = 'Kinerja PIC';

    protected static ?string $slug = 'laporan/kinerja-pic';

    protected static ?int $navigationSort = 91;

    protected string $view = 'filament.pages.kinerja-pic';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && Gate::forUser($user)->allows('lihatKinerjaPic', Laporan::class);
    }

    public function mount(): void
    {
        $this->form->fill(FilterPeriode::awal());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(5)
            ->statePath('data')
            ->components(FilterPeriode::komponen(Filament::auth()->user()));
    }

    /**
     * @return array{baris: list<array<string, mixed>>|null, periode: string|null}
     */
    protected function getViewData(): array
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User, 403);

        try {
            $filter = EksporRekap::periksaFilter($this->data ?? []);
        } catch (ValidationException) {
            return ['baris' => null, 'periode' => null];
        }

        return [
            'baris' => app(IndikatorLaporan::class)->kinerjaPic($user, $filter),
            'periode' => $filter['dari'].' – '.$filter['sampai'],
            'angka' => fn (?float $nilai): string => RekapLaporan::angka($nilai),
        ];
    }
}
