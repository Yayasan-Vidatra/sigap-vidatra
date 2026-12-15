<?php

namespace App\Models;

use App\Enums\JenisLaporan;
use Database\Factories\PengaturanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan berbentuk kunci–nilai untuk teks halaman publik dan berkas jaminan kerahasiaan (aturan proyek
 * no. 7). Dikelola Super Admin lewat Pengaturan > Konten Publik (H-19) dan dicatat PengelolaKontenPublik.
 */
#[Table('pengaturan')]
#[Fillable(['kunci', 'nilai'])]
class Pengaturan extends Model
{
    /** @use HasFactory<PengaturanFactory> */
    use HasFactory;

    public const CREATED_AT = 'dibuat_pada';

    public const UPDATED_AT = 'diperbarui_pada';

    /** Path berkas PDF jaminan kerahasiaan WBS di disk privat "local" (H-03). */
    public const WBS_BERKAS_JAMINAN = 'wbs.berkas_jaminan_kerahasiaan';

    /** Saluran alternatif WBS (F-03, H-03). */
    public const WBS_SALURAN_SUREL = 'wbs.saluran_surel';

    public const WBS_SALURAN_TELEPON = 'wbs.saluran_telepon';

    public const WBS_SALURAN_SURAT = 'wbs.saluran_surat';

    /** Kontak bantuan formulir (revisi 20-11): tampil di Formulir Pengaduan dan halaman WBS. */
    public const BANTUAN_NAMA = 'bantuan.nama';

    public const BANTUAN_WA = 'bantuan.wa';

    public const BANTUAN_SUREL = 'bantuan.surel';

    public const BANTUAN_JAM = 'bantuan.jam_layanan';

    /** Surel tujuan berbagi akses Google Drive untuk bukti pengaduan (F-04, revisi 20-11). WBS memakai WBS_SALURAN_SUREL. */
    public const PENGADUAN_SUREL_DRIVE = 'pengaduan.surel_berbagi_drive';

    /** Tanya jawab H-08 (/faq): JSON daftar {pertanyaan, jawaban}. */
    public const PUBLIK_FAQ = 'publik.faq';

    /** Kebijakan Privasi H-08 (/privasi): JSON daftar {judul, isi}. */
    public const PUBLIK_PRIVASI = 'publik.privasi';

    /**
     * Nilai pengaturan, atau null bila belum diisi atau kosong.
     */
    public static function nilai(string $kunci): ?string
    {
        $nilai = self::query()->where('kunci', $kunci)->value('nilai');

        return is_string($nilai) && trim($nilai) !== '' ? trim($nilai) : null;
    }

    /**
     * Butir "bagikan akses" di peringatan tautan Google Drive (F-04): menyebut surel tujuan dari Pengaturan (Pengaduan:
     * PENGADUAN_SUREL_DRIVE, WBS: WBS_SALURAN_SUREL), atau teks cadangan bila belum diisi.
     */
    public static function teksBerbagiDrive(JenisLaporan $jenis): string
    {
        $surel = self::nilai($jenis === JenisLaporan::Wbs ? self::WBS_SALURAN_SUREL : self::PENGADUAN_SUREL_DRIVE);

        return $surel === null
            ? 'Bagikan akses hanya ke surel yang diberikan petugas, bukan "siapa saja yang memiliki tautan".'
            : "Bagikan akses ke surel petugas {$surel}, bukan \"siapa saja yang memiliki tautan\".";
    }

    /**
     * Kontak bantuan formulir untuk halaman publik, atau null bila belum diisi. Nomor WhatsApp diubah ke tautan wa.me
     * (awalan 0 menjadi 62); tidak ada widget atau skrip pihak ketiga.
     *
     * @return array{nama: string|null, wa: string|null, tautanWa: string|null, surel: string|null, jam: string|null}|null
     */
    public static function kontakBantuan(): ?array
    {
        $wa = self::nilai(self::BANTUAN_WA);
        $angka = preg_replace('/\D/', '', (string) $wa);
        $angka = str_starts_with($angka, '0') ? '62'.substr($angka, 1) : $angka;

        $kontak = [
            'nama' => self::nilai(self::BANTUAN_NAMA),
            'wa' => $wa,
            'tautanWa' => $angka !== '' ? 'https://wa.me/'.$angka : null,
            'surel' => self::nilai(self::BANTUAN_SUREL),
            'jam' => self::nilai(self::BANTUAN_JAM),
        ];

        return $kontak['wa'] === null && $kontak['surel'] === null ? null : $kontak;
    }

    /**
     * Pengaturan berbentuk daftar (JSON), misalnya FAQ; daftar kosong bila belum diisi atau rusak.
     *
     * @return list<array<string, string>>
     */
    public static function daftar(string $kunci): array
    {
        $daftar = json_decode(self::nilai($kunci) ?? '[]', true);

        return is_array($daftar) ? array_values(array_filter($daftar, 'is_array')) : [];
    }
}
