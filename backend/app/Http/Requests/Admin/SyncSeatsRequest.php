<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/** Pełny docelowy układ miejsc sali (zbiorczo, FR-ADM-01). */
class SyncSeatsRequest extends FormRequest
{
    use ValidatesSeatLayout;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeRowLabels();
    }

    public function rules(): array
    {
        return $this->seatRules();
    }

    public function attributes(): array
    {
        return $this->seatAttributes();
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->rejectDuplicateSeats($validator)];
    }
}
