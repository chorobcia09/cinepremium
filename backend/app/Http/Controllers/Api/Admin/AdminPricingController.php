<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePricingZoneRequest;
use App\Http\Resources\PricingZoneResource;
use App\Services\Catalog\PricingService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Proces 2.0 – cennik stref (tylko Administrator; FR-ADM-02). */
class AdminPricingController extends Controller
{
    public function __construct(private readonly PricingService $pricing) {}

    /** GET /api/admin/pricing-zones */
    public function index(): AnonymousResourceCollection
    {
        return PricingZoneResource::collection($this->pricing->all());
    }

    /** PUT /api/admin/pricing-zones/{code} – nowa cena nie zmienia istniejących zamówień (NFR-ROZ-03). */
    public function update(UpdatePricingZoneRequest $request, string $code): PricingZoneResource
    {
        return PricingZoneResource::make($this->pricing->update($code, (string) $request->validated('pricePln')));
    }
}
