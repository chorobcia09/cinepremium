<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/** konfiguracja_oferty = Hall + 1{Seat}: nazwa sali (1–100, unikalna) i układ miejsc. */
class StoreHallRequest extends FormRequest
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
        return ['name' => ['required', 'string', 'max:100', 'unique:halls,name']] + $this->seatRules();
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
