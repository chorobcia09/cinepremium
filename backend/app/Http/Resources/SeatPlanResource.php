<?php

namespace App\Http\Resources;

use App\Models\PricingZone;
use App\Models\Screening;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * plan_sali (6.2): @screening_id + Hall.name + 1{miejsce_planu};
 * miejsce_planu: @seat_id + row_label + seat_number + grid_row + grid_column + zone_code + current_price_pln + dostępność.
 * Wymiary siatki (gridRows, gridColumns) są wyliczane z rekordów Seat (2.4.6).
 *
 * @property array{screening: Screening, seats: Collection, zones: Collection, bookable: bool} $resource
 */
class SeatPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $screening = $this->resource['screening'];
        $seats = $this->resource['seats'];

        return [
            'screening' => ScreeningResource::make($screening),
            'hall' => HallResource::make($screening->hall),
            'bookable' => $this->resource['bookable'],
            'gridRows' => (int) $seats->max(fn (array $s) => $s['seat']->grid_row),
            'gridColumns' => (int) $seats->max(fn (array $s) => $s['seat']->grid_column),
            'zones' => $this->resource['zones']->map(fn (PricingZone $z) => [
                'code' => $z->zone_code->value,
                'label' => $z->zone_code->label(),
                'pricePln' => Formats::money($z->current_price_pln),
            ])->values(),
            'seats' => $seats->map(fn (array $s) => [
                'id' => $s['seat']->id,
                'rowLabel' => $s['seat']->row_label,
                'seatNumber' => $s['seat']->seat_number,
                'gridRow' => $s['seat']->grid_row,
                'gridColumn' => $s['seat']->grid_column,
                'zoneCode' => $s['seat']->zone_code->value,
                'zoneLabel' => $s['seat']->zone_code->label(),
                'pricePln' => Formats::money($s['price']),
                'availability' => $s['availability']->value,
                'availabilityLabel' => $s['availability']->label(),
            ])->values(),
        ];
    }
}
