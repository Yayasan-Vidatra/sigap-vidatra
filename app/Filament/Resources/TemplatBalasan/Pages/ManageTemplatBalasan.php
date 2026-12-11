<?php

namespace App\Filament\Resources\TemplatBalasan\Pages;

use App\Enums\JenisLaporan;
use App\Filament\Resources\TemplatBalasan\TemplatBalasanResource;
use App\Filament\Resources\Units\UnitResource;
use App\Services\Pengaturan\PengelolaTemplatBalasan;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ManageRecords;

class ManageTemplatBalasan extends ManageRecords
{
    protected static string $resource = TemplatBalasanResource::class;

    public function getSubheading(): ?string
    {
        return PengelolaTemplatBalasan::kanalUntuk(Filament::auth()->user()) === JenisLaporan::Wbs
            ? 'Templat untuk kotak pesan laporan WBS.'
            : 'Templat untuk kotak pesan pengaduan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->using(fn (array $data) => app(PengelolaTemplatBalasan::class)->simpan(UnitResource::pengguna(), null, $data)),
        ];
    }
}
