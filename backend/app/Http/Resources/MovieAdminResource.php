<?php

namespace App\Http\Resources;

use App\Models\Movie;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Film w panelu: karta filmu + isActive (archiwum) i liczba seansów (withCount('screenings')).
 *
 * @mixin Movie
 */
class MovieAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return MovieResource::make($this->resource)->toArray($request) + [
            'isActive' => $this->is_active,
            'screeningCount' => (int) $this->screenings_count,
        ];
    }
}
