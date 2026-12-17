<?php

namespace App\Enums;

enum TicketStatus: string
{
    use EnumValues;

    case Active = 'active';
    case Used = 'used';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktywny',
            self::Used => 'Wykorzystany',
            self::Expired => 'Wygasły',
            self::Cancelled => 'Anulowany',
        };
    }
}
