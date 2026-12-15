<?php

namespace App\Filament\Resources\Kategori;

use App\Enums\JenisLaporan;
use App\Filament\Resources\Kategori\Pages\ManageKategori;
use App\Filament\Resources\Units\UnitResource;
use App\Filament\Support\TabelPanel;
use App\Models\Kategori;
use App\Services\Pengaturan\PengelolaKategori;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/**
 * H-19 Pengaturan > Kategori (US-24, F-11; log deviasi 2026-11-20): kategori Pengaduan dengan SLA (hari kerja) dan jenis
 * pelanggaran WBS. Hanya Super Admin (KategoriPolicy). Perubahan lewat PengelolaKategori sehingga tercatat di
 * riwayat_pengaturan. Kategori yang sudah dipakai laporan hanya bisa dinonaktifkan.
 */
class KategoriResource extends Resource
{
    protected static ?string $model = Kategori::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Kategori dan SLA';

    protected static ?string $modelLabel = 'kategori';

    protected static ?string $pluralModelLabel = 'kategori';

    protected static ?string $slug = 'pengaturan/kategori';

    protected static ?int $navigationSort = 112;

    protected static ?string $recordTitleAttribute = 'nama';

    public static function form(Schema $schema): Schema
    {
        $pengaduan = fn (Get $get): bool => self::nilaiJenis($get('jenis')) === JenisLaporan::Pengaduan->value;

        return $schema
            ->components([
                Select::make('jenis')
                    ->label('Kanal')
                    ->options([JenisLaporan::Pengaduan->value => 'Pengaduan', JenisLaporan::Wbs->value => 'WBS (jenis pelanggaran)'])
                    ->required()
                    ->live()
                    ->disabledOn('edit')
                    ->helperText('Kanal tidak dapat diubah setelah kategori dibuat.'),
                TextInput::make('nama')
                    ->label('Nama kategori')
                    ->required()
                    ->maxLength(150)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get, ?Kategori $record) => $rule
                        ->where('jenis', $record?->jenis->value ?? self::nilaiJenis($get('jenis')))),
                TextInput::make('sla_tanggapan_hari')
                    ->label('SLA tanggapan awal (hari kerja)')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(PengelolaKategori::MAKS_HARI)
                    ->required($pengaduan)
                    ->visible($pengaduan),
                TextInput::make('sla_hari')
                    ->label('SLA selesai (hari kerja)')
                    ->helperText('Perubahan SLA hanya berlaku untuk pengaduan yang masuk sesudahnya.')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(PengelolaKategori::MAKS_HARI)
                    ->required($pengaduan)
                    ->visible($pengaduan),
                TextInput::make('urutan')
                    ->label('Urutan di formulir')
                    ->helperText('Angka kecil tampil lebih dulu. "Lainnya" selalu tampil terakhir.')
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                Toggle::make('aktif')
                    ->label('Aktif (tampil di formulir)')
                    ->helperText('Kategori nonaktif tetap tampil di laporan lama dan filter.')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        $table = $table
            ->recordTitleAttribute('nama')
            ->modifyQueryUsing(fn (Builder $query) => $query->withExists('laporan')->orderBy('jenis')->urutTampil())
            ->columns([
                TextColumn::make('jenis')->label('Kanal')->formatStateUsing(fn (JenisLaporan $state): string => $state === JenisLaporan::Wbs ? 'WBS' : 'Pengaduan')->width('110px'),
                TextColumn::make('nama')->label('Kategori')->searchable()->wrap(),
                TextColumn::make('sla_tanggapan_hari')->label('SLA tanggapan')->suffix(' hari kerja')->placeholder('–')->width('140px'),
                TextColumn::make('sla_hari')->label('SLA selesai')->suffix(' hari kerja')->placeholder('–')->width('140px'),
                TextColumn::make('urutan')->label('Urutan')->width('80px'),
                IconColumn::make('aktif')->label('Aktif')->boolean()->falseIcon(Heroicon::OutlinedMinus)->falseColor('gray')->width('80px'),
            ])
            ->filters([
                SelectFilter::make('jenis')->label('Kanal')->options([JenisLaporan::Pengaduan->value => 'Pengaduan', JenisLaporan::Wbs->value => 'WBS']),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->iconButton()
                    ->modalDescription('Kategori belum dipakai laporan, sehingga bisa dihapus. Penghapusan tercatat di log audit.')
                    ->using(function (Kategori $record): bool {
                        app(PengelolaKategori::class)->hapus(UnitResource::pengguna(), $record);

                        return true;
                    }),
                EditAction::make()
                    ->iconButton()
                    ->icon(Heroicon::ChevronRight)
                    ->color('gray')
                    ->using(fn (Kategori $record, array $data): Kategori => app(PengelolaKategori::class)
                        ->simpan(UnitResource::pengguna(), $record, $data)),
            ])
            ->toolbarActions([]);

        return TabelPanel::terapkan($table, 'ringkas', 'kategori');
    }

    private static function nilaiJenis(mixed $jenis): ?string
    {
        return $jenis instanceof JenisLaporan ? $jenis->value : (is_string($jenis) ? $jenis : null);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageKategori::route('/'),
        ];
    }
}
