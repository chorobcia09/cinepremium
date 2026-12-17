<?php

namespace App\Mail;

use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * E-mail z biletami (FR-TCK-06, FR-TCK-07): załącznik PDF i podsumowanie zakupu w treści.
 * Nie jest kolejkowany jako osobne zadanie: wysyła go zadanie WYSYŁKA, które zapisuje wynik
 * (przyjęcie wiadomości przez serwer pocztowy) w TicketDelivery (Z6, NFR-NIE-08).
 */
class TicketsMail extends Mailable
{
    /**
     * @param  list<array{rowLabel: string, seatNumber: int, zone: string}>  $seats
     */
    public function __construct(
        public readonly string $firstName,
        public readonly string $orderNumber,
        public readonly string $movieTitle,
        public readonly string $startsAtLocal,
        public readonly string $hallName,
        public readonly array $seats,
        public readonly string $pdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'CinePremium – Twoje bilety (zamówienie '.$this->orderNumber.')');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.tickets');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdf, 'bilety-'.$this->orderNumber.'.pdf')->withMime('application/pdf'),
        ];
    }
}
