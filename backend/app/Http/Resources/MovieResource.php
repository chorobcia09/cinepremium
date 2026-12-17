<?php

namespace App\Http\Resources;

use App\Models\Movie;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * karta_filmu (6.2): @movie_id + title + description + genre + duration_min + rating + release_date
 * + poster_url + banner_url + (featured_image_url) + trailer_url.
 *
 * @mixin Movie
 */
class MovieResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'genre' => $this->genre,
            'durationMin' => $this->duration_min,
            'rating' => (float) $this->rating,
            'releaseDate' => Formats::date($this->release_date),
            'posterUrl' => $this->poster_url,
            'bannerUrl' => $this->banner_url,
            'featuredImageUrl' => $this->featured_image_url,
            'trailerUrl' => $this->trailer_url,
        ];
    }
}
