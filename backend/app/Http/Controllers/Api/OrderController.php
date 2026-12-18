<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\PlaceOrderRequest;
use App\Http\Resources\OrderPlacementResource;
use App\Http\Resources\OrderResource;
use App\Services\Reservation\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Proces 4.0 – zamówienia klienta (5.3; tylko rola Klient). */
class OrderController extends Controller
{
    public function __construct(private readonly ReservationService $reservations) {}

    /** POST /api/orders – 201 zamówienie + link płatności albo błąd rejestracji; 404, 409, 422, 500 (5.3). */
    public function store(PlaceOrderRequest $request): JsonResponse
    {
        $placement = $this->reservations->placeOrder(
            $request->user(),
            (int) $request->validated('screeningId'),
            array_map('intval', $request->validated('seatIds')),
        );

        return OrderPlacementResource::make($placement)->response()->setStatusCode(201);
    }

    /** GET /api/orders – 200 lista_zamówień tylko własnych (FR-RES-12, NFR-BEZ-07). */
    public function index(Request $request): AnonymousResourceCollection
    {
        return OrderResource::collection($this->reservations->listOrders($request->user()));
    }

    /** GET /api/orders/{id} – wynik płatności dla strony powrotu (FR-PAY-07); 403 cudze. */
    public function show(Request $request, int $order): OrderResource
    {
        return OrderResource::make($this->reservations->showOrder($request->user(), $order));
    }

    /** POST /api/orders/{id}/payments – 201 nowy link płatności; 409 po 15 minutach albo zły status; 403 cudze. */
    public function retryPayment(Request $request, int $order): JsonResponse
    {
        return OrderPlacementResource::make($this->reservations->retryPayment($request->user(), $order))
            ->response()
            ->setStatusCode(201);
    }

    /** POST /api/orders/{id}/cancel – 200 wynik_anulowania; 409 niedozwolone; 403 cudze. */
    public function cancel(Request $request, int $order): JsonResponse
    {
        $cancelled = $this->reservations->cancelOrder($request->user(), $order);

        return response()->json(['data' => [
            'orderNumber' => $cancelled->order_number,
            'status' => $cancelled->status->value,
            'statusLabel' => $cancelled->status->label(),
        ]]);
    }
}
