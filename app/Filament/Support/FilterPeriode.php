<?php

namespace App\Filament\Support;

use App\Models\User;
use App\Services\Rekap\RekapLaporan;
use App\Services\WaktuLokal;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Filter periode (bulan, triwulan, tahun, rentang tanggal) dan unit di halaman Laporan dan Kinerja PIC (H-18). Isiannya
 * diubah menjadi tanggal awal dan akhir oleh EksporRekap::periksaFilter.
 */
final class FilterPeriode
{
    /**
     * @return array<string, string>
     */
    public static function awal(): array
    {
        $hariIni = CarbonImmutable::now(WaktuLokal::zona());

        return [
            'periode' => 'tahun',
            'tahun' => (string) $hariIni->year,
            'bulan' => (string) $hariIni->month,
            'triwulan' => (string) $hariIni->quarter,
            'dari' => $hariIni->startOfYear()->format('Y-m-d'),
            'sampai' => $hariIni->format('Y-m-d'),
        ];
    }

    /**
     * @return list<mixed>
     */
    public static function komponen(?User $user): array
    {
        $tahun = CarbonImmutable::now(WaktuLokal::zona())->year;
        $rentang = fn (Get $get): bool => $get('periode') === 'rentang';

        return [
            Select::make('periode')
                ->label('Periode')
                ->options(['bulan' => 'Bulan', 'triwulan' => 'Triwulan', 'tahun' => 'Tahun', 'rentang' => 'Rentang tanggal'])
                ->selectablePlaceholder(false)
                ->live(),
            Select::make('tahun')
                ->label('Tahun')
                ->options(collect(range($tahun, $tahun - 4))->mapWithKeys(fn (int $nilai): array => [(string) $nilai => (string) $nilai])->all())
                ->selectablePlaceholder(false)
                ->hidden($rentang)
                ->live(),
            Select::make('bulan')
                ->label('Bulan')
                ->options(collect(range(1, 12))->mapWithKeys(fn (int $nilai): array => [(string) $nilai => CarbonImmutable::create(2000, $nilai)->locale('id')->translatedFormat('F')])->all())
                ->selectablePlaceholder(false)
                ->visible(fn (Get $get): bool => $get('periode') === 'bulan')
                ->live(),
            Select::make('triwulan')
                ->label('Triwulan')
                ->options(['1' => 'Triwulan 1', '2' => 'Triwulan 2', '3' => 'Triwulan 3', '4' => 'Triwulan 4'])
                ->selectablePlaceholder(false)
                ->visible(fn (Get $get): bool => $get('periode') === 'triwulan')
                ->live(),
            DatePicker::make('dari')->label('Dari tanggal')->native(false)->displayFormat('d M Y')->visible($rentang)->live(),
            DatePicker::make('sampai')->label('Sampai tanggal')->native(false)->displayFormat('d M Y')->visible($rentang)->live(),
            Select::make('unit_id')->label('Unit')->options($user === null ? [] : RekapLaporan::pilihanUnit($user))->placeholder('Semua')->live(),
        ];
    }
}
