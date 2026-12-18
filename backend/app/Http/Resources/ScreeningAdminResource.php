<?php

namespace App\Http\Resources;

use App\Models\Screening;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Seans w panelu. Wymaga relacji movie, hall i liczników reserved_seat_count, active_order_count.
 * canChangeSchedule = false, gdy seans ma rezerwacje (zmiana sali, filmu i godziny jest zablokowana) albo jest odwołany.
 *
 * @mixin Screening
 */
class ScreeningAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'movie' => ['id' => $this->movie->id, 'title' => $this->movie->title, 'durationMin' => $this->movie->duration_min],
            'hall' => HallResource::make($this->hall),
            'startsAt' => Formats::dateTime($this->starts_at),
            'endsAt' => Formats::dateTime($this->ends_at),
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'reservedSeatCount' => (int) $this->reserved_seat_count,
            'activeOrderCount' => (int) $this->active_order_count,
            'canChangeSchedule' => $this->status->value === 'scheduled' && (int) $this->reserved_seat_count === 0,
        ];
    }
}
