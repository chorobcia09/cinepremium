<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** okres pulpitu KPI i listy raportów: daty włącznie, domyślnie ostatnie 30 dni. */
class KpiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function attributes(): array
    {
        return ['from' => 'data początkowa', 'to' => 'data końcowa'];
    }
}
