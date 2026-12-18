<?php

namespace App\Services\Advisor;

/**
 * aktualny_repertuar (6.2): 0{title + genre + duration_min + 1{@screening_id + starts_at + Hall.name}}.
 * Dodatkowo ocena i krótki opis filmu oraz liczba wolnych miejsc (lepsze uzasadnienia, bez danych osobowych).
 * Służy też do sprawdzenia rekomendacji modelu: screening_id spoza repertuaru jest pomijany (FR-AI-03).
 */
final readonly class Repertoire
{
    /** @var array<int, array{movie: array<string, mixed>, screening: array<string, mixed>}> screeningId → dane seansu i filmu */
    private array $index;

    /**
     * @param  list<array{title: string, genre: string, durationMin: int, rating: float, description: string, screenings: list<array{screeningId: int, startsAt: string, startsAtLocal: string, hallName: string, freeSeats: int}>}>  $movies
     */
    public function __construct(public array $movies)
    {
        $index = [];
        foreach ($movies as $movie) {
            foreach ($movie['screenings'] as $screening) {
                $index[$screening['screeningId']] = ['movie' => $movie, 'screening' => $screening];
            }
        }
        $this->index = $index;
    }

    public function has(int $screeningId): bool
    {
        return isset($this->index[$screeningId]);
    }

    /** @return array{movie: array<string, mixed>, screening: array<string, mixed>}|null */
    public function find(int $screeningId): ?array
    {
        return $this->index[$screeningId] ?? null;
    }
}
