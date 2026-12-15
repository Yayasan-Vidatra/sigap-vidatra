<?php

namespace App\Filament\Pages;

use App\Filament\Support\FilterPeriode;
use App\Models\User;
use App\Services\Rekap\EksporRekap;
use App\Services\Rekap\RekapLaporan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * H-18 Laporan (US-22, US-23, UC-14, F-13, F-14, log deviasi 2026-11-20): indikator review pengaduan per periode dan unit
 * (kepatuhan SLA, waktu tanggapan dan penyelesaian, tren, kategori teratas, status, tunggakan, kepuasan, konfirmasi
 * pelapor); untuk Pimpinan Yayasan dan Penerima Hasil juga indikator WBS (< 3 disembunyikan). Angka dihitung dari scope
 * hak akses (RekapLaporan, IndikatorLaporan); PIC hanya unitnya. Unduhan PDF dan Excel rekap dicatat di log audit.
 *
 * @property-read Schema $form
 */
class RekapEkspor extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = 'Laporan';

    protected static ?string $title = 'Laporan';

    protected static ?string $slug = 'laporan';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.rekap-ekspor';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && RekapLaporan::bolehBukaRekap($user);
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
            ->components(FilterPeriode::komponen($this->pengguna()));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('unduhPdf')
                ->label('Unduh PDF')
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->action(function (EksporRekap $ekspor): StreamedResponse {
                    $isi = $ekspor->pdf($this->pengguna(), $this->data ?? []);

                    return response()->streamDownload(function () use ($isi): void {
                        echo $isi;
                    }, EksporRekap::namaBerkas('pdf'), ['Content-Type' => 'application/pdf']);
                }),
            Action::make('eksporExcel')
                ->label('Ekspor Excel rekap')
                ->color('gray')
                ->icon(Heroicon::OutlinedTableCells)
                ->action(fn (EksporRekap $ekspor): BinaryFileResponse => response()
                    ->download($ekspor->excel($this->pengguna(), $this->data ?? []), EksporRekap::namaBerkas('xlsx'))
                    ->deleteFileAfterSend()),
        ];
    }

    /**
     * @return array{rekap: array<string, mixed>|null, minimal: int}
     */
    protected function getViewData(): array
    {
        try {
            $rekap = app(EksporRekap::class)->data($this->pengguna(), $this->data ?? []);
        } catch (ValidationException) {
            $rekap = null;
        }

        return ['rekap' => $rekap, 'minimal' => RekapLaporan::MINIMAL_WBS];
    }

    private function pengguna(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
