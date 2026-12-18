<?php

namespace App\Services\Advisor;

use App\Contracts\Llm\LlmChunk;
use Generator;
use Illuminate\Contracts\Cache\Lock;
use Throwable;

/**
 * Odpowiedź doradcy gotowa do strumieniowania. Powstaje dopiero po pobraniu pierwszego fragmentu od modelu,
 * więc awaria dostawcy przed startem strumienia jest zwykłym błędem HTTP (AdvisorService::reply), a późniejsza
 * kończy strumień zdarzeniem `error`. Blokada rozmowy jest zwalniana zawsze, także gdy klient się rozłączy.
 */
final class AdvisorReply
{
    /**
     * @param  Generator<int, LlmChunk>  $chunks  generator ustawiony na pierwszym fragmencie
     * @param  callable(string, list<array<string, mixed>>): void  $onComplete  zapisuje wymianę w historii
     */
    public function __construct(
        private readonly Generator $chunks,
        private readonly Repertoire $repertoire,
        private readonly Lock $lock,
        private $onComplete,
    ) {}

    /**
     * Zdarzenia SSE: `delta` {text}, `recommendations` {items}, `done` {recommendations}, a przy awarii `error` {message, fallback}.
     *
     * @return Generator<int, array{0: string, 1: array<string, mixed>}>
     */
    public function events(): Generator
    {
        try {
            $text = '';
            $proposals = [];

            foreach ($this->chunks as $chunk) {   // generator czeka już na pierwszym fragmencie (rewind jest dozwolony)
                if ($chunk->isText()) {
                    $text .= $chunk->text;
                    yield ['delta', ['text' => $chunk->text]];
                } else {
                    $proposals[] = $chunk;
                }
            }

            $recommendations = $this->validated($proposals);
            if (trim($text) === '' && $recommendations === []) {
                throw new \RuntimeException('Pusta odpowiedź dostawcy AI.');
            }

            ($this->onComplete)($text, $recommendations);

            if ($recommendations !== []) {
                yield ['recommendations', ['items' => $recommendations]];
            }
            yield ['done', ['recommendations' => count($recommendations)]];
        } catch (Throwable $e) {
            report($e);
            yield ['error', ['message' => AdvisorService::UNAVAILABLE] + AdvisorService::FALLBACK];
        } finally {
            $this->lock->release();
        }
    }

    /**
     * FR-AI-03: pomija rekomendacje seansów spoza aktualnego repertuaru i powtórzenia; najwyżej tyle, ile pozwala konfiguracja.
     *
     * @param  list<LlmChunk>  $proposals
     * @return list<array<string, mixed>>
     */
    private function validated(array $proposals): array
    {
        $result = [];
        $seen = [];
        foreach ($proposals as $proposal) {
            $found = $this->repertoire->find((int) $proposal->screeningId);
            if ($found === null || isset($seen[$proposal->screeningId])) {
                continue;
            }
            $seen[$proposal->screeningId] = true;
            $result[] = [
                'screeningId' => $proposal->screeningId,
                'title' => $found['movie']['title'],
                'hallName' => $found['screening']['hallName'],
                'startsAt' => $found['screening']['startsAt'],
                'reason' => mb_substr(trim((string) $proposal->reason), 0, (int) config('advisor.max_reason_length')),
            ];
            if (count($result) >= (int) config('advisor.max_recommendations')) {
                break;
            }
        }

        return $result;
    }
}
