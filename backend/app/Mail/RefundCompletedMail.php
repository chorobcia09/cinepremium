<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Potwierdzenie wykonania zwrotu (FR-PAY-08). Bez zapisu statusu (Z6). */
class RefundCompletedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $firstName, public readonly string $orderNumber, public readonly string $amountPln)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'CinePremium – zwrot środków za zamówienie '.$this->orderNumber);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.refund-completed');
    }
}
