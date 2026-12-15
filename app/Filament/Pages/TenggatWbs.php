<?php

namespace App\Filament\Pages;

use App\Enums\TahapWbs;
use App\Models\User;
use App\Services\Pengaturan\PengelolaTenggatWbs;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * H-19 Pengaturan > Tenggat WBS (F-11; log deviasi 2026-11-20): tenggat telaah, investigasi, dan perpanjangan dalam hari
 * kerja. Super Admin dan Ketua Tim WBS; penyimpanan lewat PengelolaTenggatWbs, yang memeriksa ulang peran dan mencatat
 * perubahan di riwayat_pengaturan. Halaman ini tidak memuat isi laporan WBS.
 *
 * @property-read Schema $form
 */
class TenggatWbs extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Tenggat WBS';

    protected static ?string $title = 'Tenggat WBS';

    protected static ?string $slug = 'pengaturan/tenggat-wbs';

    protected static ?int $navigationSort = 114;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PengelolaTenggatWbs::bolehMengelola(Filament::auth()->user());
    }

    public function mount(): void
    {
        $this->form->fill(PengelolaTenggatWbs::isian());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Tenggat tahap penanganan WBS')
                    ->description('Dalam hari kerja (Senin–Jumat). Perubahan hanya berlaku untuk laporan yang masuk sesudahnya; '
                        .'tenggat laporan yang sudah ada tidak dihitung ulang.')
                    ->columns(3)
                    ->schema(collect(TahapWbs::cases())->map(fn (TahapWbs $tahap): TextInput => TextInput::make($tahap->value)
                        ->label($tahap->getLabel().' (hari kerja)')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(PengelolaTenggatWbs::MAKS_HARI)
                        ->required())->all()),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('simpan')
                ->footer([
                    Actions::make([
                        Action::make('simpan')->label('Simpan')->submit('simpan'),
                    ])->key('form-actions'),
                ]),
        ]);
    }

    public function simpan(): void
    {
        $user = Filament::auth()->user();

        abort_unless($user instanceof User && static::canAccess(), 403);

        app(PengelolaTenggatWbs::class)->simpan($user, $this->form->getState());
        $this->form->fill(PengelolaTenggatWbs::isian());

        Notification::make()->success()->title('Tenggat WBS tersimpan.')->send();
    }
}
