<?php

namespace App\Services\Pengaturan;

use App\Enums\Peran;
use App\Enums\TahapWbs;
use App\Models\Pengaturan;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * H-19 Pengaturan > Tenggat WBS (F-11; log deviasi 2026-11-20): tenggat telaah, investigasi, dan perpanjangan dalam hari
 * kerja. Hanya Super Admin dan Ketua Tim WBS. Perubahan tercatat di riwayat_pengaturan (`pengaturan:{kunci}`) dan hanya
 * berlaku untuk laporan baru, karena tenggat disalin ke laporan saat dibuat (TahapWbs::salinan()).
 */
class PengelolaTenggatWbs
{
    public const MAKS_HARI = 365;

    public function __construct(private PencatatPerubahanPengaturan $pencatat) {}

    public static function bolehMengelola(?User $user): bool
    {
        return $user !== null && in_array($user->peran, [Peran::SuperAdmin, Peran::KetuaTimWbs], true);
    }

    /**
     * @return array<string, int>
     */
    public static function isian(): array
    {
        return TahapWbs::salinan();
    }

    /**
     * @param  array<string, mixed>  $data  hari kerja per tahap (telaah, investigasi, perpanjangan)
     */
    public function simpan(User $oleh, array $data): void
    {
        if (! self::bolehMengelola($oleh)) {
            throw new AuthorizationException('Hanya Super Admin dan Ketua Tim WBS yang dapat mengubah tenggat WBS.');
        }

        DB::transaction(function () use ($oleh, $data): void {
            foreach (TahapWbs::cases() as $tahap) {
                if (! array_key_exists($tahap->value, $data)) {
                    continue;
                }

                $hari = filter_var($data[$tahap->value], FILTER_VALIDATE_INT);

                if ($hari === false || $hari < 1 || $hari > self::MAKS_HARI) {
                    throw ValidationException::withMessages([$tahap->value => 'Tenggat harus 1 sampai '.self::MAKS_HARI.' hari kerja.']);
                }

                $lama = $tahap->hariKerja();

                if ($lama === $hari) {
                    continue;
                }

                Pengaturan::query()->updateOrCreate(['kunci' => $tahap->kunciPengaturan()], ['nilai' => (string) $hari]);
                $this->pencatat->catat($oleh, 'pengaturan:'.$tahap->kunciPengaturan(), ['nilai' => $lama], ['nilai' => $hari]);
            }
        });
    }
}
