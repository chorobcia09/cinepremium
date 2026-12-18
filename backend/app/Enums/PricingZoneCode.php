<?php

namespace App\Enums;

enum PricingZoneCode: string
{
    use EnumValues;

    case Normal = 'normal';
    case Premium = 'premium';
    case Vip = 'vip';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Normalny',
            self::Premium => 'Premium',
            self::Vip => 'VIP',
        };
    }
}
