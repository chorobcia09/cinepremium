<?php

namespace App\Enums;

enum ChangeSource: string
{
    use EnumValues;

    case Client = 'client';
    case Admin = 'admin';
    case System = 'system';
    case P24 = 'p24';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Client => 'Klient',
            self::Admin => 'Administrator',
            self::System => 'System',
            self::P24 => 'Przelewy24',
        };
    }
}
