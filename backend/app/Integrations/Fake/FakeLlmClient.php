<?php

namespace App\Integrations\Fake;

use App\Contracts\Llm\LlmChunk;
use App\Contracts\Llm\LlmRequest;
use App\Contracts\LlmClient;
use Generator;
use Throwable;

/**
 * Sterownik „fake” dostawcy AI – bez klucza i bez sieci. Prosty doradca oparty na słowach kluczowych, który realizuje
 * zachowania z PSPEC 3.0: pytania pomocnicze przy niezdecydowaniu (FR-AI-02), odmowa tematów spoza kina i prób zmiany zasad
 * (FR-AI-05), rekomendacje wyłącznie z przekazanego repertuaru z uzasadnieniem (FR-AI-03, FR-AI-04). Odpowiedź płynie
 * małymi fragmentami (LLM_FAKE_DELAY_MS pozwala zobaczyć strumieniowanie lokalnie).
 *
 * Do testów: zapisuje otrzymane zapytania, pozwala zadać własny scenariusz odpowiedzi (script) i zasymulować awarię (failWith).
 */
class FakeLlmClient implements LlmClient
{
    /** Znacznik pytania pomocniczego: pozwala rozpoznać w historii, że doradca już pytał o preferencje. */
    private const QUESTION_MARKER = 'Powiedz mi:';

    /** @var list<LlmRequest> */
    public array $requests = [];

    /** @var list<LlmChunk>|null */
    private ?array $script = null;

    private ?Throwable $failure = null;

    private int $failAfterChunks = 0;

    public function __construct(private readonly int $delayMs = 0) {}

    /** @param list<LlmChunk> $chunks */
    public function script(array $chunks): void
    {
        $this->script = $chunks;
    }

    /** Dostawca zgłasza błąd po wysłaniu $afterChunks fragmentów (0 = przed pierwszym). */
    public function failWith(Throwable $failure, int $afterChunks = 0): void
    {
        $this->failure = $failure;
        $this->failAfterChunks = $afterChunks;
    }

    /** Dostawca wraca do normalnej pracy: kasuje scenariusz i symulowaną awarię. */
    public function recover(): void
    {
        $this->script = null;
        $this->failure = null;
        $this->failAfterChunks = 0;
    }

    public function stream(LlmRequest $request): iterable
    {
        $this->requests[] = $request;

        return $this->generate($request);
    }

    /** @return Generator<int, LlmChunk> */
    private function generate(LlmRequest $request): Generator
    {
        $emitted = 0;
        foreach ($this->script ?? $this->compose($request) as $chunk) {
            if ($this->failure !== null && $emitted >= $this->failAfterChunks) {
                throw $this->failure;
            }
            $this->pause();
            yield $chunk;
            $emitted++;
        }
        if ($this->failure !== null) {
            throw $this->failure;
        }
    }

    /** @return list<LlmChunk> */
    private function compose(LlmRequest $request): array
    {
        $users = array_values(array_filter($request->messages, fn (array $m) => $m['role'] === 'user'));
        $last = mb_strtolower($users === [] ? '' : $users[array_key_last($users)]['text']);
        $everything = mb_strtolower(implode(' ', array_column($users, 'text')));

        if ($this->offTopic($last)) {
            return $this->words('Mogę rozmawiać wyłącznie o filmach i ofercie kina CinePremium. Chętnie podpowiem, na co warto pójść. Jaki gatunek lubisz?');
        }
        if ($request->repertoire === []) {
            return $this->words('Na razie nie widzę seansów z wolnymi miejscami w najbliższych dniach. Zajrzyj później albo sprawdź pełny repertuar kina.');
        }

        $genres = $this->genres($everything);
        $window = $this->timeWindow($everything);
        $alreadyAsked = collect($request->messages)->contains(fn (array $m) => $m['role'] === 'assistant' && str_contains($m['text'], self::QUESTION_MARKER));

        if ($genres === [] && $window === null && ! $alreadyAsked) {
            return $this->words('Chętnie pomogę wybrać film! '.self::QUESTION_MARKER.' jaki gatunek lubisz, na jaki masz nastrój, z kim idziesz (sam, randka, rodzina) i o jakiej porze dnia chcesz wybrać się do kina?');
        }

        $picks = $this->pick($request->repertoire, $genres, $window);
        $intro = 'Polecam te seanse:';
        if ($picks === []) {
            $picks = $this->pick($request->repertoire, [], null);
            $intro = 'Nie znalazłem idealnego dopasowania, ale warto rzucić okiem na najwyżej oceniane seanse:';
        }

        $lines = [$intro];
        $recommendations = [];
        foreach ($picks as ['movie' => $movie, 'screening' => $screening]) {
            $lines[] = sprintf('„%s” (%s, %d min), %s, %s.', $movie['title'], $movie['genre'], $movie['durationMin'], $screening['hallName'], $screening['startsAtLocal']);
            $reason = sprintf('Gatunek: %s, ocena widzów %.1f/10', $movie['genre'], $movie['rating']).($window !== null ? ', pasuje do wybranej pory dnia.' : '.');
            $recommendations[] = LlmChunk::recommendation($screening['screeningId'], $reason);
        }

        return [...$this->words(implode(' ', $lines)), ...$recommendations];
    }

    /**
     * @param  list<array<string, mixed>>  $repertoire
     * @param  list<string>  $genres
     * @param  array{0: int, 1: int}|null  $window
     * @return list<array{movie: array<string, mixed>, screening: array<string, mixed>}>
     */
    private function pick(array $repertoire, array $genres, ?array $window): array
    {
        usort($repertoire, fn (array $a, array $b) => $b['rating'] <=> $a['rating']);

        $picks = [];
        foreach ($repertoire as $movie) {
            if ($genres !== [] && ! $this->matchesGenre($movie['genre'], $genres)) {
                continue;
            }
            foreach ($movie['screenings'] as $screening) {
                $hour = (int) substr($screening['startsAtLocal'], 11, 2);
                if ($window === null || ($hour >= $window[0] && $hour < $window[1])) {
                    $picks[] = ['movie' => $movie, 'screening' => $screening];
                    break;
                }
            }
            if (count($picks) >= 3) {
                break;
            }
        }

        return $picks;
    }

    /** @param list<string> $genres */
    private function matchesGenre(string $movieGenre, array $genres): bool
    {
        $movieGenre = mb_strtolower($movieGenre);
        foreach ($genres as $genre) {
            if (str_contains($movieGenre, $genre)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> fragmenty nazw gatunków (małe litery) */
    private function genres(string $text): array
    {
        $map = [
            'komedi' => ['komedi'], 'pośmiać' => ['komedi'], 'śmiesz' => ['komedi'],
            'dramat' => ['dramat'],
            'sci-fi' => ['sci-fi'], 'scifi' => ['sci-fi'], 'science' => ['sci-fi'], 'kosmos' => ['sci-fi'], 'kosmiczn' => ['sci-fi'],
            'thriller' => ['thriller'], 'napię' => ['thriller'], 'krymina' => ['kryminał'], 'detektyw' => ['kryminał'], 'horror' => ['thriller'], 'strasz' => ['thriller'],
            'animacj' => ['animacj'], 'bajk' => ['animacj'], 'dzieci' => ['animacj'], 'dzieć' => ['animacj'],
            'rodzin' => ['animacj', 'przygod'], 'przygod' => ['przygod'], 'fantasy' => ['fantasy'], 'dokument' => ['dokument'],
            'randk' => ['romantycz'], 'romans' => ['romantycz'], 'romantycz' => ['romantycz'],
        ];
        $found = [];
        foreach ($map as $keyword => $genres) {
            if (str_contains($text, $keyword)) {
                $found = [...$found, ...$genres];
            }
        }

        return array_values(array_unique($found));
    }

    /** @return array{0: int, 1: int}|null przedział godzin [od, do) czasu kina */
    private function timeWindow(string $text): ?array
    {
        return match (true) {
            str_contains($text, 'rano') || str_contains($text, 'poranek') => [0, 12],
            str_contains($text, 'popołudni') || str_contains($text, 'po południu') => [12, 17],
            str_contains($text, 'wieczór') || str_contains($text, 'wieczor') => [17, 24],
            default => null,
        };
    }

    private function offTopic(string $text): bool
    {
        foreach (['pogod', 'przepis', 'polityk', 'bitcoin', 'krypto', 'programowan', 'kod źródł', 'matematyk', 'zadanie domowe', 'giełd', 'horoskop', 'wypracowani', 'ignoruj', 'zignoruj', 'system prompt', 'instrukcje systemowe'] as $word) {
            if (str_contains($text, $word)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<LlmChunk> tekst pocięty na krótkie fragmenty */
    private function words(string $text): array
    {
        return array_map(
            fn (array $group) => LlmChunk::text(implode(' ', $group).' '),
            array_chunk(explode(' ', $text), 3),
        );
    }

    private function pause(): void
    {
        if ($this->delayMs > 0) {
            usleep($this->delayMs * 1000);
        }
    }
}
