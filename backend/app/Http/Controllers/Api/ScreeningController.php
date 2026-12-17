<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ScreeningResource;
use App\Http\Resources\SeatPlanResource;
use App\Services\Catalog\HallService;

/** Proces 2.0 – seans i plan sali (publiczne, FR-SEAT-06). */
class ScreeningController extends Controller
{
    public function __construct(private readonly HallService $halls) {}

    /** GET /api/screenings/{screening} */
    public function show(int $screening): ScreeningResource
    {
        return ScreeningResource::make($this->halls->screening($screening));
    }

    /** GET /api/screenings/{screening}/seats (5.3; FR-SEAT-01…05). */
    public function seats(int $screening): SeatPlanResource
    {
        return SeatPlanResource::make($this->halls->seatPlan($screening));
    }
}
