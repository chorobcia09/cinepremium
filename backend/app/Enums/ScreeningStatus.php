<?php

namespace App\Enums;

enum ScreeningStatus: string
{
    use EnumValues;

    case Scheduled = 'scheduled';
    case Cancelled = 'cancelled';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Zaplanowany',
            self::Cancelled => 'Odwołany',
        };
    }
}
