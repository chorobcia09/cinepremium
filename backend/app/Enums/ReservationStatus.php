<?php

namespace App\Enums;

enum ReservationStatus: string
{
    use EnumValues;

    case Reserved = 'reserved';
    case Cancelled = 'cancelled';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Reserved => 'Zarezerwowane',
            self::Cancelled => 'Anulowane',
        };
    }
}
