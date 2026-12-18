<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\VerifyTicketRequest;
use App\Http\Resources\Formats;
use App\Models\Screening;
use App\Services\Ticket\EntryControlService;
use App\Services\Ticket\VerificationOutcome;
use Illuminate\Http\JsonResponse;

/** Proces 6.0 – skaner obsługi wejścia (tylko rola Obsługa wejścia, FR-TCK-09, NFR-BEZ-07). */
class EntryController extends Controller
{
    public function __construct(private readonly EntryControlService $entry) {}

    /** GET /api/entry/screenings – lista_seansów: dzisiejsze seanse (czas Europe/Warsaw). */
    public function screenings(): JsonResponse
    {
        return response()->json(['data' => $this->entry->todaysScreenings()->map(fn (Screening $s) => [
            'id' => $s->id,
            'movieTitle' => $s->movie->title,
            'hall' => ['id' => $s->hall->id, 'name' => $s->hall->name],
            'startsAt' => Formats::dateTime($s->starts_at),
            'endsAt' => Formats::dateTime($s->ends_at),
        ])->values()]);
    }

    /** POST /api/entry/verify – 200 {result: valid|used|invalid}; nie zmienia stanu biletu. */
    public function verify(VerifyTicketRequest $request): JsonResponse
    {
        return $this->respond($this->entry->verify((int) $request->validated('screeningId'), $request->validated('code')));
    }

    /** POST /api/entry/admit – potwierdzenie wejścia: bilet → Wykorzystany; przy wyścigu wynik „used”. */
    public function admit(VerifyTicketRequest $request): JsonResponse
    {
        return $this->respond($this->entry->admit((int) $request->validated('screeningId'), $request->validated('code')));
    }

    private function respond(VerificationOutcome $outcome): JsonResponse
    {
        $seat = $outcome->ticket?->reservation->seat;

        return response()->json(['data' => [
            'result' => $outcome->result->value,
            'label' => $outcome->result->label(),
            'ticketCode' => $outcome->ticket?->ticket_code,
            'seat' => $seat === null ? null : [
                'rowLabel' => $seat->row_label,
                'seatNumber' => $seat->seat_number,
                'zoneCode' => $seat->zone_code->value,
                'zoneLabel' => $seat->zone_code->label(),
            ],
            'scannedAt' => Formats::dateTime($outcome->scannedAt),
        ]]);
    }
}
