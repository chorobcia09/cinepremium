<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\ListTicketsRequest;
use App\Http\Resources\TicketResource;
use App\Services\Ticket\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Proces 6.0 – bilety klienta (FR-TCK-01…08). */
class TicketController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    /** GET /api/tickets?scope=active|history – „Moje bilety” (Klient). */
    public function index(ListTicketsRequest $request): AnonymousResourceCollection
    {
        return TicketResource::collection($this->tickets->listTickets(
            $request->user(),
            $request->validated('scope') ?? 'active',
            (int) ($request->validated('perPage') ?? 25),
        ));
    }

    /** GET /api/orders/{id}/tickets/pdf – plik PDF; Klient tylko własne, Administrator dowolne; 409 bez biletów. */
    public function pdf(Request $request, int $order): Response
    {
        $file = $this->tickets->pdfFor($request->user(), $order);

        return response($file['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
        ]);
    }

    /** POST /api/orders/{id}/tickets/resend – 202: ponowna wysyłka e-maila z biletami; 409 bez biletów. */
    public function resend(Request $request, int $order): JsonResponse
    {
        $delivery = $this->tickets->requestResend($request->user(), $order);

        return response()->json(['data' => [
            'deliveryId' => $delivery->id,
            'status' => $delivery->status->value,
            'statusLabel' => $delivery->status->label(),
        ]], 202);
    }
}
