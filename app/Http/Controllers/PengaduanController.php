<?php

namespace App\Http\Controllers;

use App\Enums\JenisBerkas;
use App\Enums\JenisLaporan;
use App\Enums\JenisPelapor;
use App\Enums\StatusLaporan;
use App\Enums\SumberLaporan;
use App\Events\StatusLaporanBerubah;
use App\Http\Requests\StorePengaduanRequest;
use App\Models\Kategori;
use App\Models\Lampiran;
use App\Models\Laporan;
use App\Models\Pengaturan;
use App\Models\TautanBukti;
use App\Models\Unit;
use App\Services\Lampiran\PelampirUnggahan;
use App\Services\Lampiran\PenyimpanTautanBukti;
use App\Services\WaktuLokal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H-02 Formulir Pengaduan (US-02, US-03, UC-01). Unggah lampiran (Hari 5) dan surel konfirmasi
 * (Hari 7) belum termasuk.
 */
class PengaduanController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Pengaduan/Formulir', [
            // Kontak darurat dan SLA dari Pengaturan/Kategori: formulir menampilkannya sesuai unit dan kategori yang dipilih.
            // Unit khusus WBS (mis. PT Vidatra Jaya Makmur) tidak tampil di Pengaduan (revisi 20-11).
            'unit' => Unit::query()->untukPengaduan()->where('aktif', true)->orderBy('id')->get(['id', 'nama', 'kontak_darurat']),
            'kategori' => Kategori::query()
                ->dipilih(JenisLaporan::Pengaduan)
                ->get(['id', 'nama', 'sla_tanggapan_hari', 'sla_hari']),
            'kontakDaruratCadangan' => Unit::KONTAK_DARURAT_CADANGAN,
            'maksKronologi' => StorePengaduanRequest::MAKS_KRONOLOGI,
            'jenisPelapor' => collect(JenisPelapor::cases())
                ->map(fn (JenisPelapor $jenis): array => ['value' => $jenis->value, 'label' => $jenis->getLabel()])
                ->all(),
            'aturanLampiran' => [
                'maks_berkas' => (int) config('sigap.lampiran.maks_berkas'),
                'maks_total_mb' => (int) config('sigap.lampiran.maks_total_mb'),
                'jenis' => collect(JenisBerkas::cases())
                    ->filter(fn (JenisBerkas $jenis): bool => $jenis->bolehUntuk(JenisLaporan::Pengaduan))
                    ->map(fn (JenisBerkas $jenis): array => [
                        'label' => $jenis->getLabel(),
                        'maks_mb' => intdiv($jenis->maksByte(), 1024 * 1024),
                    ])
                    ->values()
                    ->all(),
            ],
            'maksTautan' => TautanBukti::MAKS,
            'berbagiDrive' => Pengaturan::teksBerbagiDrive(JenisLaporan::Pengaduan),
            'kontakBantuan' => Pengaturan::kontakBantuan(),
        ]);
    }

    public function store(StorePengaduanRequest $request, PelampirUnggahan $pelampir, PenyimpanTautanBukti $tautan): RedirectResponse
    {
        $data = $request->validated();
        $siswa = $request->enum('jenis_pelapor', JenisPelapor::class) === JenisPelapor::Siswa;

        $laporan = DB::transaction(function () use ($data, $siswa, $pelampir, $tautan): Laporan {
            $laporan = Laporan::create([
                'kode_lacak' => Laporan::buatKodeLacak(JenisLaporan::Pengaduan),
                'jenis' => JenisLaporan::Pengaduan,
                'sumber' => SumberLaporan::Laman,
                'jenis_pelapor' => $data['jenis_pelapor'],
                'unit_id' => $data['unit_id'],
                'kategori_id' => $data['kategori_id'],
                'judul' => $data['judul'],
                'kronologi' => $data['kronologi'],
                'waktu_kejadian' => isset($data['waktu_kejadian']) ? WaktuLokal::dariMasukan($data['waktu_kejadian']) : null,
                'lokasi' => $data['lokasi'] ?? null,
                'jabatan_pihak_dikeluhkan' => $data['jabatan_pihak_dikeluhkan'] ?? null,
                'status' => StatusLaporan::Diterima,
                // SLA kategori saat ini; perubahan SLA di Pengaturan kemudian tidak menggeser batas ini.
                'batas_waktu' => Kategori::query()->findOrFail($data['kategori_id'])->batasSelesai(now()),
            ]);

            $laporan->identitasPelapor()->create([
                'nama' => $data['nama'],
                'email' => $siswa ? null : ($data['email'] ?? null),
                'no_hp' => $siswa ? null : ($data['no_hp'] ?? null),
                'kontak_orang_tua' => $siswa ? $data['kontak_orang_tua'] : null,
                'persetujuan_orang_tua' => $siswa,
            ]);

            $riwayat = $laporan->riwayatStatus()->create([
                'status_lama' => null,
                'status_baru' => StatusLaporan::Diterima,
            ]);

            // Surel konfirmasi kode lacak dikirim listener lewat queue setelah transaksi tersimpan.
            StatusLaporanBerubah::dispatch($laporan, $riwayat);

            $pelampir->lampirkan($laporan, array_values($data['lampiran'] ?? []));
            $tautan->simpan($laporan, array_values($data['tautan'] ?? []));

            return $laporan;
        });

        BuktiLaporController::izinkanUnduhPdf($request, $laporan);

        return redirect()->route('bukti-lapor')->with('bukti_lapor', [
            'kode_lacak' => $laporan->kode_lacak,
            'judul' => $laporan->judul,
            'unit' => $laporan->unit?->nama,
            'target' => $laporan->kategori === null ? null : [
                'tanggapan' => $laporan->kategori->sla_tanggapan_hari,
                'selesai' => $laporan->kategori->sla_hari,
            ],
            'lampiran' => $laporan->lampiran()->get()->map(fn (Lampiran $lampiran): string => $lampiran->nama_asli)->all(),
        ]);
    }
}
