<?php

namespace App\Services\Lampiran;

use App\Enums\StatusPindai;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Driver "alat": ClamAV lewat clamdscan ke daemon clamd yang sudah berjalan (dipakai bersama Folder Kerja SPI), jadi
 * basis data virus tidak dimuat ulang per berkas. --fdpass mengirim deskriptor berkas lewat soket clamd, sehingga
 * clamd (pengguna clamav) bisa memindai berkas di storage/ yang hanya terbaca pengguna aplikasi. Kode keluar
 * 0 = bersih, 1 = terinfeksi, lainnya = galat (mis. clamd mati, berkas melewati batas MaxFileSize).
 */
class PemindaiClamav implements PemindaiVirus
{
    public function pindai(string $path): array
    {
        $hasil = Process::timeout(300)->run([
            (string) config('sigap.lampiran.alat.clamdscan'),
            '--fdpass',
            '--no-summary',
            '--infected',
            $path,
        ]);

        return match ($hasil->exitCode()) {
            0 => ['status' => StatusPindai::Bersih, 'keterangan' => null],
            1 => ['status' => StatusPindai::Karantina, 'keterangan' => $this->namaAncaman($hasil->output())],
            default => throw new RuntimeException('clamdscan gagal berjalan (kode '.$hasil->exitCode().'): '.trim($hasil->errorOutput())),
        };
    }

    private function namaAncaman(string $keluaran): string
    {
        return preg_match('/:\s*(.+?)\s+FOUND/', $keluaran, $cocok) === 1 ? $cocok[1] : 'terdeteksi berbahaya';
    }
}
