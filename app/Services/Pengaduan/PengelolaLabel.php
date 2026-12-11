<?php

namespace App\Services\Pengaduan;

use App\Enums\AksiAudit;
use App\Enums\Peran;
use App\Models\Label;
use App\Models\Laporan;
use App\Models\LogAudit;
use App\Models\User;
use App\Services\Pengaturan\PencatatPerubahanPengaturan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Label bebas pada pengaduan (F-07; log deviasi 2026-11-20). Admin Pengaduan mengelola daftar label (Pengaturan >
 * Label) dan menempelkannya pada pengaduan di Kotak Masuk; PIC Unit hanya melihat dan memfilter. Ditegakkan di sini
 * dan di LaporanPolicy::aturLabelPengaduan, bukan hanya di tombol.
 */
class PengelolaLabel
{
    public function __construct(private PencatatPerubahanPengaturan $pencatat) {}

    public static function bolehMengelola(?User $user): bool
    {
        return $user?->peran === Peran::AdminPengaduan;
    }

    public function simpan(User $oleh, ?Label $label, string $nama): Label
    {
        self::pastikanAdmin($oleh);

        return DB::transaction(function () use ($oleh, $label, $nama): Label {
            $label ??= new Label;
            $lama = $label->exists ? ['nama' => $label->nama] : [];

            $label->fill(['nama' => trim($nama)])->save();
            $this->pencatat->catat($oleh, 'label:'.$label->getKey(), $lama, ['nama' => $label->nama]);

            return $label;
        });
    }

    /**
     * Label yang dihapus ikut terlepas dari pengaduan; pengaduannya tidak berubah.
     */
    public function hapus(User $oleh, Label $label): void
    {
        self::pastikanAdmin($oleh);

        DB::transaction(function () use ($oleh, $label): void {
            $this->pencatat->catat($oleh, 'label:'.$label->getKey(), ['nama' => $label->nama], []);
            $label->delete();
        });
    }

    /**
     * @param  list<int|string>  $idLabel
     */
    public function atur(User $oleh, Laporan $laporan, array $idLabel): void
    {
        Gate::forUser($oleh)->authorize('aturLabelPengaduan', $laporan);

        $id = Label::query()->whereKey($idLabel)->pluck('id')->all();

        DB::transaction(function () use ($oleh, $laporan, $id): void {
            $perubahan = $laporan->label()->sync($id);

            if (array_filter($perubahan) !== []) {
                LogAudit::catat($oleh, AksiAudit::MengubahLabelPengaduan, $laporan);
            }
        });
    }

    private static function pastikanAdmin(User $oleh): void
    {
        if (! self::bolehMengelola($oleh)) {
            throw new AuthorizationException('Hanya Admin Pengaduan yang dapat mengubah label.');
        }
    }
}
