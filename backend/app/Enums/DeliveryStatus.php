<?php

namespace App\Enums;

enum DeliveryStatus: string
{
    use EnumValues;

    case Pending = 'pending';
    case Sent = 'sent';
    case Error = 'error';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Oczekująca',
            self::Sent => 'Wysłana',
            self::Error => 'Błąd',
        };
    }
}
