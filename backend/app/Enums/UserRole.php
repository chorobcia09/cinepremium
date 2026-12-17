<?php

namespace App\Enums;

enum UserRole: string
{
    use EnumValues;

    case Client = 'client';
    case EntryStaff = 'entry_staff';
    case Admin = 'admin';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Client => 'Klient',
            self::EntryStaff => 'Obsługa_wejścia',
            self::Admin => 'Administrator',
        };
    }
}
