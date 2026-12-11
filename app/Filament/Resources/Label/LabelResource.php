<?php

namespace App\Filament\Resources\Label;

use App\Filament\Resources\Label\Pages\ManageLabel;
use App\Filament\Resources\Units\UnitResource;
use App\Filament\Support\TabelPanel;
use App\Models\Label;
use App\Services\Pengaduan\PengelolaLabel;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * H-19 Pengaturan > Label (F-07; log deviasi 2026-11-20): daftar label pengaduan, hanya Admin Pengaduan (LabelPolicy).
 * Label ditempel pada pengaduan di Kotak Masuk dan menjadi filter di Kotak Masuk dan Pengaduan Unit.
 */
class LabelResource extends Resource
{
    protected static ?string $model = Label::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookmark;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Label Pengaduan';

    protected static ?string $modelLabel = 'label';

    protected static ?string $pluralModelLabel = 'label';

    protected static ?string $slug = 'pengaturan/label';

    protected static ?int $navigationSort = 118;

    protected static ?string $recordTitleAttribute = 'nama';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('nama')->label('Nama label')->required()->maxLength(50)->unique(ignoreRecord: true),
            ]);
    }

    public static function table(Table $table): Table
    {
        $table = $table
            ->recordTitleAttribute('nama')
            ->defaultSort('nama')
            ->columns([
                TextColumn::make('nama')->label('Label')->searchable(),
                TextColumn::make('laporan_count')->label('Dipakai')->counts('laporan')->suffix(' pengaduan')->width('140px'),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->iconButton()
                    ->modalDescription('Label dilepas dari semua pengaduan. Pengaduannya tidak berubah.')
                    ->using(function (Label $record): bool {
                        app(PengelolaLabel::class)->hapus(UnitResource::pengguna(), $record);

                        return true;
                    }),
                EditAction::make()
                    ->iconButton()
                    ->icon(Heroicon::ChevronRight)
                    ->color('gray')
                    ->using(fn (Label $record, array $data): Label => app(PengelolaLabel::class)
                        ->simpan(UnitResource::pengguna(), $record, (string) $data['nama'])),
            ])
            ->toolbarActions([]);

        return TabelPanel::terapkan($table, 'ringkas', 'label');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageLabel::route('/'),
        ];
    }
}
