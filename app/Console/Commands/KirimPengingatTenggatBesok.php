<?php

namespace App\Console\Commands;

use App\Enums\AksiAudit;
use App\Enums\JenisLaporan;
use App\Enums\StatusLaporan;
use App\Filament\Resources\LaporanWbs\LaporanWbsResource;
use App\Filament\Resources\PengaduanUnit\PengaduanUnitResource;
use App\Mail\PengingatTenggatBesok;
use App\Models\Laporan;
use App\Models\LogAudit;
use App\Models\User;
use App\Services\WaktuLokal;
use App\Services\Wbs\AksesWbs;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Pengingat H-1 tenggat (F-11; log deviasi 2026-11-20), dijadwalkan setiap hari kerja pagi WITA. "Besok" adalah hari
 * kerja berikutnya menurut tanggal WITA, sehingga tenggat Senin diingatkan pada Jumat. Penerima:
 * - pengaduan berstatus Diproses: PIC disposisi terakhir;
 * - WBS pada tahap bertenggat (Diterima, Ditelaah, Diinvestigasi): penelaah utama menurut matriks (AksesWbs).
 * Satu surel ringkas per orang. Butir WBS hanya berisi nomor laporan di panel dan tautan panel, tanpa kode lacak, isi,
 * nama pelapor, atau nama terlapor. Setiap laporan yang diingatkan tercatat di log audit, sehingga perintah yang
 * dijalankan ulang di hari yang sama tidak mengirim surel ganda.
 */
#[Signature('sigap:pengingat-tenggat-besok')]
#[Description('Mengirim pengingat laporan yang tenggatnya hari kerja berikutnya')]
class KirimPengingatTenggatBesok extends Command
{
    /** Status WBS yang punya tenggat berjalan. */
    public const STATUS_WBS = [StatusLaporan::Diterima, StatusLaporan::Ditelaah, StatusLaporan::Diinvestigasi, StatusLaporan::DiinvestigasiDiperpanjang];

    public function handle(): int
    {
        $hariIni = WaktuLokal::keLokal(now())->startOfDay();
        $besok = $hariIni->addWeekday()->toDateString();

        /** @var array<int, array{user: User, butir: list<array{jenis: string, rujukan: string, tautan: string}>}> $penerima */
        $penerima = [];
        $laporanDiingatkan = [];

        Laporan::query()
            ->where(fn ($query) => $query
                ->where(fn ($pengaduan) => $pengaduan->where('jenis', JenisLaporan::Pengaduan->value)->where('status', StatusLaporan::Diproses->value))
                ->orWhere(fn ($wbs) => $wbs->where('jenis', JenisLaporan::Wbs->value)->whereIn('status', array_map(fn (StatusLaporan $status): string => $status->value, self::STATUS_WBS))))
            ->whereBetween('batas_waktu', [WaktuLokal::awalHari($besok), WaktuLokal::akhirHari($besok)])
            ->with('terlapor')
            ->lazyById()
            ->each(function (Laporan $laporan) use ($hariIni, &$penerima, &$laporanDiingatkan): void {
                if ($this->sudahDiingatkan($laporan, $hariIni)) {
                    return;
                }

                $butir = $laporan->isWbs()
                    ? ['jenis' => 'Laporan WBS', 'rujukan' => 'nomor '.$laporan->getKey(), 'tautan' => LaporanWbsResource::getUrl('view', ['record' => $laporan], panel: 'panel')]
                    : ['jenis' => 'Pengaduan', 'rujukan' => $laporan->kode_lacak, 'tautan' => PengaduanUnitResource::getUrl('view', ['record' => $laporan], panel: 'panel')];

                foreach ($this->penerimaUntuk($laporan) as $user) {
                    $penerima[$user->getKey()]['user'] = $user;
                    $penerima[$user->getKey()]['butir'][] = $butir;
                }

                $laporanDiingatkan[] = $laporan;
            });

        foreach ($penerima as ['user' => $user, 'butir' => $butir]) {
            Mail::to($user)->send(new PengingatTenggatBesok($butir, $besok));
        }

        foreach ($laporanDiingatkan as $laporan) {
            LogAudit::catat(null, AksiAudit::MengirimPengingatTenggatBesok, $laporan);
        }

        $this->info('Pengingat tenggat besok dikirim ke '.count($penerima).' orang untuk '.count($laporanDiingatkan).' laporan.');

        return self::SUCCESS;
    }

    /**
     * @return iterable<User>
     */
    private function penerimaUntuk(Laporan $laporan): iterable
    {
        if ($laporan->isWbs()) {
            return AksesWbs::penelaahAktif($laporan)->filter(fn (User $user): bool => filled($user->email));
        }

        $pic = $laporan->disposisi()->with('pic')->latest('id')->first()?->pic;

        return $pic instanceof User && ! $pic->terkunci() && filled($pic->email) ? [$pic] : [];
    }

    private function sudahDiingatkan(Laporan $laporan, CarbonImmutable $hariIni): bool
    {
        return LogAudit::query()
            ->where('aksi', AksiAudit::MengirimPengingatTenggatBesok->value)
            ->where('objek', "laporan:{$laporan->getKey()}")
            ->where('waktu', '>=', $hariIni->setTimezone(config('app.timezone')))
            ->exists();
    }
}
