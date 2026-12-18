<?php

namespace App\Enums;

enum PoolStatus: string
{
    use EnumValues;

    case Online = 'online';
    case BoxOffice = 'box_office';
    case Disabled = 'disabled';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Online => 'Online',
            self::BoxOffice => 'Zablokowane_kasa',
            self::Disabled => 'Wyłączone',
        };
    }
}
