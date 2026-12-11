<?php

namespace App\Filament\Support;

use App\Enums\JenisLaporan;
use App\Models\TemplatBalasan;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Pemilih templat balasan di kotak pesan panel (F-07). Memilih templat menyalin isinya ke isian "isi", yang masih bisa
 * diubah sebelum dikirim. Hanya templat kanal laporan itu yang ditawarkan.
 */
class PemilihTemplat
{
    public static function untuk(JenisLaporan $jenis): Select
    {
        return Select::make('templat')
            ->label('Templat balasan')
            ->placeholder('Tanpa templat')
            ->options(fn (): array => TemplatBalasan::pilihanUntuk($jenis))
            ->dehydrated(false)
            ->live()
            ->afterStateUpdated(function (mixed $state, Set $set) use ($jenis): void {
                $isi = TemplatBalasan::query()->where('jenis', $jenis->value)->whereKey($state)->value('isi');

                if (is_string($isi)) {
                    $set('isi', $isi);
                }
            })
            ->visible(fn (): bool => TemplatBalasan::query()->where('jenis', $jenis->value)->exists());
    }
}
