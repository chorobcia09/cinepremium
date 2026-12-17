<?php

namespace App\Services\Catalog;

use App\Enums\ScreeningStatus;
use App\Exceptions\ApiException;
use App\Models\Movie;
use App\Models\Screening;
use App\Support\CinemaClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Proces 2.0 – repertuar (PSPEC 2.0: STRONA GŁÓWNA, SEANSE FILMU; FR-MOV, FR-SHW).
 */
class CatalogService
{
    public const MOVIE_NOT_FOUND = 'Film nie został znaleziony';

    public const NOW_PLAYING_LIMIT = 12;   // FR-MOV-02

    public const UPCOMING_LIMIT = 3;       // FR-MOV-03

    public const UPCOMING_DAYS = 90;       // FR-MOV-03

    /**
     * STRONA GŁÓWNA: film wyróżniony, aktualnie grane (bez wyróżnionego, ≤ 12), nadchodzące premiery (≤ 3).
     *
     * @return array{featured: ?Movie, nowPlaying: Collection<int, Movie>, upcoming: Collection<int, Movie>}
     */
    public function homePage(): array
    {
        // grany(film) wg release_date malejąco; pierwszy to film wyróżniony (FR-MOV-01).
        $playing = $this->playing()
            ->orderByDesc('release_date')
            ->orderByDesc('id')
            ->limit(self::NOW_PLAYING_LIMIT + 1)
            ->get();

        return [
            'featured' => $playing->first(),
            'nowPlaying' => $playing->slice(1)->values(),
            'upcoming' => $this->upcoming(),
        ];
    }

    /**
     * Nadchodzące premiery: release_date ∈ (dziś; dziś + 90 dni], rosnąco, ≤ 3 (FR-MOV-03).
     *
     * @return Collection<int, Movie>
     */
    public function upcoming(): Collection
    {
        $today = CinemaClock::today();

        return Movie::query()
            ->where('is_active', true) // film zarchiwizowany nie jest już w ofercie (FR-ADM-03)
            ->where('release_date', '>', $today)
            ->where('release_date', '<=', now(CinemaClock::timezone())->addDays(self::UPCOMING_DAYS)->toDateString())
            ->orderBy('release_date')
            ->orderBy('id')
            ->limit(self::UPCOMING_LIMIT)
            ->get();
    }

    /**
     * Wyszukiwanie i filtrowanie po tytule i gatunku (FR-MOV-07) w ofercie kina.
     *
     * @return Collection<int, Movie>
     */
    public function search(?string $phrase, ?string $genre): Collection
    {
        return Movie::query()
            ->where('is_active', true)
            ->when($phrase !== null && $phrase !== '', fn (Builder $q) => $q->where('title', 'ilike', '%'.addcslashes($phrase, '%_\\').'%'))
            ->when($genre !== null && $genre !== '', fn (Builder $q) => $q->where('genre', 'ilike', $genre))
            ->orderByDesc('release_date')
            ->orderBy('title')
            ->get();
    }

    /** Karta filmu (FR-MOV-04, FR-MOV-05). */
    public function movie(int $movieId): Movie
    {
        return Movie::find($movieId) ?? throw ApiException::notFound(self::MOVIE_NOT_FOUND);
    }

    /**
     * SEANSE FILMU: starts_at ≥ teraz i status ≠ Odwołany, rosnąco (FR-SHW-02, FR-SHW-04).
     *
     * @return Collection<int, Screening>
     */
    public function upcomingScreenings(int $movieId): Collection
    {
        $this->movie($movieId);

        return Screening::query()
            ->with('hall')
            ->where('movie_id', $movieId)
            ->where('starts_at', '>=', CinemaClock::now())
            ->where('status', '!=', ScreeningStatus::Cancelled)
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * grany(film) = is_active ORAZ release_date ≤ dziś ORAZ istnieje Zaplanowany seans z starts_at > teraz.
     *
     * @return Builder<Movie>
     */
    private function playing(): Builder
    {
        return Movie::query()
            ->where('is_active', true)
            ->where('release_date', '<=', CinemaClock::today())
            ->whereHas('screenings', fn (Builder $q) => $q
                ->where('status', ScreeningStatus::Scheduled)
                ->where('starts_at', '>', CinemaClock::now()));
    }
}
