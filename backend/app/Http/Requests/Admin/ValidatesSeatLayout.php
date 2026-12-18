<?php

namespace App\Http\Requests\Admin;

use App\Enums\PoolStatus;
use App\Enums\PricingZoneCode;
use App\Services\Catalog\HallLayoutService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/** Wspólna walidacja układu miejsc sali (FR-ADM-01, 2.4.4: UNIQUE(hall, rząd, numer) i UNIQUE(hall, wiersz siatki, kolumna siatki)). */
trait ValidatesSeatLayout
{
    /** @return array<string, mixed> */
    protected function seatRules(): array
    {
        return [
            'seats' => ['required', 'array', 'min:1', 'max:'.HallLayoutService::MAX_SEATS],
            'seats.*.rowLabel' => ['required', 'string', 'regex:/^[A-Za-z0-9]{1,3}$/'],
            'seats.*.seatNumber' => ['required', 'integer', 'between:1,999'],
            'seats.*.gridRow' => ['required', 'integer', 'between:1,999'],
            'seats.*.gridColumn' => ['required', 'integer', 'between:1,999'],
            'seats.*.zoneCode' => ['required', Rule::enum(PricingZoneCode::class)],
            'seats.*.poolStatus' => ['required', Rule::enum(PoolStatus::class)],
        ];
    }

    /** @return array<string, string> */
    protected function seatAttributes(): array
    {
        return [
            'seats' => 'miejsca',
            'seats.*.rowLabel' => 'rząd',
            'seats.*.seatNumber' => 'numer miejsca',
            'seats.*.gridRow' => 'wiersz siatki',
            'seats.*.gridColumn' => 'kolumna siatki',
            'seats.*.zoneCode' => 'strefa',
            'seats.*.poolStatus' => 'pula',
        ];
    }

    /** Oznaczenia rzędów traktujemy bez rozróżniania wielkości liter (A = a). */
    protected function normalizeRowLabels(): void
    {
        $seats = $this->input('seats');
        if (is_array($seats)) {
            $this->merge(['seats' => array_map(
                fn ($seat) => is_array($seat) && isset($seat['rowLabel']) && is_string($seat['rowLabel'])
                    ? ['rowLabel' => strtoupper(trim($seat['rowLabel']))] + $seat
                    : $seat,
                $seats,
            )]);
        }
    }

    /** Powtórzone miejsce (rząd + numer) lub powtórzona komórka siatki w jednym układzie. */
    protected function rejectDuplicateSeats(Validator $validator): void
    {
        $seats = $this->input('seats');
        if (! is_array($seats) || $validator->errors()->isNotEmpty()) {
            return;
        }

        $identities = [];
        $cells = [];
        foreach ($seats as $i => $seat) {
            $identity = $seat['rowLabel'].'|'.$seat['seatNumber'];
            $cell = $seat['gridRow'].'|'.$seat['gridColumn'];
            if (isset($identities[$identity])) {
                $validator->errors()->add("seats.{$i}.seatNumber", "Miejsce {$seat['rowLabel']}{$seat['seatNumber']} występuje w układzie więcej niż raz.");
            }
            if (isset($cells[$cell])) {
                $validator->errors()->add("seats.{$i}.gridColumn", "Pozycja (wiersz {$seat['gridRow']}, kolumna {$seat['gridColumn']}) jest zajęta przez inne miejsce.");
            }
            $identities[$identity] = true;
            $cells[$cell] = true;
        }
    }
}
