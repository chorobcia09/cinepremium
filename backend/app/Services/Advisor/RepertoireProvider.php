<?php

namespace App\Services\Advisor;

use App\Enums\PoolStatus;
use App\Enums\ReservationStatus;
use App\Enums\ScreeningStatus;
use App\Models\Screening;
use App\Models\Seat;
use App\Support\CinemaClock;
use Illuminate\Support\Facades\Cache;

/**
 * Buduje aktualny_repertuar z bazy (F15, D2): aktywne, już wyświetlane filmy z Zaplanowanymi seansami w najbliższych dniach,
 * na które są jeszcze wolne miejsca w puli online (FR-AI-03). Wynik jest krótko cache'owany, bo to ten sam zestaw dla
 * wszystkich rozmów (do 40 równoległych, 4.1). Liczba zapytań jest stała (NFR-WYD-06).
 */
class RepertoireProvider
{
    private const CACHE_KEY = 'advisor:repertoire';

    public function current(): Repertoire
    {
        $movies = Cache::remember(
            self::CACHE_KEY,
            (int) config('advisor.repertoire_cache_seconds'),
            fn () => $this->build(),
        );

        return new Repertoire($movies);
    }

    /** @return list<array<string, mixed>> */
    private function build(): array
    {
        $now = CinemaClock::now();
        $until = $now->addDays((int) config('advisor.repertoire_days'));
        $timezone = CinemaClock::timezone();

        $screenings = Screening::query()
            ->select('screenings.*')
            ->addSelect(['online_seat_count' => Seat::query()
                ->selectRaw('count(*)')
                ->whereColumn('seats.hall_id', 'screenings.hall_id')
                ->where('seats.pool_status', PoolStatus::Online->value)])
            ->withCount(['reservations as reserved_seat_count' => fn ($q) => $q->where('status', ReservationStatus::Reserved->value)])
            ->with(['movie', 'hall'])
            ->where('screenings.status', ScreeningStatus::Scheduled->value)
            ->where('screenings.starts_at', '>', $now)
            ->where('screenings.starts_at', '<=', $until)
            ->whereHas('movie', fn ($q) => $q->where('is_active', true)->where('release_date', '<=', CinemaClock::today()))
            ->orderBy('screenings.starts_at')
            ->orderBy('screenings.id')
            ->get()
            ->filter(fn (Screening $s) => (int) $s->online_seat_count - (int) $s->reserved_seat_count > 0);

        $perMovie = (int) config('advisor.repertoire_max_screenings_per_movie');

        return $screenings
            ->groupBy('movie_id')
            ->map(fn ($group) => [
                'title' => $group->first()->movie->title,
                'genre' => $group->first()->movie->genre,
                'durationMin' => $group->first()->movie->duration_min,
                'rating' => (float) $group->first()->movie->rating,
                'description' => mb_substr($group->first()->movie->description, 0, 200),
                'screenings' => $group->take($perMovie)->map(fn (Screening $s) => [
                    'screeningId' => $s->id,
                    'startsAt' => $s->starts_at->utc()->format('Y-m-d\TH:i:s\Z'),
                    'startsAtLocal' => $s->starts_at->setTimezone($timezone)->format('Y-m-d H:i'),
                    'hallName' => $s->hall->name,
                    'freeSeats' => (int) $s->online_seat_count - (int) $s->reserved_seat_count,
                ])->values()->all(),
            ])
            ->take((int) config('advisor.repertoire_max_movies'))
            ->values()
            ->all();
    }
}
