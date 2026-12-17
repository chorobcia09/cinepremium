<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** zmiana ceny strefy: cena > 0 (0,01–99 999,99; PSPEC 2.0, 6.4 current_price_pln), najwyżej 2 miejsca po przecinku. */
class UpdatePricingZoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['pricePln' => ['required', 'numeric', 'gt:0', 'max:99999.99', 'decimal:0,2']];
    }

    public function attributes(): array
    {
        return ['pricePln' => 'cena'];
    }
}
