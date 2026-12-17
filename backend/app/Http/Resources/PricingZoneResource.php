<?php

namespace App\Http\Resources;

use App\Models\PricingZone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PricingZone */
class PricingZoneResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->zone_code->value,
            'label' => $this->zone_code->label(),
            'pricePln' => Formats::money($this->current_price_pln),
        ];
    }
}
