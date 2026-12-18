<?php

namespace Tests\Support;

use App\Contracts\LlmClient;
use App\Enums\PoolStatus;
use App\Integrations\Fake\FakeLlmClient;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Screening;
use App\Models\Seat;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

/** Pomocnik testów doradcy AI: repertuar testowy, rozmowa i parser strumienia Server-Sent Events. */
trait TalksToAdvisor
{
    protected function llm(): FakeLlmClient
    {
        $llm = app(LlmClient::class);
        assert($llm instanceof FakeLlmClient);

        return $llm;
    }

    protected function openSession(): string
    {
        return $this->postJson('/api/advisor/sessions')->assertCreated()->json('data.sessionId');
    }

    protected function say(string $sessionId, string $message): TestResponse
    {
        return $this->postJson("/api/advisor/sessions/{$sessionId}/messages", ['message' => $message]);
    }

    /**
     * Parsuje treść strumienia SSE na listę [zdarzenie, dane].
     *
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    protected function sse(TestResponse $response): array
    {
        $events = [];
        foreach (array_filter(explode("\n\n", $response->streamedContent())) as $block) {
            preg_match('/^event: (.+)$/m', $block, $event);
            preg_match('/^data: (.+)$/m', $block, $data);
            $events[] = [$event[1], json_decode($data[1], true)];
        }

        return $events;
    }

    /** @return list<array<string, mixed>> dane zdarzeń o podanej nazwie */
    protected function eventData(array $events, string $name): array
    {
        return array_values(array_map(fn ($e) => $e[1], array_filter($events, fn ($e) => $e[0] === $name)));
    }

    /**
     * Film grany (premiera przed dziś) z seansami o podanych godzinach (UTC), w nowej sali z wolnymi miejscami online.
     *
     * @param  list<string>  $starts
     */
    protected function playingMovie(string $title, string $genre, float $rating, array $starts, array $movieAttributes = []): Movie
    {
        $movie = Movie::factory()->releasedDaysAgo(5)->create(['title' => $title, 'genre' => $genre, 'rating' => $rating, 'duration_min' => 100] + $movieAttributes);
        foreach ($starts as $start) {
            Screening::factory()->for($movie)->for(Hall::factory()->withSeats(2, 3)->create())
                ->startingAt(CarbonImmutable::parse($start, 'UTC'), 100)->create();
        }

        return $movie;
    }

    /** Sala bez miejsc w puli online: seans nie trafia do repertuaru doradcy. */
    protected function hallWithoutOnlineSeats(): Hall
    {
        $hall = Hall::factory()->withSeats(1, 3)->create();
        Seat::where('hall_id', $hall->id)->update(['pool_status' => PoolStatus::BoxOffice->value]);

        return $hall;
    }
}
