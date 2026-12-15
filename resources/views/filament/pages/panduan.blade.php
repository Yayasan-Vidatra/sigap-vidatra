<x-filament-panels::page>
    <x-filament::section id="metadata-ekspor" heading="Membaca metadata berkas ekspor">
        <div class="sigap-panduan">
            <p>Setiap berkas dari tombol <strong>Ekspor Excel</strong> menyimpan tanda di properti berkas: nama pengekspor
                (Pembuat dan Terakhir diubah oleh), waktu ekspor, nama tabel (Judul), filter yang dipakai, jumlah baris,
                dan <strong>ID log audit</strong>. Isi tabelnya sendiri tidak berubah. Nama berkas berbentuk
                <code>sigap-&lt;tabel&gt;-&lt;tanggal-jam&gt;.xlsx</code> dan tidak memuat nama orang.</p>

            <h3>Microsoft Excel</h3>
            <ol>
                <li>Buka berkas, lalu pilih <strong>File &gt; Info</strong>. Judul dan Pembuat tampil di bagian Properti di sebelah kanan.</li>
                <li>Pilih <strong>Properti &gt; Properti Lanjutan</strong>. Tab <em>Ringkasan</em> memuat Kata kunci dan Komentar
                    (filter, jumlah baris, waktu ekspor WITA, ID log audit).</li>
                <li>Tab <em>Kustom</em> memuat isian Filter, Jumlah baris, Waktu ekspor, dan ID log audit.</li>
            </ol>

            <h3>LibreOffice Calc</h3>
            <ol>
                <li>Buka berkas, lalu pilih <strong>File &gt; Properti</strong>.</li>
                <li>Tab <em>Umum</em> memuat waktu dibuat dan diubah, tab <em>Deskripsi</em> memuat Judul, Kata kunci, dan Komentar.</li>
                <li>Tab <em>Properti Kustom</em> memuat Filter, Jumlah baris, Waktu ekspor, dan ID log audit.</li>
            </ol>

            <h3>Google Sheets</h3>
            <ol>
                <li>Unggah berkas ke Google Drive, klik kanan berkas, lalu pilih <strong>Info berkas &gt; Detail</strong>.</li>
                <li>Google Drive hanya menampilkan sebagian properti. Bila ID log audit tidak terlihat, buka berkas asli
                    (bukan salinan Google Sheets) di Excel atau LibreOffice.</li>
            </ol>

            <h3>Mencocokkan ID log audit</h3>
            <ol>
                <li>Pemegang akses Log Audit membuka menu <strong>Log Audit</strong>, lalu mengetik ID dari properti berkas
                    di kotak pencarian, atau memilih filter aksi <em>Mengekspor tabel ke Excel</em>.</li>
                <li>Baris yang cocok memuat pengguna, waktu, dan objek berbentuk
                    <code>ekspor:&lt;tabel&gt;:&lt;jumlah&gt; baris:&lt;filter&gt;</code>.</li>
                <li>Berkas asli bila pengguna, waktu, tabel, jumlah baris, dan filternya sama dengan properti berkas. Bila ID
                    tidak ada atau isinya berbeda, berkas itu bukan hasil ekspor SIGAP atau propertinya sudah diubah.</li>
            </ol>
            <p>Unduhan PDF di halaman Laporan mencantumkan nama pencetak dan tanggal cetak di kepala halaman, dan tercatat di
                Log Audit sebagai <em>Mengekspor rekap</em>.</p>
        </div>
    </x-filament::section>
</x-filament-panels::page>
