{{--
    Isi halaman Laporan (H-18) untuk layar dan PDF. Hanya angka: tanpa isi laporan, kode lacak, identitas pelapor, atau
    terlapor. Angka WBS di bawah {{ $minimal }} tampil "< {{ $minimal }}" dan tidak ada total yang menjumlahkannya.
--}}
@use('App\Services\Rekap\IndikatorLaporan')
@use('App\Services\Rekap\RekapLaporan')
@php
    $p = $rekap['indikator']['pengaduan'];
    $w = $rekap['indikator']['wbs'];
@endphp

@if ($p !== null)
    <h2 class="sigap-laporan-judul">Pengaduan</h2>
    <p class="sigap-laporan-catatan">{{ RekapLaporan::CATATAN_PINDAH_WBS }} Hari kerja: Senin–Jumat (WITA).</p>

    <table class="sigap-tabel-rekap">
        <tbody>
            <tr><td>Jumlah pengaduan masuk</td><td class="sigap-angka">{{ $p['jumlah'] }}</td></tr>
            <tr><td>Rata-rata waktu tanggapan pertama petugas</td><td class="sigap-angka">{{ RekapLaporan::angka($p['tanggapan_hari']) }} hari kerja</td></tr>
            <tr><td>Rata-rata waktu penyelesaian, tanpa masa jeda</td><td class="sigap-angka">{{ RekapLaporan::angka($p['penyelesaian_hari']) }} hari kerja</td></tr>
            <tr><td>Pelapor menerima hasil</td><td class="sigap-angka">{{ RekapLaporan::persen($p['konfirmasi']['terima_persen']) }} ({{ $p['konfirmasi']['terima'] }})</td></tr>
            <tr><td>Pelapor menolak hasil</td><td class="sigap-angka">{{ RekapLaporan::persen($p['konfirmasi']['tolak_persen']) }} ({{ $p['konfirmasi']['tolak'] }})</td></tr>
            <tr><td>Ditutup otomatis karena pelapor tidak menanggapi</td><td class="sigap-angka">{{ $p['konfirmasi']['otomatis'] }}</td></tr>
        </tbody>
    </table>

    <h3 class="sigap-laporan-subjudul">Kepatuhan SLA per unit dan kategori</h3>
    <p class="sigap-laporan-catatan">Kepatuhan = selesai tepat waktu dibagi pengaduan yang sudah bisa dinilai (selesai, atau masih berjalan melewati batas waktu). Rata-rata hari penyelesaian di tabel rinci dihitung dalam hari kalender.</p>
    <table class="sigap-tabel-rekap">
        <thead><tr><th scope="col">Unit</th><th scope="col" class="sigap-angka">Tepat waktu</th><th scope="col" class="sigap-angka">Dinilai</th><th scope="col" class="sigap-angka">Kepatuhan</th></tr></thead>
        <tbody>
            @forelse ($p['kepatuhan']['unit'] as $nama => $nilai)
                <tr><td>{{ $nama }}</td><td class="sigap-angka">{{ $nilai['tepat'] }}</td><td class="sigap-angka">{{ $nilai['dinilai'] }}</td><td class="sigap-angka">{{ RekapLaporan::persen($nilai['persen']) }}</td></tr>
            @empty
                <tr><td colspan="4" class="sigap-kosong">Belum ada pengaduan yang bisa dinilai.</td></tr>
            @endforelse
        </tbody>
    </table>
    <table class="sigap-tabel-rekap">
        <thead><tr><th scope="col">Kategori</th><th scope="col" class="sigap-angka">Tepat waktu</th><th scope="col" class="sigap-angka">Dinilai</th><th scope="col" class="sigap-angka">Kepatuhan</th></tr></thead>
        <tbody>
            @forelse ($p['kepatuhan']['kategori'] as $nama => $nilai)
                <tr><td>{{ $nama }}</td><td class="sigap-angka">{{ $nilai['tepat'] }}</td><td class="sigap-angka">{{ $nilai['dinilai'] }}</td><td class="sigap-angka">{{ RekapLaporan::persen($nilai['persen']) }}</td></tr>
            @empty
                <tr><td colspan="4" class="sigap-kosong">Belum ada pengaduan yang bisa dinilai.</td></tr>
            @endforelse
        </tbody>
    </table>
    <table class="sigap-tabel-rekap">
        <thead>
            <tr>
                <th scope="col">Unit</th><th scope="col">Kategori</th><th scope="col" class="sigap-angka">Jumlah</th><th scope="col" class="sigap-angka">Selesai</th>
                <th scope="col" class="sigap-angka">Rata-rata hari penyelesaian</th><th scope="col" class="sigap-angka">Lewat batas waktu</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rekap['pengaduan'] as $baris)
                <tr>
                    <td>{{ $baris['unit'] }}</td><td>{{ $baris['kategori'] }}</td>
                    <td class="sigap-angka">{{ $baris['jumlah'] }}</td><td class="sigap-angka">{{ $baris['selesai'] }}</td>
                    <td class="sigap-angka">{{ RekapLaporan::angka($baris['rata_rata_hari']) }}</td><td class="sigap-angka">{{ $baris['lewat_sla'] }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="sigap-kosong">Tidak ada pengaduan pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h3 class="sigap-laporan-subjudul">Tren bulanan (pengaduan masuk)</h3>
    @include('laporan.batang', ['baris' => array_map(fn (array $item): array => ['label' => $item['bulan'], 'nilai' => $item['masuk']], $p['tren'])])
    <table class="sigap-tabel-rekap">
        <thead><tr><th scope="col">Bulan</th><th scope="col" class="sigap-angka">Masuk</th><th scope="col" class="sigap-angka">Selesai</th></tr></thead>
        <tbody>
            @foreach ($p['tren'] as $item)
                <tr><td>{{ $item['bulan'] }}</td><td class="sigap-angka">{{ $item['masuk'] }}</td><td class="sigap-angka">{{ $item['selesai'] }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h3 class="sigap-laporan-subjudul">5 kategori terbanyak per unit</h3>
    <table class="sigap-tabel-rekap">
        <thead><tr><th scope="col">Unit</th><th scope="col">Kategori</th><th scope="col" class="sigap-angka">Jumlah</th></tr></thead>
        <tbody>
            @forelse ($p['kategori_teratas'] as $unit => $kategori)
                @foreach ($kategori as $nama => $jumlah)
                    <tr><td>{{ $loop->first ? $unit : '' }}</td><td>{{ $nama }}</td><td class="sigap-angka">{{ $jumlah }}</td></tr>
                @endforeach
            @empty
                <tr><td colspan="3" class="sigap-kosong">Tidak ada pengaduan pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h3 class="sigap-laporan-subjudul">Sebaran status</h3>
    @include('laporan.batang', ['baris' => collect($p['status'])->map(fn (int $jumlah, string $status): array => ['label' => $status, 'nilai' => $jumlah])->values()->all()])

    <h3 class="sigap-laporan-subjudul">Umur tunggakan</h3>
    <p class="sigap-laporan-catatan">Pengaduan yang belum selesai atau ditolak, dihitung dalam hari kalender sejak masuk.</p>
    <table class="sigap-tabel-rekap">
        <tbody>
            <tr><td>Masih berjalan</td><td class="sigap-angka">{{ $p['tunggakan']['berjalan'] }}</td></tr>
            @foreach (IndikatorLaporan::UMUR_TUNGGAKAN as $hari)
                <tr><td>Lebih dari {{ $hari }} hari</td><td class="sigap-angka">{{ $p['tunggakan'][$hari] }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h3 class="sigap-laporan-subjudul">Nilai kepuasan per unit</h3>
    <table class="sigap-tabel-rekap">
        <thead><tr><th scope="col">Unit</th><th scope="col" class="sigap-angka">Rata-rata (1–5)</th><th scope="col" class="sigap-angka">Jumlah penilaian</th></tr></thead>
        <tbody>
            @forelse ($p['kepuasan'] as $unit => $nilai)
                <tr><td>{{ $unit }}</td><td class="sigap-angka">{{ RekapLaporan::angka($nilai['nilai']) }}</td><td class="sigap-angka">{{ $nilai['jumlah'] }}</td></tr>
            @empty
                <tr><td colspan="3" class="sigap-kosong">Belum ada penilaian pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>
@endif

@if ($w !== null)
    <h2 class="sigap-laporan-judul">WBS</h2>
    <p class="sigap-laporan-catatan">Hanya jumlah. Angka di bawah {{ $minimal }}, termasuk rata-rata dan persentase yang dasarnya kurang dari {{ $minimal }} laporan, tampil "&lt; {{ $minimal }}" dan tidak dijumlahkan.</p>

    <table class="sigap-tabel-rekap">
        <tbody>
            <tr><td>Layak investigasi</td><td class="sigap-angka">{{ RekapLaporan::teksWbs($w['layak']) }}</td></tr>
            <tr><td>Tidak layak</td><td class="sigap-angka">{{ RekapLaporan::teksWbs($w['tidak_layak']) }}</td></tr>
            <tr><td>Rata-rata lama telaah (hari kerja)</td><td class="sigap-angka">{{ RekapLaporan::teksWbs($w['lama_telaah_hari']) }}</td></tr>
            <tr><td>Rata-rata lama investigasi (hari kerja)</td><td class="sigap-angka">{{ RekapLaporan::teksWbs($w['lama_investigasi_hari']) }}</td></tr>
            <tr><td>Perpanjangan investigasi</td><td class="sigap-angka">{{ RekapLaporan::teksWbs($w['perpanjangan']) }}</td></tr>
            <tr><td>Rekomendasi yang sudah ditindaklanjuti</td><td class="sigap-angka">{{ $w['ditindaklanjuti_persen'] === null ? '< '.$minimal : RekapLaporan::persen($w['ditindaklanjuti_persen']) }}</td></tr>
            <tr><td>Pengaduan yang dipindah ke WBS</td><td class="sigap-angka">{{ RekapLaporan::teksWbs($w['pindah_ke_wbs']) }}</td></tr>
        </tbody>
    </table>

    <h3 class="sigap-laporan-subjudul">WBS per jenis pelanggaran pada periode ini</h3>
    @include('laporan.batang', ['baris' => $w['per_jenis']])

    <h3 class="sigap-laporan-subjudul">WBS per jenis per triwulan {{ $w['tahun'] }}</h3>
    @include('filament.rekap.tabel-wbs', ['baris' => $w['per_triwulan'], 'minimal' => $minimal])
@endif
