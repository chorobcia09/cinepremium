<?php

namespace App\Http\Resources;

use App\Models\Hall;
use App\Models\Seat;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Sala z układem miejsc: gridRows/gridColumns wyliczane z miejsc (2.4.6). Miejsce z `locked = true` ma rezerwację na przyszły seans,
 * więc zmiana jego puli lub strefy jest zablokowana (FR-ADM-01).
 *
 * @property array{hall: Hall, seats: Collection, lockedSeatIds: array<int, int>} $resource
 */
class HallDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $seats = $this->resource['seats'];
        $locked = array_flip($this->resource['lockedSeatIds']);

        return [
            'id' => $this->resource['hall']->id,
            'name' => $this->resource['hall']->name,
            'seatCount' => $seats->count(),
            'gridRows' => (int) $seats->max('grid_row'),
            'gridColumns' => (int) $seats->max('grid_column'),
            'seats' => $seats->map(fn (Seat $s) => [
                'id' => $s->id,
                'rowLabel' => $s->row_label,
                'seatNumber' => $s->seat_number,
                'gridRow' => $s->grid_row,
                'gridColumn' => $s->grid_column,
                'zoneCode' => $s->zone_code->value,
                'zoneLabel' => $s->zone_code->label(),
                'poolStatus' => $s->pool_status->value,
                'poolStatusLabel' => $s->pool_status->label(),
                'locked' => isset($locked[$s->id]),
            ])->values(),
        ];
    }
}
