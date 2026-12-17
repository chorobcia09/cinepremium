<?php

namespace App\Enums;

enum RefundStatus: string
{
    use EnumValues;

    case Ordered = 'ordered';
    case Completed = 'completed';
    case Failed = 'failed';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Ordered => 'Zlecony',
            self::Completed => 'Zrealizowany',
            self::Failed => 'Nieudany',
        };
    }
}
