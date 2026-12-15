<?php

namespace App\Filament\Resources\Kategori\Pages;

use App\Filament\Resources\Kategori\KategoriResource;
use App\Filament\Resources\Units\UnitResource;
use App\Services\Pengaturan\PengelolaKategori;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageKategori extends ManageRecords
{
    protected static string $resource = KategoriResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->using(fn (array $data) => app(PengelolaKategori::class)->simpan(UnitResource::pengguna(), null, $data)),
        ];
    }
}
