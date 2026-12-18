<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Link resetu hasła (FR-AUTH-12). Wysyłany przez kolejkę bez zapisu statusu (Z6). */
class ResetPasswordMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $firstName, public readonly string $url, public readonly int $validMinutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'CinePremium – ustaw nowe hasło');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.reset-password');
    }
}
