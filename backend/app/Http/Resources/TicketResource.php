<?php

namespace App\Http\Resources;

use App\Models\Ticket;
use App\Support\TicketCodes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * bilet_PDF (6.2): ticket_code + kod_QR + order_number + title + poster_url + duration_min + Hall.name + starts_at
 * + ends_at + row_label + seat_number + zone_code (FR-TCK-03). Frontend rysuje kod QR z pola qrContent.
 * Wymaga relacji: reservation.seat, reservation.order, reservation.screening.movie, reservation.screening.hall.
 *
 * @mixin Ticket
 */
class TicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $reservation = $this->reservation;
        $screening = $reservation->screening;

        return [
            'id' => $this->id,
            'ticketCode' => $this->ticket_code,
            'qrContent' => TicketCodes::qrContent($this->ticket_code),
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'scannedAt' => Formats::dateTime($this->scanned_at),
            'orderId' => $reservation->order_id,
            'orderNumber' => $reservation->order->order_number,
            'movie' => [
                'id' => $screening->movie->id,
                'title' => $screening->movie->title,
                'posterUrl' => $screening->movie->poster_url,
                'durationMin' => $screening->movie->duration_min,
            ],
            'hall' => HallResource::make($screening->hall),
            'screeningId' => $screening->id,
            'startsAt' => Formats::dateTime($screening->starts_at),
            'endsAt' => Formats::dateTime($screening->ends_at),
            'seat' => [
                'id' => $reservation->seat->id,
                'rowLabel' => $reservation->seat->row_label,
                'seatNumber' => $reservation->seat->seat_number,
                'zoneCode' => $reservation->seat->zone_code->value,
                'zoneLabel' => $reservation->seat->zone_code->label(),
            ],
        ];
    }
}
