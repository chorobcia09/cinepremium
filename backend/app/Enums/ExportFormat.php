<?php

namespace App\Enums;

enum ExportFormat: string
{
    use EnumValues;

    case Json = 'json';
    case Pdf = 'pdf';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Json => 'JSON',
            self::Pdf => 'PDF',
        };
    }
}
