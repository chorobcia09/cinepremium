<?php

namespace App\Http\Requests\Account;

use App\Enums\ExportFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** żądanie_RODO = "eksport" + format_eksportu ∈ {JSON, PDF} (FR-AUTH-13). */
class ExportDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['format' => ['required', Rule::enum(ExportFormat::class)]];
    }
}
