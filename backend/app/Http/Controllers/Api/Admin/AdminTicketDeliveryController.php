<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\DeliveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\DeliveryStatusResource;
use App\Services\Ticket\TicketService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Proces 6.0 – STATUS WYSYŁEK (tylko Administrator, FR-ADM-05). */
class AdminTicketDeliveryController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    /** GET /api/admin/ticket-deliveries?status=pending|sent|error&perPage= */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::enum(DeliveryStatus::class)],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return DeliveryStatusResource::collection($this->tickets->deliveryStatuses(
            isset($data['status']) ? DeliveryStatus::from($data['status']) : null,
            (int) ($data['perPage'] ?? 25),
        ));
    }
}
