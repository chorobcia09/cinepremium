<?php

namespace App\Services\Catalog;

use App\Enums\PricingZoneCode;
use App\Exceptions\ApiException;
use App\Models\PricingZone;
use Illuminate\Support\Collection;

/**
 * Proces 2.0 – cennik stref (Administrator; PSPEC 2.0: zmiana ceny strefy; FR-ADM-02, NFR-ROZ-03).
 * Zapis nie zmienia unit_price_pln istniejących rezerwacji.
 */
class PricingService
{
    /** @return Collection<int, PricingZone> w kolejności Normalny, Premium, VIP */
    public function all(): Collection
    {
        $order = array_flip(array_map(fn (PricingZoneCode $c) => $c->value, PricingZoneCode::cases()));

        return PricingZone::query()->get()->sortBy(fn (PricingZone $z) => $order[$z->zone_code->value])->values();
    }

    public function update(string $code, string $pricePln): PricingZone
    {
        $zoneCode = PricingZoneCode::tryFrom($code) ?? throw ApiException::notFound('Strefa cenowa nie została znaleziona.');

        if ((float) $pricePln <= 0) {
            throw ApiException::unprocessable('Cena musi być większa od zera.', ['pricePln' => ['Cena musi być większa od zera.']]);
        }

        $zone = PricingZone::findOrFail($zoneCode->value);
        $zone->update(['current_price_pln' => number_format((float) $pricePln, 2, '.', '')]);

        return $zone;
    }
}
