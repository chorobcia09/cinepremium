<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\SearchMoviesRequest;
use App\Http\Resources\MovieResource;
use App\Http\Resources\ScreeningResource;
use App\Services\Catalog\CatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Proces 2.0 – repertuar (publiczny, FR-MOV-06, FR-SHW-05). */
class CatalogController extends Controller
{
    public function __construct(private readonly CatalogService $catalog) {}

    /** GET /api/home – strona_główna (FR-MOV-01…03). */
    public function home(): JsonResponse
    {
        $page = $this->catalog->homePage();

        return response()->json(['data' => [
            'featured' => $page['featured'] ? MovieResource::make($page['featured']) : null,
            'nowPlaying' => MovieResource::collection($page['nowPlaying']),
            'upcoming' => MovieResource::collection($page['upcoming']),
        ]]);
    }

    /** GET /api/movies?search=&genre= (FR-MOV-07). */
    public function index(SearchMoviesRequest $request): AnonymousResourceCollection
    {
        return MovieResource::collection(
            $this->catalog->search($request->validated('search'), $request->validated('genre')),
        );
    }

    /** GET /api/movies/{movie} (FR-MOV-04, FR-MOV-05). */
    public function show(int $movie): MovieResource
    {
        return MovieResource::make($this->catalog->movie($movie));
    }

    /** GET /api/movies/{movie}/screenings (FR-SHW-02…04). */
    public function screenings(int $movie): AnonymousResourceCollection
    {
        $screenings = $this->catalog->upcomingScreenings($movie);

        return ScreeningResource::collection($screenings)->additional([
            'meta' => ['message' => $screenings->isEmpty() ? 'Brak zaplanowanych seansów tego filmu.' : null], // FR-SHW-03
        ]);
    }
}
