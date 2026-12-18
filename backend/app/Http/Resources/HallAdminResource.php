<?php

namespace App\Http\Resources;

use App\Models\Hall;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Sala na liście w panelu (nazwa i liczba miejsc). Wymaga withCount('seats').
 *
 * @mixin Hall
 */
class HallAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'seatCount' => (int) $this->seats_count];
    }
}
