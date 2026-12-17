<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Movie;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class MovieController extends Controller
{
    /**
     * Pobiera jeden najnowszy film, który już miał premierę (Hero).
     */
    public function getHero(): JsonResponse
    {
        $today = Carbon::today()->toDateString();

        $movie = Movie::where('releaseDate', '<=', $today)
            ->orderBy('releaseDate', 'desc')
            ->first();

        if (!$movie) {
            return response()->json(null, 200);
        }

        return response()->json($movie);
    }

    /**
     * Pobiera filmy aktualnie grane (od pozycji 2 do 13 włącznie).
     */
    public function getNowPlaying(): JsonResponse
    {
        $today = Carbon::today()->toDateString();

        $movies = Movie::where('releaseDate', '<=', $today)
            ->orderBy('releaseDate', 'desc')
            ->offset(1)
            ->limit(12)
            ->get();

        return response()->json($movies);
    }

    /**
     * Pobiera maksymalnie 3 nadchodzące filmy do końca bieżącego roku.
     */
    public function getUpcoming(): JsonResponse
    {
        $today = Carbon::today()->toDateString();
        $endOfYear = Carbon::now()->endOfYear()->toDateString();

        $movies = Movie::where('releaseDate', '>', $today)
            ->where('releaseDate', '<=', $endOfYear)
            ->orderBy('releaseDate', 'asc')
            ->limit(3)
            ->get();

        return response()->json($movies);
    }

    public function show($id): JsonResponse
    {
        $movie = Movie::findOrFail($id);

        return response()->json($movie);
    }

    public function getShows($movieId): JsonResponse
    {
        $movie = Movie::findOrFail($movieId);
        
        $now = Carbon::now()->toDateTimeString();

        $shows = $movie->shows()
            ->where('startDate', '>=', $now)
            ->orderBy('startDate', 'asc')
            ->get();

        return response()->json($shows);
    }
}