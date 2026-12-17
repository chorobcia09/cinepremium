<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\ScreeningStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelScreeningRequest;
use App\Http\Requests\Admin\StoreScreeningRequest;
use App\Http\Requests\Admin\UpdateScreeningRequest;
use App\Http\Resources\ScreeningAdminResource;
use App\Services\Catalog\ScreeningAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Proces 2.0 – seanse (tylko Administrator; FR-ADM-04, Z13). */
class AdminScreeningController extends Controller
{
    public function __construct(private readonly ScreeningAdminService $screenings) {}

    /** GET /api/admin/screenings?from=&to=&hallId=&movieId=&status=&perPage= – harmonogram od najwcześniejszego. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'hallId' => ['nullable', 'integer'],
            'movieId' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(ScreeningStatus::class)],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $perPage = (int) ($filters['perPage'] ?? 50);
        unset($filters['perPage']);

        return ScreeningAdminResource::collection($this->screenings->list(array_filter($filters, fn ($v) => $v !== null), $perPage));
    }

    public function show(int $screening): ScreeningAdminResource
    {
        return ScreeningAdminResource::make($this->screenings->find($screening));
    }

    /** POST /api/admin/screenings – 201; 422 kolizja godzin z innym seansem sali (przerwa 15 min), zły czas, film zarchiwizowany. */
    public function store(StoreScreeningRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['movieId'] = (int) $data['movieId'];
        $data['hallId'] = (int) $data['hallId'];

        return ScreeningAdminResource::make($this->screenings->create($data))->response()->setStatusCode(201);
    }

    /** PUT /api/admin/screenings/{id} – 409 przy rezerwacjach (zmiana sali, filmu lub godziny), 409 dla odwołanego. */
    public function update(UpdateScreeningRequest $request, int $screening): ScreeningAdminResource
    {
        $data = $request->validated();
        foreach (['movieId', 'hallId'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = (int) $data[$key];
            }
        }

        return ScreeningAdminResource::make($this->screenings->update($screening, $data));
    }

    /** POST /api/admin/screenings/{id}/cancel {confirm} – 200; 422 bez confirm przy aktywnych zamówieniach; 409 już odwołany. */
    public function cancel(CancelScreeningRequest $request, int $screening): JsonResponse
    {
        $result = $this->screenings->cancel($screening, (bool) $request->validated('confirm'));

        return response()->json(['data' => [
            'screening' => ScreeningAdminResource::make($result['screening']),
            'ordersCancelled' => $result['ordersCancelled'],
            'refundsOrdered' => $result['refundsOrdered'],
        ]]);
    }
}
