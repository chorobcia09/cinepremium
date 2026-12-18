<?php

namespace App\Http\Requests\Analytics;

use Illuminate\Foundation\Http\FormRequest;

/** zdarzenie_wizyty (F41): anonimowy identyfikator sesji w nagłówku, opcjonalnie czas wizyty. */
class RecordVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['session' => $this->header('X-Analytics-Session')]);
    }

    public function rules(): array
    {
        return [
            'session' => ['required', 'string', 'min:16', 'max:128', 'regex:/^[A-Za-z0-9_-]+$/'],
            'type' => ['required', 'in:visit'],
            'durationSec' => ['nullable', 'integer', 'between:0,86400'],
        ];
    }

    public function messages(): array
    {
        return ['session.required' => 'Brak nagłówka X-Analytics-Session.'];
    }
}
