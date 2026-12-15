<?php

namespace App\Filament\Support;

use App\Models\Laporan;
use App\Models\User;
use App\Services\Rekap\EksporTabel;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\Indicator;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Tombol "Ekspor Excel" di Kotak Masuk Pengaduan, Pengaduan Unit, Ruang Kerja WBS, dan Hasil WBS (US-23, F-14). Pilihan
 * "Sesuai filter" memakai query tabel yang sedang difilter, "Semua data saya" memakai scope hak akses tabel itu.
 * Hak akses diperiksa lagi di EksporTabel lewat LaporanPolicy::eksporTabel.
 */
final class AksiEksporExcel
{
    public static function make(string $tabel): Action
    {
        return Action::make('eksporExcel')
            ->label('Ekspor Excel')
            ->icon(Heroicon::OutlinedTableCells)
            ->color('gray')
            ->authorize(fn (): bool => Gate::forUser(Filament::auth()->user())->allows('eksporTabel', [Laporan::class, $tabel]))
            ->modalHeading('Ekspor Excel')
            ->modalDescription('Berkas memuat semua baris yang cocok, tidak hanya halaman yang tampil. Ekspor dicatat di log audit.')
            ->modalSubmitActionLabel('Unduh')
            ->schema([
                Radio::make('cakupan')
                    ->label('Data yang diekspor')
                    ->options(['filter' => 'Sesuai filter', 'semua' => 'Semua data saya'])
                    ->default('filter')
                    ->required(),
            ])
            ->action(function (array $data, ListRecords $livewire, EksporTabel $ekspor) use ($tabel): BinaryFileResponse {
                $user = Filament::auth()->user();
                abort_unless($user instanceof User, 403);

                $semua = ($data['cakupan'] ?? 'filter') === 'semua';
                $hasil = $ekspor->ekspor($user, $tabel, $semua ? null : $livewire->getFilteredTableQuery(), $semua ? 'Semua data' : self::keteranganFilter($livewire));

                return response()->download($hasil['path'], $hasil['nama'])->deleteFileAfterSend();
            });
    }

    /**
     * Filter dan pencarian aktif dalam kata-kata yang sama dengan label filter di atas tabel.
     */
    public static function keteranganFilter(ListRecords $livewire): string
    {
        $label = collect($livewire->getTable()->getFilterIndicators())
            ->map(fn (Indicator $indikator): string => trim(strip_tags((string) $indikator->getLabel())))
            ->filter()
            ->implode('; ');

        return $label === '' ? 'Tanpa filter' : $label;
    }
}
