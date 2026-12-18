<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Powiadomienie o odwołaniu seansu (FR-ADM-04). Bez zapisu statusu (Z6). */
class ScreeningCancelledMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $firstName,
        public readonly string $orderNumber,
        public readonly string $movieTitle,
        public readonly string $startsAtLocal,
        public readonly bool $refundOrdered,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'CinePremium – odwołanie seansu „'.$this->movieTitle.'”');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.screening-cancelled');
    }
}
