<?php

namespace App\Http\Resources;

use App\Models\Screening;
use App\Services\Catalog\HallService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Seans: @screening_id + starts_at + ends_at + Hall.name (lista_seansów_filmu, FR-SHW-04).
 *
 * @mixin Screening
 */
class ScreeningResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'movieId' => $this->movie_id,
            'startsAt' => Formats::dateTime($this->starts_at),
            'endsAt' => Formats::dateTime($this->ends_at),
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'bookable' => HallService::isBookable($this->resource),
            'hall' => HallResource::make($this->whenLoaded('hall')),
            'movie' => MovieResource::make($this->whenLoaded('movie')),
        ];
    }
}
