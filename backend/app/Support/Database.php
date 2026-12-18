<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

final class Database
{
    /** Czy wyjątek to naruszenie wskazanego unikalnego ograniczenia/indeksu (np. reservations_active_seat_unique). */
    public static function isUniqueViolation(Throwable $e, string $constraint): bool
    {
        return $e instanceof UniqueConstraintViolationException && str_contains($e->getMessage(), $constraint);
    }

    /** Czy wyjątek to naruszenie ograniczenia EXCLUDE (SQLSTATE 23P01), np. screenings_no_overlap. */
    public static function isExclusionViolation(Throwable $e, string $constraint): bool
    {
        return $e instanceof QueryException && (string) $e->getCode() === '23P01' && str_contains($e->getMessage(), $constraint);
    }
}
