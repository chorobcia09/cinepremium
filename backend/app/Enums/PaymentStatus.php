<?php

namespace App\Enums;

enum PaymentStatus: string
{
    use EnumValues;

    case Started = 'started';
    case Approved = 'approved';
    case Failed = 'failed';
    case Abandoned = 'abandoned';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Started => 'Rozpoczęta',
            self::Approved => 'Zatwierdzona',
            self::Failed => 'Nieudana',
            self::Abandoned => 'Porzucona',
        };
    }
}
