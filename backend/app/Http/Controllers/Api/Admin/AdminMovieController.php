<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreMovieRequest;
use App\Http\Requests\Admin\UpdateMovieRequest;
use App\Http\Resources\MovieAdminResource;
use App\Services\Catalog\MovieAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Proces 2.0 – filmy (tylko Administrator; FR-ADM-03, Z12). */
class AdminMovieController extends Controller
{
    public function __construct(private readonly MovieAdminService $movies) {}

    /** GET /api/admin/movies?search=&status=active|archived|all&perPage= – wszystkie filmy, także zarchiwizowane. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:active,archived,all'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return MovieAdminResource::collection($this->movies->list($data['search'] ?? null, $data['status'] ?? 'all', (int) ($data['perPage'] ?? 25)));
    }

    public function show(int $movie): MovieAdminResource
    {
        return MovieAdminResource::make($this->movies->find($movie));
    }

    /** POST /api/admin/movies – 201. */
    public function store(StoreMovieRequest $request): JsonResponse
    {
        return MovieAdminResource::make($this->movies->create($request->columns()))->response()->setStatusCode(201);
    }

    /** PUT /api/admin/movies/{id} – pełna edycja; isActive = true przywraca film z archiwum. */
    public function update(UpdateMovieRequest $request, int $movie): MovieAdminResource
    {
        return MovieAdminResource::make($this->movies->update($movie, $request->columns()));
    }

    /** DELETE /api/admin/movies/{id} – film z seansami jest archiwizowany, bez seansów usuwany: 200 {result: archived|deleted}. */
    public function destroy(int $movie): JsonResponse
    {
        $outcome = $this->movies->remove($movie);

        return response()->json(['data' => [
            'result' => $outcome['result'],
            'movie' => $outcome['movie'] === null ? null : MovieAdminResource::make($outcome['movie']),
        ]]);
    }
}
