<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Advisor\RecommendationClickRequest;
use App\Http\Requests\Advisor\SendMessageRequest;
use App\Http\Resources\Formats;
use App\Services\Advisor\AdvisorService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Proces 3.0 – doradca filmowy AI (publiczny: goście i klienci; FR-AI-01…06). Kontroler nie zna użytkownika,
 * więc żadne dane konta nie mogą trafić do dostawcy AI (NFR-DAN-04).
 */
class AdvisorController extends Controller
{
    public function __construct(private readonly AdvisorService $advisor) {}

    /** POST /api/advisor/sessions – 201 nowa rozmowa z informacją o AI i zasadach przetwarzania (FR-AI-01). */
    public function open(): JsonResponse
    {
        $record = $this->advisor->open();

        return response()->json(['data' => [
            'sessionId' => $record['id'],
            'expiresAt' => Formats::dateTime(CarbonImmutable::createFromTimestamp($record['expiresAt'])),
            'notice' => AdvisorService::NOTICE,
            'greeting' => AdvisorService::GREETING,
            'messages' => [],
        ]], 201);
    }

    /** GET /api/advisor/sessions/{sessionId} – historia rozmowy (np. po odświeżeniu strony); 404 po wygaśnięciu. */
    public function show(string $sessionId): JsonResponse
    {
        $record = $this->advisor->conversation($sessionId);

        return response()->json(['data' => [
            'sessionId' => $record['id'],
            'expiresAt' => Formats::dateTime(CarbonImmutable::createFromTimestamp($record['expiresAt'])),
            'messages' => $record['messages'],
        ]]);
    }

    /** DELETE /api/advisor/sessions/{sessionId} – reset rozmowy (FR-AI-06). */
    public function reset(string $sessionId): JsonResponse
    {
        $this->advisor->reset($sessionId);

        return response()->json(['message' => 'Rozmowa została zresetowana.']);
    }

    /**
     * POST /api/advisor/sessions/{sessionId}/messages – odpowiedź strumieniowana jako Server-Sent Events (NFR-WYD-07).
     * Błędy sprzed startu strumienia (404, 409, 422, 429, 503) to zwykły JSON; awaria w trakcie kończy strumień zdarzeniem `error`.
     */
    public function message(SendMessageRequest $request, string $sessionId): StreamedResponse
    {
        $reply = $this->advisor->reply($sessionId, $request->validated('message'));

        return response()->stream(function () use ($reply) {
            foreach ($reply->events() as [$event, $data]) {
                echo 'event: '.$event."\n".'data: '.json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
                if (connection_aborted()) {
                    return;   // klient się rozłączył: generator zwolni blokadę rozmowy
                }
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** POST /api/advisor/sessions/{sessionId}/clicks – kliknięcie rekomendacji z tej rozmowy (zdarzenie „kliknięcie_ai”). */
    public function click(RecommendationClickRequest $request, string $sessionId): JsonResponse
    {
        $this->advisor->recordClick($sessionId, (int) $request->validated('screeningId'));

        return response()->json(['message' => 'Zapisano kliknięcie.']);
    }
}
