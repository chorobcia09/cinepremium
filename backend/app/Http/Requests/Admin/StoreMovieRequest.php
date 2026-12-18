<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** karta_filmu (6.2/6.4): title, description, genre, duration_min, rating, release_date, poster_url, banner_url, (featured_image_url), trailer_url. */
class StoreMovieRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'genre' => ['required', 'string', 'max:100'],
            'durationMin' => ['required', 'integer', 'between:1,999'],
            'rating' => ['required', 'numeric', 'between:0,10', 'decimal:0,1'],
            'releaseDate' => ['required', 'date_format:Y-m-d'],
            'posterUrl' => ['required', 'url:http,https', 'max:500'],
            'bannerUrl' => ['required', 'url:http,https', 'max:500'],
            'trailerUrl' => ['required', 'url:http,https', 'max:500'],
            'featuredImageUrl' => ['nullable', 'url:http,https', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'durationMin' => 'czas trwania', 'releaseDate' => 'data premiery', 'posterUrl' => 'plakat',
            'bannerUrl' => 'baner', 'trailerUrl' => 'zwiastun', 'featuredImageUrl' => 'grafika wyróżniająca',
            'rating' => 'ocena', 'genre' => 'gatunek', 'title' => 'tytuł', 'description' => 'opis',
        ];
    }

    /**
     * Kolumny tabeli movies z zatwierdzonych danych.
     *
     * @return array<string, mixed>
     */
    public function columns(): array
    {
        $v = $this->validated();
        $columns = [
            'title' => $v['title'],
            'description' => $v['description'] ?? '',
            'genre' => $v['genre'],
            'duration_min' => (int) $v['durationMin'],
            'rating' => $v['rating'],
            'release_date' => $v['releaseDate'],
            'poster_url' => $v['posterUrl'],
            'banner_url' => $v['bannerUrl'],
            'trailer_url' => $v['trailerUrl'],
            'featured_image_url' => $v['featuredImageUrl'] ?? null,
        ];
        if (array_key_exists('isActive', $v) && $v['isActive'] !== null) {
            $columns['is_active'] = (bool) $v['isActive'];
        }

        return $columns;
    }
}
