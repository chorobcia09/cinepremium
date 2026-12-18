<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** raport_kasowy (F37): liczba biletów i przychód nieujemne (PSPEC 7.0 → 422). */
class UpsertBoxOfficeReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ticketCount' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'revenuePln' => ['required', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
        ];
    }

    public function attributes(): array
    {
        return ['ticketCount' => 'liczba biletów', 'revenuePln' => 'przychód'];
    }
}
