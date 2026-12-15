<?php

namespace App\Filament\Resources\Pengaduan\Pages;

use App\Enums\AksiAudit;
use App\Enums\JenisLaporan;
use App\Enums\KedudukanTerlapor;
use App\Enums\Peran;
use App\Enums\Prioritas;
use App\Enums\StatusLaporan;
use App\Exceptions\AksiPengaduanTidakSah;
use App\Filament\Concerns\MencatatPembukaanLaporan;
use App\Filament\Concerns\MengalihkanLaporan;
use App\Filament\Resources\Pengaduan\PengaduanResource;
use App\Filament\Resources\Pengaduan\Schemas\PengaduanInfolist;
use App\Filament\Support\PemilihTemplat;
use App\Models\Kategori;
use App\Models\Label;
use App\Models\Laporan;
use App\Models\LogAudit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Pengaduan\PenangananPengaduan;
use App\Services\Pengaduan\PengelolaLabel;
use App\Services\Pengaduan\PenggabungPengaduan;
use App\Services\Pengaduan\PesanLaporan;
use App\Services\Wbs\PemindahPengaduanKeWbs;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;

/**
 * Detail pengaduan di Kotak Masuk (H-11). Setiap pembukaan halaman dicatat di log audit (US-27).
 *
 * Aksi mengikuti alur Rancangan r1 Bagian 6 dan dijalankan lewat PenangananPengaduan, yang memeriksa
 * ulang hak akses dan status di server. Pengalihan ke Kepala Sekolah/Komite Etik (UC-19) tampil hanya pada status
 * yang belum akhir, begitu juga Pindah ke WBS (UC-09 1a), yang dijalankan PemindahPengaduanKeWbs.
 *
 * @property Laporan $record
 */
class ViewPengaduan extends ViewRecord
{
    use MencatatPembukaanLaporan;
    use MengalihkanLaporan;

    protected static string $resource = PengaduanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->aksiVerifikasi(),
            $this->aksiDisposisi(),
            $this->aksiTolak(),
            $this->aksiTutupLewatTelepon(),
            $this->aksiKirimPesan(),
            $this->aksiAturLabel(),
            $this->aksiGabung(),
            $this->aksiLihatIdentitas(),
            $this->aksiAlihkan(fn (Closure $aksi, string $pesan) => $this->jalankan($aksi, $pesan)),
            $this->aksiPindahKeWbs(),
        ];
    }

    /**
     * Pindah ke WBS (UC-09 1a). Kode lacak WBS baru tidak ditampilkan ke Admin; Tim WBS menyampaikannya kepada
     * pelapor melalui saluran asal.
     */
    private function aksiPindahKeWbs(): Action
    {
        return Action::make('pindahKeWbs')
            ->label('Pindah ke WBS')
            ->icon(Heroicon::OutlinedShieldExclamation)
            ->color('wbs')
            ->authorize('kelolaPengaduan')
            ->visible(fn (Laporan $record): bool => PemindahPengaduanKeWbs::bisa($record))
            ->modalHeading('Pindah ke kanal WBS')
            ->modalDescription('Untuk pengaduan berisi dugaan pelanggaran serius. Isi, percakapan, dan lampiran pelapor dipindah '
                .'ke kanal WBS dan disimpan terenkripsi; setelah itu Anda dan PIC Unit tidak dapat membacanya lagi. Laporan WBS '
                .'ditangani penelaah menurut kedudukan terlapor, dan Tim WBS menyampaikan kode lacak baru kepada pelapor.')
            ->modalSubmitActionLabel('Pindah ke WBS')
            ->fillForm(fn (Laporan $record): array => [
                'terlapor' => [['nama' => '', 'jabatan' => $record->jabatan_pihak_dikeluhkan]],
            ])
            ->schema([
                Select::make('kategori_id')
                    ->label('Jenis pelanggaran')
                    ->options(fn (): array => Kategori::query()->dipilih(JenisLaporan::Wbs)->pluck('nama', 'id')->all())
                    ->required(),
                Repeater::make('terlapor')
                    ->label('Pihak terlapor')
                    ->schema([
                        TextInput::make('nama')->label('Nama')->required()->maxLength(150),
                        TextInput::make('jabatan')->label('Jabatan')->maxLength(150),
                    ])
                    ->columns(2)
                    ->minItems(1)
                    ->maxItems((int) config('sigap.wbs.maks_terlapor'))
                    ->addActionLabel('Tambah terlapor'),
                Select::make('kedudukan_terlapor')
                    ->label('Kedudukan terlapor')
                    ->options(KedudukanTerlapor::class)
                    ->helperText('Menentukan penerima laporan menurut matriks. Bila terlapor lebih dari satu, pilih kedudukan tertinggi.')
                    ->required(),
            ])
            ->action(fn (array $data, PemindahPengaduanKeWbs $pemindah) => $this->jalankan(
                fn (User $oleh) => $pemindah->pindahkan($this->record, $oleh, [
                    'kategori_id' => $data['kategori_id'],
                    'kedudukan_terlapor' => $data['kedudukan_terlapor'],
                    'terlapor' => array_values($data['terlapor'] ?? []),
                ]),
                'Pengaduan dipindah ke kanal WBS. Tim WBS akan menyampaikan kode lacak baru kepada pelapor.',
            ));
    }

    private function aksiVerifikasi(): Action
    {
        return Action::make('verifikasi')
            ->label('Verifikasi')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->authorize('kelolaPengaduan')
            ->visible(fn (Laporan $record): bool => PenangananPengaduan::bisa('verifikasi', $record))
            ->modalHeading('Verifikasi dan kategorikan pengaduan')
            ->modalDescription('Pengaduan yang valid berstatus Terverifikasi dan siap didisposisikan ke unit.')
            ->modalSubmitActionLabel('Verifikasi')
            ->fillForm(fn (Laporan $record): array => ['kategori_id' => $record->kategori_id])
            ->schema([
                Select::make('kategori_id')
                    ->label('Kategori')
                    // Kategori aktif, ditambah kategori pengaduan ini bila sudah dinonaktifkan.
                    ->options(fn (Laporan $record): array => Kategori::query()
                        ->where('jenis', JenisLaporan::Pengaduan->value)
                        ->where(fn ($query) => $query->where('aktif', true)->orWhereKey($record->kategori_id))
                        ->urutTampil()
                        ->pluck('nama', 'id')
                        ->all())
                    ->required(),
            ])
            ->action(fn (array $data, PenangananPengaduan $penanganan) => $this->jalankan(
                fn (User $oleh) => $penanganan->verifikasi($this->record, $oleh, Kategori::query()->findOrFail($data['kategori_id'])),
                'Pengaduan terverifikasi.',
            ));
    }

    /**
     * Pesan ke pelapor (UC-05) atau catatan internal yang tidak terlihat pelapor.
     */
    private function aksiKirimPesan(): Action
    {
        return Action::make('kirimPesan')
            ->label('Kirim pesan')
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->color('gray')
            ->authorize('kelolaPengaduan')
            ->visible(fn (Laporan $record): bool => $record->status !== StatusLaporan::DipindahKeWbs)
            ->modalHeading('Kirim pesan ke pelapor')
            ->modalDescription('Pelapor membaca pesan di halaman Lacak Laporan. Jangan memuat identitas pihak lain.')
            ->modalSubmitActionLabel('Kirim')
            ->schema([
                PemilihTemplat::untuk(JenisLaporan::Pengaduan),
                Textarea::make('isi')
                    ->label('Pesan')
                    ->required()
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (trim((string) $value) === '') {
                            $fail('Isi pesan wajib diisi.');
                        }
                    })
                    ->maxLength(PesanLaporan::MAKS_ISI)
                    ->rows(4),
                Toggle::make('internal')
                    ->label('Catatan internal (tidak terlihat pelapor)')
                    ->default(false)
                    ->live(),
                Toggle::make('tunggu_jawaban')
                    ->label('Tunggu jawaban pelapor (status Menunggu info pelapor, hitungan SLA berhenti)')
                    ->helperText('Saat pelapor membalas, status kembali dan batas waktu digeser sebanyak hari kerja yang terjeda.')
                    ->default(false)
                    ->visible(fn (Get $get, Laporan $record): bool => ! $get('internal') && PesanLaporan::bisaDijeda($record)),
            ])
            ->action(fn (array $data, PesanLaporan $pesan) => $this->jalankan(
                fn (User $oleh) => $pesan->kirimDariPetugas(
                    $this->record,
                    $oleh,
                    (string) $data['isi'],
                    (bool) ($data['internal'] ?? false),
                    (bool) ($data['tunggu_jawaban'] ?? false),
                ),
                match (true) {
                    (bool) ($data['internal'] ?? false) => 'Catatan internal tersimpan.',
                    (bool) ($data['tunggu_jawaban'] ?? false) => 'Pesan terkirim. Pengaduan menunggu info pelapor.',
                    default => 'Pesan terkirim ke pelapor.',
                },
            ));
    }

    /**
     * Label pengaduan (F-07). Hak akses diperiksa ulang di PengelolaLabel (LaporanPolicy::aturLabelPengaduan).
     */
    private function aksiAturLabel(): Action
    {
        return Action::make('aturLabel')
            ->label('Label')
            ->icon(Heroicon::OutlinedBookmark)
            ->color('gray')
            ->authorize('aturLabelPengaduan')
            ->visible(fn (Laporan $record): bool => $record->status !== StatusLaporan::DipindahKeWbs)
            ->modalHeading('Atur label pengaduan')
            ->modalDescription('Label dipakai untuk memfilter Kotak Masuk dan Pengaduan Unit. Daftar label dikelola di Pengaturan > Label Pengaduan.')
            ->modalSubmitActionLabel('Simpan label')
            ->fillForm(fn (Laporan $record): array => ['label' => $record->label()->pluck('label.id')->all()])
            ->schema([
                // Daftar centang, bukan Select: daftar tarik-turun menutupi tombol "Simpan label" dan terpotong batas dialog.
                CheckboxList::make('label')
                    ->label('Label')
                    ->options(fn (): array => Label::query()->orderBy('nama')->pluck('nama', 'id')->all())
                    ->columns(2)
                    ->searchable(fn (): bool => Label::query()->count() > 8)
                    ->searchPrompt('Cari label')
                    ->noSearchResultsMessage('Label tidak ditemukan.'),
            ])
            ->action(fn (array $data, PengelolaLabel $pengelola) => $this->jalankan(
                function (User $oleh) use ($data, $pengelola): Laporan {
                    $pengelola->atur($oleh, $this->record, array_values($data['label'] ?? []));

                    return $this->record;
                },
                'Label tersimpan.',
            ));
    }

    /**
     * Gabung pengaduan ganda (F-07): pengaduan ini menjadi utama; duplikat yang dipilih ditutup dan pelapornya diberi
     * pesan otomatis. Dijalankan PenggabungPengaduan, yang menolak WBS dan memeriksa ulang hak akses dan status.
     */
    private function aksiGabung(): Action
    {
        return Action::make('gabung')
            ->label('Gabung pengaduan ganda')
            ->icon(Heroicon::OutlinedSquare2Stack)
            ->color('gray')
            ->authorize('kelolaPengaduan')
            ->visible(fn (Laporan $record): bool => ! in_array($record->status, PenggabungPengaduan::STATUS_AKHIR, true))
            ->modalHeading('Gabung pengaduan ganda ke pengaduan ini')
            ->modalDescription('Pengaduan yang dipilih ditutup dengan catatan "Digabung ke '.$this->record->kode_lacak.'" dan '
                .'pelapornya menerima pesan otomatis. Riwayat dan lampirannya tetap tersimpan. Hanya pengaduan yang belum '
                .'didisposisikan yang bisa digabung.')
            ->modalSubmitActionLabel('Gabungkan')
            ->schema([
                Select::make('duplikat')
                    ->label('Pengaduan ganda')
                    ->multiple()
                    ->required()
                    ->searchable()
                    ->options(fn (): array => $this->pilihanDuplikat()),
            ])
            ->action(fn (array $data, PenggabungPengaduan $penggabung) => $this->jalankan(
                function (User $oleh) use ($data, $penggabung): Laporan {
                    $penggabung->gabung($oleh, $this->record, Laporan::query()->whereKey($data['duplikat'] ?? [])->get());

                    return $this->record;
                },
                'Pengaduan ganda sudah digabung.',
            ));
    }

    /**
     * Pengaduan lain di Kotak Masuk pengguna ini yang masih bisa ditolak (belum didisposisikan).
     *
     * @return array<int, string>
     */
    private function pilihanDuplikat(): array
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            return [];
        }

        return Laporan::query()
            ->kotakMasukPengaduan($user)
            ->whereKeyNot($this->record->getKey())
            ->whereIn('status', array_map(fn (StatusLaporan $status): string => $status->value, PenangananPengaduan::STATUS_ASAL['tolak']))
            ->whereDoesntHave('disposisi')
            ->latest('dibuat_pada')
            ->limit(200)
            ->get(['id', 'jenis', 'kode_lacak', 'judul'])
            ->mapWithKeys(fn (Laporan $laporan): array => [$laporan->id => "{$laporan->kode_lacak} – ".str($laporan->judul)->limit(60)])
            ->all();
    }

    /**
     * Pengecualian penutupan oleh Admin (log deviasi): pelapor mengonfirmasi hasil lewat telepon. Catatannya
     * wajib dan hanya untuk petugas.
     */
    private function aksiTutupLewatTelepon(): Action
    {
        return Action::make('tutupLewatTelepon')
            ->label('Tutup (konfirmasi lewat telepon)')
            ->icon(Heroicon::OutlinedPhone)
            ->color('success')
            ->authorize('kelolaPengaduan')
            ->visible(fn (Laporan $record): bool => PenangananPengaduan::bisa('tutup', $record))
            ->modalHeading('Tutup pengaduan')
            ->modalDescription('Gunakan hanya bila pelapor sudah mengonfirmasi hasil lewat telepon. Catatan ini hanya terlihat petugas.')
            ->modalSubmitActionLabel('Tutup pengaduan')
            ->schema([
                Textarea::make('catatan')
                    ->label('Catatan penutupan')
                    ->helperText('Mis. kapan dan dengan siapa konfirmasi lewat telepon dilakukan.')
                    ->required()
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (trim((string) $value) === '') {
                            $fail('Catatan penutupan wajib diisi.');
                        }
                    })
                    ->maxLength(2000)
                    ->rows(3),
            ])
            ->action(fn (array $data, PenangananPengaduan $penanganan) => $this->jalankan(
                fn (User $oleh) => $penanganan->tutupLewatTelepon($this->record, $oleh, $data['catatan']),
                'Pengaduan ditutup.',
            ));
    }

    private function aksiTolak(): Action
    {
        return Action::make('tolak')
            ->label('Tolak')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->authorize('kelolaPengaduan')
            ->visible(fn (Laporan $record): bool => PenangananPengaduan::bisa('tolak', $record))
            ->modalHeading('Tolak pengaduan')
            ->modalDescription('Alasan penolakan akan terlihat oleh pelapor saat melacak laporannya.')
            ->modalSubmitActionLabel('Tolak pengaduan')
            ->schema([
                Textarea::make('alasan')
                    ->label('Alasan penolakan')
                    ->required()
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (trim((string) $value) === '') {
                            $fail('Alasan penolakan wajib diisi.');
                        }
                    })
                    ->maxLength(2000)
                    ->rows(4),
            ])
            ->action(fn (array $data, PenangananPengaduan $penanganan) => $this->jalankan(
                fn (User $oleh) => $penanganan->tolak($this->record, $oleh, $data['alasan']),
                'Pengaduan ditolak.',
            ));
    }

    private function aksiDisposisi(): Action
    {
        return Action::make('disposisi')
            ->label('Disposisi')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->authorize('kelolaPengaduan')
            ->visible(fn (Laporan $record): bool => PenangananPengaduan::bisa('disposisi', $record))
            ->modalHeading('Disposisi ke unit')
            ->modalDescription('Batas waktu sudah dihitung dari SLA kategori (hari kerja Senin–Jumat) sejak pengaduan diterima.')
            ->modalSubmitActionLabel('Disposisikan')
            ->fillForm(fn (Laporan $record): array => [
                'unit_id' => $record->unit_id,
                'prioritas' => Prioritas::Sedang->value,
            ])
            ->schema([
                Select::make('unit_id')
                    ->label('Unit tujuan')
                    ->options(fn (): array => $this->pilihanUnit())
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('pic_user_id', null)),
                Select::make('pic_user_id')
                    ->label('PIC Unit')
                    ->options(fn (Get $get): array => $this->pilihanPic($get('unit_id')))
                    ->required()
                    ->helperText('Hanya PIC Unit pada unit tujuan yang tidak terkunci.'),
                Select::make('prioritas')
                    ->label('Prioritas')
                    ->options(Prioritas::class)
                    ->required(),
                Textarea::make('instruksi')
                    ->label('Catatan instruksi untuk PIC')
                    ->maxLength(2000)
                    ->rows(4),
            ])
            ->action(fn (array $data, PenangananPengaduan $penanganan) => $this->jalankan(
                fn (User $oleh) => $penanganan->disposisi(
                    $this->record,
                    $oleh,
                    Unit::query()->findOrFail($data['unit_id']),
                    User::query()->findOrFail($data['pic_user_id']),
                    Prioritas::from($data['prioritas'] instanceof Prioritas ? $data['prioritas']->value : $data['prioritas']),
                    $data['instruksi'] ?? null,
                ),
                'Pengaduan didisposisikan ke unit.',
            ));
    }

    /**
     * Identitas pelapor dibuka lewat tombol agar setiap pembukaan tercatat di log audit dan identitas
     * tidak tampil ke orang di sekitar layar setiap kali halaman dibuka.
     */
    private function aksiLihatIdentitas(): Action
    {
        return Action::make('lihatIdentitas')
            ->label('Lihat identitas pelapor')
            ->icon(Heroicon::OutlinedIdentification)
            ->color('gray')
            ->authorize('lihatIdentitasPelapor')
            ->visible(fn (Laporan $record): bool => $record->identitasPelapor !== null)
            ->modalHeading('Identitas pelapor')
            ->modalDescription('Gunakan hanya untuk menghubungi pelapor. Pembukaan ini tercatat di log audit.')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->mountUsing(function (Laporan $record): void {
                $user = Filament::auth()->user();

                LogAudit::catat($user instanceof User ? $user : null, AksiAudit::MembukaIdentitasPelapor, $record->identitasPelapor);
            })
            ->schema([
                TextEntry::make('identitasPelapor.nama')->label('Nama'),
                TextEntry::make('identitasPelapor.email')->label('Surel')->placeholder('-'),
                TextEntry::make('identitasPelapor.no_hp')->label('Nomor HP/WhatsApp')->placeholder('-'),
                TextEntry::make('identitasPelapor.kontak_orang_tua')->label('Kontak orang tua/wali')->placeholder('-'),
                IconEntry::make('identitasPelapor.persetujuan_orang_tua')->label('Persetujuan orang tua/wali')->boolean(),
            ]);
    }

    /**
     * Menjalankan aksi lalu memuat ulang record yang sama beserta relasinya. Infolist yang sudah dibangun
     * memegang objek record ini, sehingga record harus diperbarui di tempat (bukan diganti objek baru) agar
     * seluruh isi halaman, termasuk Status di Ringkasan, langsung berubah tanpa muat ulang.
     *
     * @param  Closure(User): Laporan  $aksi
     */
    private function jalankan(Closure $aksi, string $pesanBerhasil): void
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User, 403);

        try {
            $aksi($user);
        } catch (AksiPengaduanTidakSah $galat) {
            Notification::make()->danger()->title($galat->getMessage())->send();

            return;
        } finally {
            $this->record->refresh()->load(PengaduanInfolist::RELASI);
        }

        Notification::make()->success()->title($pesanBerhasil)->send();
    }

    /**
     * @return array<int, string>
     */
    private function pilihanUnit(): array
    {
        $user = Filament::auth()->user();

        return Unit::query()
            ->untukPengaduan()
            ->where('aktif', true)
            ->when($user instanceof User && $user->isAdminSekolah(), fn ($query) => $query->whereKey($user->unit_id))
            ->orderBy('id')
            ->pluck('nama', 'id')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function pilihanPic(mixed $unitId): array
    {
        if (blank($unitId)) {
            return [];
        }

        return User::query()
            ->where('peran', Peran::PicUnit->value)
            ->where('unit_id', $unitId)
            ->whereNull('terkunci_pada')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }
}
