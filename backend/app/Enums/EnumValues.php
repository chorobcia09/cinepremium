<?php

namespace App\Enums;

/**
 * Wspólne metody dla backed enumów domeny.
 * Kody i etykiety PL: docs/spec/00-index.md („Kody enumów”).
 */
trait EnumValues
{
    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }

    /** Lista wartości do klauzuli SQL IN (...), np. w ograniczeniach CHECK. */
    public static function sqlList(): string
    {
        return implode(', ', array_map(fn (string $v) => "'".$v."'", self::values()));
    }
}
