<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Link potwierdzenia adresu e-mail (FR-AUTH-15). Wysyłany przez kolejkę bez zapisu statusu (Z6). */
class VerifyEmailMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $firstName, public readonly string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'CinePremium – potwierdź adres e-mail');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.verify-email');
    }
}
