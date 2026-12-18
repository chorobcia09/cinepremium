<?php

namespace App\Http\Requests\Admin;

use App\Enums\PoolStatus;
use App\Enums\PricingZoneCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSeatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'zoneCode' => ['required_without:poolStatus', 'nullable', Rule::enum(PricingZoneCode::class)],
            'poolStatus' => ['required_without:zoneCode', 'nullable', Rule::enum(PoolStatus::class)],
        ];
    }

    public function attributes(): array
    {
        return ['zoneCode' => 'strefa', 'poolStatus' => 'pula'];
    }
}
