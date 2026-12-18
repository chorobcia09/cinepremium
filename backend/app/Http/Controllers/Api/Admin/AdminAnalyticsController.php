<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\KpiRequest;
use App\Http\Requests\Admin\UpsertBoxOfficeReportRequest;
use App\Http\Resources\BoxOfficeReportResource;
use App\Services\Analytics\AnalyticsService;
use App\Services\Analytics\BoxOfficeReportService;
use App\Support\CinemaClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Proces 7.0 – raport kasowy (FR-ADM-08) i pulpit KPI (FR-ADM-07); tylko Administrator. */
class AdminAnalyticsController extends Controller
{
    public function __construct(private readonly AnalyticsService $analytics, private readonly BoxOfficeReportService $reports) {}

    /** GET /api/admin/box-office-reports?from=&to= */
    public function index(KpiRequest $request): AnonymousResourceCollection
    {
        return BoxOfficeReportResource::collection($this->reports->list(
            $request->validated('from') ? CarbonImmutable::parse($request->validated('from')) : null,
            $request->validated('to') ? CarbonImmutable::parse($request->validated('to')) : null,
        ));
    }

    /** GET /api/admin/box-office-reports/{date} */
    public function show(string $date): BoxOfficeReportResource
    {
        $this->assertDate($date);

        return BoxOfficeReportResource::make($this->reports->find($date) ?? throw new ApiException(404, 'Raport kasowy nie został znaleziony.'));
    }

    /** PUT /api/admin/box-office-reports/{date} – utworzenie (201) albo poprawa (200); jeden raport na datę (Z8). */
    public function upsert(UpsertBoxOfficeReportRequest $request, string $date): JsonResponse
    {
        $this->assertDate($date);
        $result = $this->reports->upsert($request->user(), $date, (int) $request->validated('ticketCount'), (string) $request->validated('revenuePln'));

        return BoxOfficeReportResource::make($result['report'])->response()->setStatusCode($result['created'] ? 201 : 200);
    }

    /** GET /api/admin/kpi?from=&to= – domyślnie ostatnie 30 dni (dni kina). */
    public function kpi(KpiRequest $request): JsonResponse
    {
        $today = CarbonImmutable::parse(CinemaClock::today());
        $to = $request->validated('to') ? CarbonImmutable::parse($request->validated('to')) : $today;
        $from = $request->validated('from') ? CarbonImmutable::parse($request->validated('from')) : $to->subDays(29);
        if ($from->diffInDays($to) > 366) {
            throw new ApiException(422, 'Okres nie może być dłuższy niż 366 dni.', ['to' => ['Okres nie może być dłuższy niż 366 dni.']]);
        }

        return response()->json(['data' => $this->analytics->kpi($from, $to)]);
    }

    private function assertDate(string $date): void
    {
        $valid = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        if (! $valid) {
            throw new ApiException(404, 'Raport kasowy nie został znaleziony.');
        }
    }
}
