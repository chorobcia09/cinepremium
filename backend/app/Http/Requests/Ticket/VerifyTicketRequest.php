<?php

namespace App\Http\Requests\Ticket;

use Illuminate\Foundation\Http\FormRequest;

/** żądanie obsługi wejścia: wybór_seansu (@screening_id) + kod_biletu (ticket_code lub treść kodu QR, 1–255 znaków). */
class VerifyTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'screeningId' => ['required', 'integer', 'min:1'],
            'code' => ['required', 'string', 'max:255'],
        ];
    }
}
