<?php

namespace App\Support;

use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

final class Database
{
    /** Czy wyjątek to naruszenie wskazanego unikalnego ograniczenia/indeksu (np. reservations_active_seat_unique). */
    public static function isUniqueViolation(Throwable $e, string $constraint): bool
    {
        return $e instanceof UniqueConstraintViolationException && str_contains($e->getMessage(), $constraint);
    }
}
