<?php

namespace App\Enums;

enum VerificationResult: string
{
    use EnumValues;

    case Valid = 'valid';
    case Used = 'used';
    case Invalid = 'invalid';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Valid => 'Ważny – wpuść na salę',
            self::Used => 'Już wykorzystany',
            self::Invalid => 'Nieważny lub na inny seans',
        };
    }
}
