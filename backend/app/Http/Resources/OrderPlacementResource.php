<?php

namespace App\Http\Resources;

use App\Services\Reservation\OrderPlacement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * potwierdzenie_zamówienia + link_płatności albo komunikat_błędu (F18.3, F25.1).
 * Przy chwilowym błędzie bramki paymentUrl = null, a paymentError zawiera komunikat (FR-RES-09).
 *
 * @property OrderPlacement $resource
 */
class OrderPlacementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'order' => OrderResource::make($this->resource->order),
            'paymentUrl' => $this->resource->paymentUrl,
            'paymentError' => $this->resource->paymentError,
        ];
    }
}
