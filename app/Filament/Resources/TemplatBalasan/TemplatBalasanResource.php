<?php

namespace App\Filament\Resources\TemplatBalasan;

use App\Filament\Resources\TemplatBalasan\Pages\ManageTemplatBalasan;
use App\Filament\Resources\Units\UnitResource;
use App\Filament\Support\TabelPanel;
use App\Models\TemplatBalasan;
use App\Services\Pengaturan\PengelolaTemplatBalasan;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/**
 * H-19 Pengaturan > Templat Balasan (F-07; log deviasi 2026-11-20). Admin Pengaduan hanya melihat dan mengelola templat
 * pengaduan, Ketua Tim WBS hanya templat WBS: query dibatasi menurut peran dan TemplatBalasanPolicy, dan kanal templat
 * baru diisi server dari peran (PengelolaTemplatBalasan).
 */
class TemplatBalasanResource extends Resource
{
    protected static ?string $model = TemplatBalasan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Templat Balasan';

    protected static ?string $modelLabel = 'templat balasan';

    protected static ?string $pluralModelLabel = 'templat balasan';

    protected static ?string $slug = 'pengaturan/templat-balasan';

    protected static ?int $navigationSort = 116;

    protected static ?string $recordTitleAttribute = 'judul';

    /**
     * @return Builder<TemplatBalasan>
     */
    public static function getEloquentQuery(): Builder
    {
        $kanal = PengelolaTemplatBalasan::kanalUntuk(Filament::auth()->user());

        return parent::getEloquentQuery()->when(
            $kanal !== null,
            fn (Builder $query) => $query->where('jenis', $kanal->value),
            fn (Builder $query) => $query->whereRaw('1 = 0'),
        );
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('judul')
                    ->label('Judul templat')
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule
                        ->where('jenis', PengelolaTemplatBalasan::kanalUntuk(Filament::auth()->user())?->value)),
                Textarea::make('isi')
                    ->label('Isi templat')
                    ->helperText('Isi ini disalin ke kotak pesan dan masih bisa diubah sebelum dikirim. Jangan memuat nama atau data pribadi.')
                    ->required()
                    ->maxLength(2000)
                    ->rows(5),
            ]);
    }

    public static function table(Table $table): Table
    {
        $table = $table
            ->recordTitleAttribute('judul')
            ->defaultSort('judul')
            ->columns([
                TextColumn::make('judul')->label('Judul')->searchable()->wrap()->width('240px'),
                TextColumn::make('isi')->label('Isi')->lineClamp(2)->wrap(),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->iconButton()
                    ->using(function (TemplatBalasan $record): bool {
                        app(PengelolaTemplatBalasan::class)->hapus(UnitResource::pengguna(), $record);

                        return true;
                    }),
                EditAction::make()
                    ->iconButton()
                    ->icon(Heroicon::ChevronRight)
                    ->color('gray')
                    ->using(fn (TemplatBalasan $record, array $data): TemplatBalasan => app(PengelolaTemplatBalasan::class)
                        ->simpan(UnitResource::pengguna(), $record, $data)),
            ])
            ->toolbarActions([]);

        return TabelPanel::terapkan($table, 'ringkas', 'templat balasan');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTemplatBalasan::route('/'),
        ];
    }
}
