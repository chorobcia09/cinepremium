<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\PoolStatus;
use App\Enums\PricingZoneCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RenameHallRequest;
use App\Http\Requests\Admin\StoreHallRequest;
use App\Http\Requests\Admin\SyncSeatsRequest;
use App\Http\Requests\Admin\UpdateSeatRequest;
use App\Http\Resources\HallAdminResource;
use App\Http\Resources\HallDetailResource;
use App\Services\Catalog\HallLayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Proces 2.0 – sale i pula miejsc (tylko Administrator; FR-ADM-01). */
class AdminHallController extends Controller
{
    public function __construct(private readonly HallLayoutService $halls) {}

    /** GET /api/admin/halls */
    public function index(): AnonymousResourceCollection
    {
        return HallAdminResource::collection($this->halls->list());
    }

    /** GET /api/admin/halls/{id} – sala z układem i miejscami zablokowanymi przed zmianą. */
    public function show(int $hall): HallDetailResource
    {
        return HallDetailResource::make($this->halls->detail($hall));
    }

    /** POST /api/admin/halls – 201 nowa sala z układem miejsc. */
    public function store(StoreHallRequest $request): JsonResponse
    {
        $hall = $this->halls->create($request->validated('name'), $request->validated('seats'));

        return HallDetailResource::make($this->halls->detail($hall->id))->response()->setStatusCode(201);
    }

    /** PUT /api/admin/halls/{id} – zmiana nazwy sali. */
    public function update(RenameHallRequest $request, int $hall): HallDetailResource
    {
        $this->halls->rename($hall, $request->validated('name'));

        return HallDetailResource::make($this->halls->detail($hall));
    }

    /** PUT /api/admin/halls/{id}/seats – zbiorczy docelowy układ miejsc; 409 przy blokadach. */
    public function syncSeats(SyncSeatsRequest $request, int $hall): HallDetailResource
    {
        $this->halls->syncSeats($hall, $request->validated('seats'));

        return HallDetailResource::make($this->halls->detail($hall));
    }

    /** PATCH /api/admin/halls/{hall}/seats/{seat} – strefa i/lub pula jednego miejsca; 409 przy rezerwacji na przyszły seans. */
    public function updateSeat(UpdateSeatRequest $request, int $hall, int $seat): HallDetailResource
    {
        $this->halls->updateSeat(
            $hall,
            $seat,
            $request->validated('zoneCode') ? PricingZoneCode::from($request->validated('zoneCode')) : null,
            $request->validated('poolStatus') ? PoolStatus::from($request->validated('poolStatus')) : null,
        );

        return HallDetailResource::make($this->halls->detail($hall));
    }
}
