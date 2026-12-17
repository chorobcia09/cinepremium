<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Czas kina (NFR-NIE-04): wartości zapisywane w UTC, a pojęcia kalendarzowe
 * („dziś”, „dzisiejsze seanse”) liczone w strefie kina (Europe/Warsaw).
 */
final class CinemaClock
{
    public static function timezone(): string
    {
        return config('app.cinema_timezone', 'Europe/Warsaw');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now();
    }

    /**
     * Czas z zewnątrz (żądanie, webhook) przeliczony na UTC. Konieczne przed zapisem w bazie: Eloquent zapisuje czas ścienny
     * obiektu Carbon bez przeliczania strefy, więc „18:00+01:00” bez normalizacji zapisałoby się jako 18:00 UTC.
     * Tekst bez strefy jest traktowany jako UTC (strefa aplikacji).
     */
    public static function parseUtc(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value)->utc();
    }

    /** Dzisiejsza data w strefie kina (Y-m-d). */
    public static function today(): string
    {
        return CarbonImmutable::now(self::timezone())->toDateString();
    }

    /** Przedział [początek, koniec) bieżącego dnia w strefie kina, wyrażony w UTC. */
    public static function todayRangeUtc(): array
    {
        $start = CarbonImmutable::now(self::timezone())->startOfDay();

        return [$start->utc(), $start->addDay()->utc()];
    }
}
