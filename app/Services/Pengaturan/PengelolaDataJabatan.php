<?php

namespace App\Services\Pengaturan;

use App\Enums\AksiAudit;
use App\Enums\JenisAkun;
use App\Enums\Peran;
use App\Exceptions\PelanggaranIntegritasData;
use App\Mail\PemberitahuanWajib2fa;
use App\Models\LogAudit;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Unit, kontak darurat, dan data jabatan (nama dan surel Admin, PIC, Kepala Sekolah, Komite Etik) yang dikelola
 * Super Admin di Pengaturan (H-19, US-24, UC-15). Setiap perubahan tercatat lewat PencatatPerubahanPengaturan.
 * Pengguna dengan peran di luar Peran::kelolaanPengaturan() tidak bisa diubah lewat sini.
 */
class PengelolaDataJabatan
{
    public function __construct(private PencatatPerubahanPengaturan $pencatat) {}

    /**
     * @param  array{nama: string, aktif?: bool|null, kontak_darurat?: string|null}  $data
     */
    public function simpanUnit(User $oleh, ?Unit $unit, array $data): Unit
    {
        self::pastikanSuperAdmin($oleh);

        return DB::transaction(function () use ($oleh, $unit, $data): Unit {
            $unit ??= new Unit;
            $lama = $unit->exists ? self::isianUnit($unit) : [];

            $unit->fill([
                'nama' => trim($data['nama']),
                'aktif' => (bool) ($data['aktif'] ?? true),
                'khusus_wbs' => (bool) ($data['khusus_wbs'] ?? $unit->khusus_wbs ?? false),
                'nama_pimpinan' => self::teksAtauNull($data['nama_pimpinan'] ?? null),
                'kontak_darurat' => self::teksAtauNull($data['kontak_darurat'] ?? null),
            ])->save();

            $this->pencatat->catat($oleh, 'units:'.$unit->getKey(), $lama, self::isianUnit($unit));

            return $unit;
        });
    }

    /**
     * Membuat atau mengubah akun pemegang jabatan. Peran kosong berarti akun dinonaktifkan (tanpa akses panel).
     * Akun lokal baru wajib diberi kata sandi; akun SSO memakai kata sandi acak yang tidak dipakai. Unit kosong pada
     * Admin Pengaduan berarti semua unit; unit khusus WBS tidak bisa dipilih. Mematikan wajib 2FA menghapus rahasia
     * dan kode pemulihan 2FA, sehingga saat dinyalakan lagi pemilik akun wajib memasang ulang (keputusan 16-12). Akun
     * Super Admin sendiri dan peran khusus ditolak oleh bolehDikelola(); 2FA-nya hanya lewat sigap:peran-khusus.
     *
     * @param  array{name: string, email: string, peran?: Peran|string|null, unit_id?: int|string|null, jenis_akun?: JenisAkun|string|null, password?: string|null, wajib_2fa?: bool|null}  $data
     */
    public function simpanPengguna(User $oleh, ?User $pengguna, array $data): User
    {
        self::pastikanSuperAdmin($oleh);

        $peran = self::peran($data['peran'] ?? null);

        if ($pengguna?->exists && ! self::bolehDikelola($pengguna)) {
            throw PelanggaranIntegritasData::peranDiLuarPengaturan($pengguna->peran);
        }

        if ($peran !== null && ! $peran->dikelolaLewatPengaturan()) {
            throw PelanggaranIntegritasData::peranDiLuarPengaturan($peran);
        }

        $unitId = $peran?->bolehUnit() ? self::teksAtauNull((string) ($data['unit_id'] ?? '')) : null;

        if ($unitId !== null && ! Unit::query()->untukPengaduan()->whereKey($unitId)->exists()) {
            throw new InvalidArgumentException('Unit itu tidak dapat dipilih untuk akun petugas.');
        }

        $wajib2faLama = $pengguna?->exists ? $pengguna->wajib_2fa : true;
        $wajib2fa = array_key_exists('wajib_2fa', $data) ? (bool) $data['wajib_2fa'] : $wajib2faLama;

        return DB::transaction(function () use ($oleh, $pengguna, $data, $peran, $unitId, $wajib2fa, $wajib2faLama): User {
            $pengguna ??= new User;
            $baruDibuat = ! $pengguna->exists;
            $lama = $baruDibuat ? [] : self::isianPengguna($pengguna);
            $kataSandi = self::teksAtauNull($data['password'] ?? null);

            $jenisAkun = $data['jenis_akun'] ?? null;
            $jenisAkun = $jenisAkun instanceof JenisAkun ? $jenisAkun : JenisAkun::tryFrom((string) $jenisAkun);
            $jenisAkun = $jenisAkun === JenisAkun::Sso && ($peran?->bolehSso() ?? false) ? JenisAkun::Sso : JenisAkun::Lokal;

            if ($baruDibuat && $jenisAkun === JenisAkun::Lokal && $kataSandi === null) {
                throw new InvalidArgumentException('Akun lokal baru wajib diberi kata sandi awal.');
            }

            $pengguna->fill([
                'name' => trim($data['name']),
                'email' => Str::lower(trim($data['email'])),
                'peran' => $peran,
                'unit_id' => $unitId,
                'jenis_akun' => $jenisAkun,
            ])->forceFill(['wajib_2fa' => $wajib2fa]);

            if (! $wajib2fa) {
                $pengguna->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null]);
            }

            if ($kataSandi !== null) {
                $pengguna->password = $kataSandi;
            } elseif ($baruDibuat) {
                $pengguna->password = Str::random(64);
            }

            $pengguna->save();

            $this->pencatat->catat(
                $oleh,
                'users:'.$pengguna->getKey(),
                $lama,
                [...self::isianPengguna($pengguna), 'kata_sandi' => $kataSandi],
                rahasia: ['kata_sandi'],
            );

            if ($wajib2fa !== $wajib2faLama) {
                $this->pencatat->catat($oleh, 'users:'.$pengguna->getKey(), ['wajib_2fa' => $wajib2faLama], ['wajib_2fa' => $wajib2fa], aksi: AksiAudit::MengubahWajib2fa);
                Mail::to($pengguna->email)->send(new PemberitahuanWajib2fa($wajib2fa, 'Diubah Super Admin di Pengaturan', url('/panel/login')));
            }

            return $pengguna;
        });
    }

    public function bukaKunci(User $oleh, User $pengguna): void
    {
        self::pastikanSuperAdmin($oleh);

        if (! self::bolehDikelola($pengguna)) {
            throw PelanggaranIntegritasData::peranDiLuarPengaturan($pengguna->peran);
        }

        DB::transaction(function () use ($oleh, $pengguna): void {
            $pengguna->bukaKunci();
            LogAudit::catat($oleh, AksiAudit::KunciAkunDibuka, $pengguna);
        });
    }

    /**
     * Akun yang boleh diubah lewat Pengaturan: pemegang peran kelolaan, atau akun nonaktif (tanpa peran).
     */
    public static function bolehDikelola(User $pengguna): bool
    {
        return $pengguna->peran === null || $pengguna->peran->dikelolaLewatPengaturan();
    }

    private static function pastikanSuperAdmin(User $oleh): void
    {
        if ($oleh->peran !== Peran::SuperAdmin) {
            throw new AuthorizationException('Hanya Super Admin yang dapat mengubah pengaturan.');
        }
    }

    private static function peran(Peran|string|null $peran): ?Peran
    {
        return $peran instanceof Peran ? $peran : Peran::tryFrom((string) $peran);
    }

    /**
     * @return array<string, mixed>
     */
    private static function isianUnit(Unit $unit): array
    {
        return $unit->only(['nama', 'aktif', 'khusus_wbs', 'nama_pimpinan', 'kontak_darurat']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function isianPengguna(User $pengguna): array
    {
        return [
            'nama' => $pengguna->name,
            'surel' => $pengguna->email,
            'peran' => $pengguna->peran,
            'unit' => $pengguna->unit_id === null ? null : Unit::query()->whereKey($pengguna->unit_id)->value('nama'),
            'jenis_akun' => $pengguna->jenis_akun,
        ];
    }

    private static function teksAtauNull(?string $teks): ?string
    {
        $teks = trim((string) $teks);

        return $teks === '' ? null : $teks;
    }
}
