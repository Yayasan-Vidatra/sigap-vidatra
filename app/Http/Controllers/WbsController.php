<?php

namespace App\Http\Controllers;

use App\Enums\JenisBerkas;
use App\Enums\JenisLaporan;
use App\Enums\KedudukanTerlapor;
use App\Enums\SumberLaporan;
use App\Enums\TahapWbs;
use App\Http\Requests\StoreWbsRequest;
use App\Models\Kategori;
use App\Models\Lampiran;
use App\Models\Laporan;
use App\Models\Pengaturan;
use App\Models\TautanBukti;
use App\Models\Unit;
use App\Services\Lampiran\PelampirUnggahan;
use App\Services\Lampiran\PenyimpanTautanBukti;
use App\Services\WaktuLokal;
use App\Services\Wbs\PembuatLaporanWbs;
use App\Services\Wbs\TokenFormulirWbs;
use App\Services\Wbs\TokenUnduhPdfWbs;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kanal WBS internal untuk pelapor: H-03 Jaminan Kerahasiaan, H-04 Formulir WBS, dan H-05 Bukti Lapor WBS (US-05,
 * US-06, US-07; UC-02, UC-03; F-01, F-03, F-05; revisi 20-11 dan keputusan 11-12 di log deviasi). Semua route
 * berjalan tanpa sesi, cookie, CSRF, dan IP (aturan proyek no. 5), dan diberi noindex (LindungiJalurWbs).
 *
 * Alur dalam satu halaman: /wbs menampilkan jaminan kerahasiaan, dan "Saya mengerti" mengambil data formulir
 * beserta token formulir bertanda tangan. Kiriman formulir (wajib token itu dan ALTCHA) dijawab JSON berisi data
 * bukti lapor yang ditampilkan sekali.
 */
class WbsController extends Controller
{
    public function jaminan(): Response
    {
        return Inertia::render('Wbs/Jaminan', [
            'berkasJaminan' => $this->pathBerkasJaminan() !== null ? route('wbs.jaminan.berkas') : null,
            'saluran' => [
                'surel' => Pengaturan::nilai(Pengaturan::WBS_SALURAN_SUREL),
                'telepon' => Pengaturan::nilai(Pengaturan::WBS_SALURAN_TELEPON),
                'surat' => Pengaturan::nilai(Pengaturan::WBS_SALURAN_SURAT),
            ],
            'kontakBantuan' => Pengaturan::kontakBantuan(),
            // Matriks penerima (Bagian 3.1) dan tenggat ditampilkan sebelum melapor (redesign 25-12).
            'penelaahan' => KedudukanTerlapor::ringkasanUntukPelapor(),
            'tenggat' => TahapWbs::salinan(),
            ...self::kontakDarurat(),
        ]);
    }

    /**
     * Kontak darurat unit sekolah dari Pengaturan, beserta kalimat cadangan untuk unit yang belum mengisinya.
     *
     * @return array{kontakDarurat: list<array{unit: string, kontak: string}>, jumlahUnitSekolah: int, kontakDaruratCadangan: string}
     */
    private static function kontakDarurat(): array
    {
        $unit = Unit::query()->untukPengaduan()->where('aktif', true)->orderBy('id')->get(['nama', 'kontak_darurat']);

        return [
            'kontakDarurat' => $unit
                ->filter(fn (Unit $unit): bool => filled($unit->kontak_darurat))
                ->map(fn (Unit $unit): array => ['unit' => $unit->nama, 'kontak' => $unit->kontak_darurat])
                ->values()
                ->all(),
            'jumlahUnitSekolah' => $unit->count(),
            'kontakDaruratCadangan' => Unit::KONTAK_DARURAT_CADANGAN,
        ];
    }

    /**
     * Berkas PDF jaminan kerahasiaan untuk file viewer di H-03, dari disk privat (dikelola di H-19).
     */
    public function berkasJaminan(): StreamedResponse
    {
        $path = $this->pathBerkasJaminan() ?? abort(404);

        return Storage::disk('local')->response($path, 'jaminan-kerahasiaan-wbs.pdf', [
            'Content-Type' => 'application/pdf',
        ], 'inline');
    }

    /**
     * Alamat formulir lama (/wbs/lapor) tidak membuka formulir; pelapor selalu mulai dari jaminan kerahasiaan.
     */
    public function create(): RedirectResponse
    {
        return redirect()->route('wbs');
    }

    /**
     * Data Formulir WBS setelah "Saya mengerti, lanjut melapor" (US-06).
     */
    public function bukaFormulir(): JsonResponse
    {
        return response()->json([
            'token' => TokenFormulirWbs::terbitkan(),
            'masaTokenMenit' => TokenFormulirWbs::masaMenit(),
            'unit' => Unit::query()->where('aktif', true)->orderBy('id')->get(['id', 'nama']),
            'kategori' => Kategori::query()->dipilih(JenisLaporan::Wbs)->get(['id', 'nama']),
            'kedudukan' => collect(KedudukanTerlapor::pilihanFormulir())
                ->map(fn (KedudukanTerlapor $kedudukan): array => ['value' => $kedudukan->value, 'label' => $kedudukan->getLabel()])
                ->all(),
            ...self::kontakDarurat(),
            'penelaahan' => KedudukanTerlapor::ringkasanUntukPelapor(),
            'targetTelaah' => TahapWbs::Telaah->hariKerja(),
            'kataKunciKekerasan' => config('sigap.wbs.kata_kunci_kekerasan'),
            'maksTerlapor' => (int) config('sigap.wbs.maks_terlapor'),
            'aturanLampiran' => self::aturanLampiran(),
            'maksTautan' => TautanBukti::MAKS,
            'berbagiDrive' => Pengaturan::teksBerbagiDrive(JenisLaporan::Wbs),
            'kontakBantuan' => Pengaturan::kontakBantuan(),
        ]);
    }

    /**
     * Token formulir baru untuk halaman formulir yang masih terbuka (diminta berkala oleh browser).
     */
    public function token(): JsonResponse
    {
        return response()->json(['token' => TokenFormulirWbs::terbitkan()]);
    }

    /**
     * Menyimpan laporan WBS berstatus Diterima. Laporan selalu bernama (revisi 20-11). Isian sensitif terenkripsi
     * lewat cast model; lampiran dienkripsi dan dibersihkan metadatanya lewat queue; tautan Google Drive disimpan
     * terenkripsi. Perutean akses menurut matriks tersimpan di kedudukan_terlapor. Tidak ada surel ke pelapor;
     * penelaah menurut matriks diberi tahu tanpa isi laporan (LaporanWbsPerluDitelaah).
     */
    public function store(StoreWbsRequest $request, PelampirUnggahan $pelampir, PembuatLaporanWbs $pembuat, PenyimpanTautanBukti $tautan): JsonResponse
    {
        $data = [...$request->validated(), 'mode' => 'bernama'];

        $laporan = DB::transaction(function () use ($data, $pelampir, $pembuat, $tautan): Laporan {
            $laporan = $pembuat->buat($data, SumberLaporan::Laman, $data['pin']);
            $pelampir->lampirkan($laporan, array_values($data['lampiran'] ?? []));
            $tautan->simpan($laporan, array_values($data['tautan'] ?? []));

            return $laporan;
        });

        return response()->json([
            'kodeLacak' => $laporan->kode_lacak,
            'tokenPdf' => TokenUnduhPdfWbs::terbitkan($laporan),
            'masaUnduhPdfMenit' => TokenUnduhPdfWbs::masaMenit(),
            'lampiran' => $laporan->lampiran()->get()->map(fn (Lampiran $lampiran): string => $lampiran->nama_asli)->all(),
            'jumlahTautan' => $laporan->tautanBukti()->count(),
        ], 201);
    }

    /**
     * PDF bukti lapor WBS lewat token sekali pakai (dikirim di badan POST, bukan URL). Isi PDF: kode lacak, kanal,
     * waktu kirim, alamat Lacak WBS, dan pengingat bahwa PIN tidak tercantum.
     */
    public function pdf(Request $request): HttpResponse|JsonResponse
    {
        $data = TokenUnduhPdfWbs::pakai($request->input('token'));

        if ($data === null) {
            return response()->json([
                'message' => 'PDF bukti lapor sudah diunduh atau masa unduhnya ('.TokenUnduhPdfWbs::masaMenit().' menit) sudah lewat. Catat kode lacak di layar.',
            ], 410);
        }

        return Pdf::loadView('pdf.bukti-lapor', [
            'kodeLacak' => $data['kode_lacak'],
            'wbs' => true,
            'dikirimPada' => WaktuLokal::tampilkan(now()->setTimestamp($data['dikirim_pada'])),
            'tautanLacak' => route('wbs.lacak'),
        ])->download('bukti-lapor-sigap.pdf');
    }

    /**
     * @return array{maks_berkas: int, maks_total_mb: int, jenis: list<array{label: string, maks_mb: int}>}
     */
    public static function aturanLampiran(): array
    {
        return [
            'maks_berkas' => (int) config('sigap.lampiran.maks_berkas'),
            'maks_total_mb' => (int) config('sigap.lampiran.maks_total_mb'),
            'jenis' => collect(JenisBerkas::cases())
                ->filter(fn (JenisBerkas $jenis): bool => $jenis->bolehUntuk(JenisLaporan::Wbs))
                ->map(fn (JenisBerkas $jenis): array => ['label' => $jenis->getLabel(), 'maks_mb' => intdiv($jenis->maksByte(), 1024 * 1024)])
                ->values()
                ->all(),
        ];
    }

    private function pathBerkasJaminan(): ?string
    {
        $path = Pengaturan::nilai(Pengaturan::WBS_BERKAS_JAMINAN);

        return $path !== null && str_starts_with($path, 'pengaturan/') && ! str_contains($path, '..')
            && Storage::disk('local')->exists($path) ? $path : null;
    }
}
