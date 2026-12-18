<?php

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** Wspólne formatowanie wartości w API (docs/api/frontend-contract.md → Konwencje). */
final class Formats
{
    /** Czas w ISO 8601 UTC, np. 2026-12-17T18:30:00Z (NFR-NIE-04, NFR-KOM-03). */
    public static function dateTime(?DateTimeInterface $value): ?string
    {
        return $value === null
            ? null
            : CarbonImmutable::instance($value)->utc()->format('Y-m-d\TH:i:s\Z');
    }

    public static function date(?DateTimeInterface $value): ?string
    {
        return $value?->format('Y-m-d');
    }

    /** Kwota PLN jako string z dwoma miejscami po przecinku, np. "35.00". */
    public static function money(string|int|float|null $value): ?string
    {
        return $value === null ? null : number_format((float) $value, 2, '.', '');
    }
}
