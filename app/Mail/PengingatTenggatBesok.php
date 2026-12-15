<?php

namespace App\Mail;

use App\Services\WaktuLokal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Surel ringkas pengingat H-1 tenggat (KirimPengingatTenggatBesok): satu surel per penerima berisi daftar laporan yang
 * tenggatnya besok. Hanya jenis, rujukan (kode pengaduan atau nomor laporan WBS di panel), dan tautan panel; tanpa isi
 * laporan, nama pelapor, atau nama terlapor.
 */
class PengingatTenggatBesok extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array{jenis: string, rujukan: string, tautan: string}>  $butir
     */
    public function __construct(public array $butir, public string $tanggal)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Pengingat: '.count($this->butir).' laporan bertenggat '.$this->tanggalTampil());
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.pengingat-tenggat-besok',
            with: ['butir' => $this->butir, 'tanggal' => $this->tanggalTampil()],
        );
    }

    private function tanggalTampil(): string
    {
        return WaktuLokal::awalHari($this->tanggal)->setTimezone(WaktuLokal::zona())->locale('id')->translatedFormat('l, d F Y');
    }
}
