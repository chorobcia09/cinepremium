<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * zapis seansu: film, sala, starts_at, ends_at. Czasy w ISO 8601 ze strefą (np. 2027-03-12T18:30:00Z).
 * Koniec jest opcjonalny: domyślnie początek + czas trwania filmu.
 */
class StoreScreeningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'movieId' => ['required', 'integer', 'exists:movies,id'],
            'hallId' => ['required', 'integer', 'exists:halls,id'],
            'startsAt' => ['required', 'date'],
            'endsAt' => ['nullable', 'date'],
        ];
    }

    public function attributes(): array
    {
        return ['movieId' => 'film', 'hallId' => 'sala', 'startsAt' => 'początek seansu', 'endsAt' => 'koniec seansu'];
    }
}
