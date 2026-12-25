/*
 * Contoh singkat di bawah nama kategori pengaduan. Kategori dikelola di Pengaturan > Kategori (H-19); kategori yang
 * tidak ada di daftar ini tampil tanpa contoh.
 */
const CONTOH = {
    'fasilitas dan sarana': 'Lampu mati, kursi rusak, pagar berlubang',
    'layanan administrasi': 'Surat, pembayaran, atau data siswa yang tertunda',
    kebersihan: 'Toilet, kelas, kantin, dan halaman',
    'jadwal kegiatan': 'Perubahan mendadak atau jadwal yang bentrok',
    'komunikasi guru dan orang tua': 'Pesan yang tidak dijawab, informasi tidak sampai',
    lainnya: 'Layanan sekolah yang tidak ada di daftar ini',
};

export function contohKategori(nama) {
    return CONTOH[nama.trim().toLowerCase()] ?? null;
}
