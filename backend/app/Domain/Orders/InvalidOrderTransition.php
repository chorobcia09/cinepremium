<?php

namespace App\Domain\Orders;

use App\Enums\OrderStatus;
use LogicException;

/** Próba przejścia spoza tabeli przejść 2.3 – błąd programisty, nie użytkownika. */
class InvalidOrderTransition extends LogicException
{
    public static function between(OrderStatus $from, OrderStatus $to): self
    {
        return new self("Niedozwolone przejście statusu zamówienia: {$from->value} → {$to->value}.");
    }
}
