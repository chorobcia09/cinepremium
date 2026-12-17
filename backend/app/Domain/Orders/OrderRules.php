<?php

namespace App\Domain\Orders;

use App\Enums\OrderAction;
use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Models\Order;
use App\Models\Screening;
use Carbon\CarbonImmutable;

/**
 * Reguły dostępnych akcji na zamówieniu (PSPEC 4.4, tablica decyzyjna 4.3, FR-RES-13, FR-PAY-04).
 * Wymagają załadowanych relacji: screening, tickets.
 */
final class OrderRules
{
    /** Anulowanie opłaconego najpóźniej na 60 minut przed seansem (FR-RES-13). */
    public const CANCEL_MINUTES_BEFORE_START = 60;

    /** „ponów płatność”: Oczekujące na płatność i teraz < created_at + 15 min (FR-PAY-04). */
    public static function canRetryPayment(Order $order, CarbonImmutable $now): bool
    {
        return $order->status === OrderStatus::PendingPayment && $now->lessThan($order->paymentDeadline());
    }

    /** Warunek W3 tablicy 4.3: do seansu ≥ 60 min i żaden bilet nie jest Wykorzystany. */
    public static function canCancelPaid(Screening $screening, CarbonImmutable $now, bool $hasUsedTicket): bool
    {
        return ! $hasUsedTicket
            && $now->addMinutes(self::CANCEL_MINUTES_BEFORE_START)->lessThanOrEqualTo($screening->starts_at);
    }

    public static function hasUsedTicket(Order $order): bool
    {
        return $order->tickets->contains(fn ($ticket) => $ticket->status === TicketStatus::Used);
    }

    /** @return list<OrderAction> */
    public static function actions(Order $order, CarbonImmutable $now): array
    {
        $actions = [];

        if (self::canRetryPayment($order, $now)) {
            $actions[] = OrderAction::RetryPayment;
        }

        if ($order->status === OrderStatus::PendingPayment
            || ($order->status === OrderStatus::Paid
                && self::canCancelPaid($order->screening, $now, self::hasUsedTicket($order)))) {
            $actions[] = OrderAction::Cancel;
        }

        if (in_array($order->status, [OrderStatus::Paid, OrderStatus::Completed], true)) {
            $actions[] = OrderAction::DownloadTickets;
        }

        return $actions;
    }
}
