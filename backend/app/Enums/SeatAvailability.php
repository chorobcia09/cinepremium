<?php

namespace App\Enums;

enum SeatAvailability: string
{
    use EnumValues;

    case Free = 'free';
    case Taken = 'taken';
    case Unavailable = 'unavailable';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Free => 'wolne',
            self::Taken => 'zajęte',
            self::Unavailable => 'niedostępne',
        };
    }
}
