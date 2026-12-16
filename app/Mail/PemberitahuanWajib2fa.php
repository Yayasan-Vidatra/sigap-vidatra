<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Pemberitahuan kepada pemilik akun saat 2FA akunnya diwajibkan atau tidak lagi diwajibkan (US-26, keputusan 16-12).
 */
class PemberitahuanWajib2fa extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public bool $wajib, public string $dasar, public string $tautan)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->wajib
            ? '2FA akun SIGAP Vidatra Anda kini wajib'
            : '2FA akun SIGAP Vidatra Anda tidak lagi wajib');
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.pemberitahuan-wajib-2fa',
            with: [
                'kalimat' => $this->wajib
                    ? 'Akun Anda kini wajib memakai aplikasi autentikator (2FA). Pasang 2FA saat login berikutnya.'
                    : 'Akun Anda tidak lagi wajib memakai aplikasi autentikator (2FA). Pemasangan 2FA lama sudah dihapus, '
                        .'sehingga akun cukup dibuka dengan kata sandi atau akun Google. Jaga kerahasiaan kata sandi Anda.',
                'dasar' => $this->dasar,
                'tautan' => $this->tautan,
            ],
        );
    }
}
