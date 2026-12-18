<?php

namespace App\Http\Requests\Advisor;

use Illuminate\Foundation\Http\FormRequest;

class RecommendationClickRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['screeningId' => ['required', 'integer', 'min:1']];
    }

    public function attributes(): array
    {
        return ['screeningId' => 'seans'];
    }
}
