<?php

namespace App\Services\Catalog;

use App\Exceptions\ApiException;
use App\Models\Movie;
use App\Models\Screening;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Proces 2.0 – filmy w panelu Administratora (PSPEC 2.0: usunięcie filmu; FR-ADM-03, Z12).
 * Film, który ma lub miał seanse, jest tylko archiwizowany (is_active = false); fizycznie usuwa się wyłącznie film bez seansów.
 */
class MovieAdminService
{
    public const MOVIE_NOT_FOUND = 'Film nie został znaleziony';

    /** @param 'active'|'archived'|'all' $status */
    public function list(?string $search, string $status, int $perPage): LengthAwarePaginator
    {
        return Movie::query()
            ->withCount('screenings')
            ->when($search !== null && $search !== '', fn (Builder $q) => $q->where('title', 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            ->when($status === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when($status === 'archived', fn (Builder $q) => $q->where('is_active', false))
            ->orderByDesc('release_date')
            ->orderBy('title')
            ->paginate($perPage);
    }

    public function find(int $movieId): Movie
    {
        return Movie::withCount('screenings')->find($movieId) ?? throw ApiException::notFound(self::MOVIE_NOT_FOUND);
    }

    /** @param array<string, mixed> $data kolumny tabeli movies */
    public function create(array $data): Movie
    {
        return Movie::create($data + ['is_active' => true])->loadCount('screenings');
    }

    /** @param array<string, mixed> $data kolumny tabeli movies (częściowo) */
    public function update(int $movieId, array $data): Movie
    {
        $movie = $this->find($movieId);
        $movie->update($data);

        return $movie;
    }

    /**
     * Usunięcie filmu: z seansami → archiwizacja, bez seansów → usunięcie fizyczne.
     *
     * @return array{result: 'deleted'|'archived', movie: ?Movie}
     */
    public function remove(int $movieId): array
    {
        $this->find($movieId);

        try {
            return DB::transaction(function () use ($movieId) {
                // Blokada do zapisu rozstrzyga wyścig z dodawaniem seansu (ScreeningAdminService blokuje film współdzielnie).
                $movie = Movie::whereKey($movieId)->lockForUpdate()->firstOrFail();

                if (Screening::where('movie_id', $movieId)->exists()) {
                    $movie->update(['is_active' => false]);

                    return ['result' => 'archived', 'movie' => $movie->loadCount('screenings')];
                }

                $movie->delete();

                return ['result' => 'deleted', 'movie' => null];
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() !== '23503') {   // naruszenie klucza obcego: seans dodany w międzyczasie
                throw $e;
            }
            Movie::whereKey($movieId)->update(['is_active' => false]);

            return ['result' => 'archived', 'movie' => $this->find($movieId)];
        }
    }
}
