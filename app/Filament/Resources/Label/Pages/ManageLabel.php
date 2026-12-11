<?php

namespace App\Filament\Resources\Label\Pages;

use App\Filament\Resources\Label\LabelResource;
use App\Filament\Resources\Units\UnitResource;
use App\Services\Pengaduan\PengelolaLabel;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLabel extends ManageRecords
{
    protected static string $resource = LabelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->using(fn (array $data) => app(PengelolaLabel::class)->simpan(UnitResource::pengguna(), null, (string) $data['nama'])),
        ];
    }
}
