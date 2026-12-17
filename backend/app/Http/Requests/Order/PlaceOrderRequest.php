<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;

/**
 * wybór_miejsc (6.2) = @screening_id + 1{@seat_id}10. Liczność (1–10), duplikaty i przynależność miejsc
 * sprawdza tablica decyzyjna 4.1 w ReservationService (w kolejności reguł R1–R5), tu tylko struktura żądania.
 * Ceny w żądaniu są ignorowane – kwotę liczy wyłącznie serwer (NFR-BEZ-05).
 */
class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'screeningId' => ['required', 'integer', 'min:1'],
            'seatIds' => ['required', 'array', 'max:100'],
            'seatIds.*' => ['required', 'integer', 'min:1'],
        ];
    }
}
