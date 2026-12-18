<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Częściowa edycja seansu: podane pola zmieniają seans (przesunięcie początku bez końca zachowuje czas trwania). */
class UpdateScreeningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'movieId' => ['sometimes', 'integer', 'exists:movies,id'],
            'hallId' => ['sometimes', 'integer', 'exists:halls,id'],
            'startsAt' => ['sometimes', 'date'],
            'endsAt' => ['sometimes', 'date'],
        ];
    }

    public function attributes(): array
    {
        return ['movieId' => 'film', 'hallId' => 'sala', 'startsAt' => 'początek seansu', 'endsAt' => 'koniec seansu'];
    }
}
