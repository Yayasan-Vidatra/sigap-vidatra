{{-- Laporan H-18 (US-22, US-23) dalam A4. Hanya angka; tanpa isi laporan, identitas, atau terlapor. Tanpa aset dari luar. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan SIGAP Vidatra</title>
    <style>
        @page { margin: 22mm 16mm 20mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #0f172a; }
        .kop { border-bottom: 1.5pt solid #0f766e; padding-bottom: 6pt; margin-bottom: 10pt; }
        .kop-nama { font-size: 15pt; font-weight: bold; color: #0f766e; }
        .kop-sub { color: #475569; }
        .info td { padding: 1pt 8pt 1pt 0; border: none; }
        .sigap-laporan-judul { font-size: 13pt; margin: 14pt 0 4pt; }
        .sigap-laporan-subjudul { font-size: 10.5pt; margin: 12pt 0 4pt; page-break-after: avoid; }
        .sigap-laporan-catatan { color: #475569; margin: 0 0 4pt; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 6pt; }
        .sigap-tabel-rekap th, .sigap-tabel-rekap td { border-bottom: 0.5pt solid #cbd5e1; padding: 3pt 4pt; text-align: left; }
        .sigap-tabel-rekap th { font-size: 8pt; color: #475569; }
        .sigap-angka { text-align: right !important; }
        .sigap-kosong { color: #64748b; }
        .sigap-grafik td { padding: 1.5pt 4pt; border: none; }
        .sigap-grafik-label { width: 30%; }
        .sigap-grafik-nilai { width: 12%; }
        .sigap-grafik-isi { background: #0f766e; height: 8pt; }
        .kaki { margin-top: 14pt; font-size: 8pt; color: #64748b; }
    </style>
</head>
<body>
    <div class="kop">
        <div class="kop-nama">SIGAP Vidatra</div>
        <div class="kop-sub">Laporan Pengaduan dan Pelaporan Pelanggaran · Yayasan Vidatra</div>
    </div>

    <table class="info">
        <tr><td>Periode</td><td>{{ $periode }}</td></tr>
        <tr><td>Filter</td><td>{{ $unit }}</td></tr>
        <tr><td>Dicetak</td><td>{{ $dibuat }}</td></tr>
        <tr><td>Pencetak</td><td>{{ $pencetak }}</td></tr>
    </table>

    @include('laporan.isi', ['rekap' => $rekap, 'minimal' => $minimal])

    <p class="kaki">Laporan ini tidak memuat identitas pelapor, terlapor, atau isi laporan. Pengunduhan tercatat di log audit.</p>
</body>
</html>
