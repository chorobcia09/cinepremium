<?php

namespace App\Http\Controllers\Api;

use App\Enums\AnalyticsEventType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\RecordVisitRequest;
use App\Services\Analytics\AnalyticsService;
use Illuminate\Http\Response;

/** Proces 7.0 – zdarzenia z frontu (F41 wizyta). Pozostałe zdarzenia zapisuje serwer. */
class AnalyticsController extends Controller
{
    public function __construct(private readonly AnalyticsService $analytics) {}

    /** POST /api/analytics/events */
    public function store(RecordVisitRequest $request): Response
    {
        $this->analytics->record(AnalyticsEventType::Visit, $request->header('X-Analytics-Session'), $request->validated('durationSec'));

        return response()->noContent();
    }
}
