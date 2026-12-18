<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

/** zapytanie_o_ofertę = "wyszukiwanie" + (fraza) + (genre); fraza 1–255 znaków, genre 1–100 (6.4). */
class SearchMoviesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'genre' => ['nullable', 'string', 'max:100'],
        ];
    }
}
