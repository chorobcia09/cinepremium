<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Odwołanie seansu z aktywnymi zamówieniami wymaga confirm = true (FR-ADM-04). */
class CancelScreeningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['confirm' => ['nullable', 'boolean']];
    }
}
