<?php

namespace App\Services\Advisor;

use App\Contracts\Llm\LlmChunk;
use App\Contracts\Llm\LlmRequest;
use App\Contracts\LlmClient;
use App\Events\AdvisorChatOpened;
use App\Events\AdvisorRecommendationClicked;
use App\Exceptions\ApiException;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Proces 3.0 – doradca filmowy AI (PSPEC 3.0: OTWARCIE CZATU, WIADOMOŚĆ, KLIKNIĘCIE REKOMENDACJI, RESET ROZMOWY;
 * FR-AI-01…06, NFR-WYD-07, NFR-NIE-07, NFR-BEZ-10, NFR-DAN-04, Z9). Serwis nie zna użytkownika: dostępny dla gości i klientów.
 */
class AdvisorService
{
    public const NOT_FOUND = 'Rozmowa wygasła lub nie istnieje. Rozpocznij nową.';

    public const BUSY = 'Poprzednia wiadomość jest jeszcze przetwarzana. Poczekaj na odpowiedź.';

    /** NFR-NIE-07: komunikat i odesłanie do wyszukiwarki repertuaru; zakup działa bez zakłóceń. */
    public const UNAVAILABLE = 'Doradca AI jest chwilowo niedostępny. Skorzystaj z wyszukiwarki repertuaru.';

    /** @var array{fallback: array{type: string, path: string}} */
    public const FALLBACK = ['fallback' => ['type' => 'search', 'path' => '/api/movies']];

    /** FR-AI-01 oraz NFR-DAN-02: informacja na starcie rozmowy. */
    public const NOTICE = 'Rozmawiasz ze sztuczną inteligencją, a nie z pracownikiem kina. Treść Twoich pytań jest przekazywana zewnętrznemu dostawcy modelu AI bez danych identyfikujących Cię (imię, nazwisko, e-mail). Nie podawaj danych osobowych. Historia rozmowy jest usuwana po 24 godzinach lub po zresetowaniu rozmowy. Doradca odpowiada tylko na pytania o filmy i ofertę kina.';

    public const GREETING = 'Cześć! Jestem doradcą filmowym CinePremium. Powiedz, na co masz ochotę, a podpowiem seans z aktualnego repertuaru.';

    public function __construct(
        private readonly ConversationStore $store,
        private readonly RepertoireProvider $repertoire,
        private readonly LlmClient $llm,
    ) {}

    /**
     * OTWARCIE CZATU: nowa rozmowa, informacja o AI i zasadach przetwarzania (FR-AI-01), zdarzenie „otwarcie_ai” (F17).
     *
     * @return array{id: string, expiresAt: int, messages: list<array<string, mixed>>}
     */
    public function open(): array
    {
        $record = $this->store->create();
        AdvisorChatOpened::dispatch($record['id']);

        return $record;
    }

    /** @return array{id: string, expiresAt: int, messages: list<array<string, mixed>>} */
    public function conversation(string $sessionId): array
    {
        return $this->store->find($sessionId) ?? throw ApiException::notFound(self::NOT_FOUND);
    }

    /** RESET ROZMOWY: usuwa historię, identyfikator rozmowy pozostaje ważny do końca 24 h (FR-AI-06). */
    public function reset(string $sessionId): void
    {
        $record = $this->conversation($sessionId);
        $record['messages'] = [];
        $this->store->save($record);
    }

    /**
     * KLIKNIĘCIE REKOMENDACJI: zdarzenie „kliknięcie_ai” (F17). Liczymy tylko kliknięcia w rekomendacje z tej rozmowy,
     * żeby nie zawyżać wskaźnika skuteczności doradcy (FR-ADM-07).
     */
    public function recordClick(string $sessionId, int $screeningId): void
    {
        $record = $this->conversation($sessionId);

        $recommended = collect($record['messages'])
            ->flatMap(fn (array $m) => $m['recommendations'] ?? [])
            ->contains(fn (array $r) => $r['screeningId'] === $screeningId);
        if (! $recommended) {
            throw ApiException::unprocessable('Ta rekomendacja nie pochodzi z tej rozmowy.', ['screeningId' => ['Ta rekomendacja nie pochodzi z tej rozmowy.']]);
        }

        AdvisorRecommendationClicked::dispatch($sessionId, $screeningId);
    }

    /**
     * WIADOMOŚĆ: zapytanie_do_AI = instrukcja_systemowa + aktualny_repertuar + historia sesji. Limit 20 wiadomości na minutę
     * na rozmowę egzekwuje middleware (NFR-BEZ-10). Blokada rozmowy chroni historię przed równoległymi wiadomościami.
     * Awaria dostawcy przed pierwszym fragmentem rzuca 503 z odesłaniem do wyszukiwarki (NFR-NIE-07); w historii
     * wiadomość i odpowiedź zapisujemy dopiero po udanym zakończeniu, więc ponowienie nie dubluje wpisów.
     */
    public function reply(string $sessionId, string $message): AdvisorReply
    {
        $record = $this->conversation($sessionId);

        $lock = Cache::lock('advisor:lock:'.$sessionId, (int) config('advisor.lock_seconds'));
        if (! $lock->get()) {
            throw ApiException::conflict(self::BUSY);
        }

        try {
            $userText = PiiScrubber::scrub(trim($message));
            $repertoire = $this->repertoire->current();
            $request = new LlmRequest(
                AdvisorPrompt::SYSTEM,
                $repertoire->movies,
                $this->llmMessages($record['messages'], $userText),
            );

            $chunks = $this->start($request);   // pierwszy fragment: tu ujawnia się awaria dostawcy
        } catch (Throwable $e) {
            $lock->release();
            if (! $e instanceof ApiException) {
                report($e);
                $e = new ApiException(503, self::UNAVAILABLE, [], self::FALLBACK);
            }
            throw $e;
        }

        return new AdvisorReply($chunks, $repertoire, $lock, function (string $text, array $recommendations) use ($sessionId, $userText) {
            $current = $this->store->find($sessionId);
            if ($current === null) {
                return;   // rozmowa wygasła w trakcie odpowiedzi
            }
            $now = CarbonImmutable::now()->utc()->format('Y-m-d\TH:i:s\Z');
            $current['messages'][] = ['role' => 'user', 'text' => $userText, 'createdAt' => $now];
            $current['messages'][] = ['role' => 'assistant', 'text' => $text, 'recommendations' => $recommendations, 'createdAt' => $now];
            $this->store->save($current);
        });
    }

    /**
     * Uruchamia strumień i pobiera pierwszy fragment. Pusta odpowiedź liczy się jako brak odpowiedzi dostawcy.
     *
     * @return Generator<int, LlmChunk>
     */
    private function start(LlmRequest $request): Generator
    {
        $stream = $this->llm->stream($request);
        $generator = (function () use ($stream) {
            yield from $stream;
        })();

        $generator->current();   // wykonuje kod dostawcy do pierwszego fragmentu
        if (! $generator->valid()) {
            throw new \RuntimeException('Dostawca AI nie zwrócił odpowiedzi.');
        }

        return $generator;
    }

    /**
     * Ostatnie wiadomości rozmowy plus nowa wiadomość użytkownika; tylko role i tekst (bez rekomendacji i znaczników czasu).
     *
     * @param  list<array<string, mixed>>  $history
     * @return list<array{role: 'user'|'assistant', text: string}>
     */
    private function llmMessages(array $history, string $userText): array
    {
        $messages = array_map(fn (array $m) => ['role' => $m['role'], 'text' => $m['text']], $history);
        $messages[] = ['role' => 'user', 'text' => $userText];

        return array_slice($messages, -(int) config('advisor.llm_history_limit'));
    }
}
