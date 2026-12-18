<?php

namespace App\Enums;

/**
 * Status zamówienia (9 statusów) i tabela dozwolonych przejść 1–14.
 * Źródło: docs/spec/02-order-state-machine.md (rozdz. 2.3).
 */
enum OrderStatus: string
{
    use EnumValues;

    case PendingPayment = 'pending_payment';
    case CancelledBeforePayment = 'cancelled_before_payment';
    case Expired = 'expired';
    case Paid = 'paid';
    case LatePaymentRefund = 'late_payment_refund';
    case CancelledRefundOrdered = 'cancelled_refund_ordered';
    case RefundCompleted = 'refund_completed';
    case RefundFailed = 'refund_failed';
    case Completed = 'completed';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => 'Oczekujące na płatność',
            self::CancelledBeforePayment => 'Anulowane przed płatnością',
            self::Expired => 'Wygasłe',
            self::Paid => 'Opłacone',
            self::LatePaymentRefund => 'Spóźniona wpłata – do zwrotu',
            self::CancelledRefundOrdered => 'Anulowane (Zwrot zlecony)',
            self::RefundCompleted => 'Zwrot zrealizowany',
            self::RefundFailed => 'Zwrot nieudany',
            self::Completed => 'Zrealizowane',
        };
    }

    /**
     * Dozwolone przejścia (tabela przejść 2–14; przejście 1 to utworzenie zamówienia).
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PendingPayment => [self::CancelledBeforePayment, self::Paid, self::LatePaymentRefund, self::Expired], // 2, 3, 4, 5
            self::Expired => [self::Paid, self::LatePaymentRefund],                                                      // 6, 7
            self::Paid => [self::CancelledRefundOrdered, self::Completed],                                               // 8, 9
            self::CancelledRefundOrdered => [self::RefundCompleted, self::RefundFailed],                                 // 10, 11
            self::LatePaymentRefund => [self::RefundCompleted, self::RefundFailed],                                      // 12, 13
            self::RefundFailed => [self::RefundCompleted],                                                               // 14
            self::CancelledBeforePayment, self::RefundCompleted, self::Completed => [],                                  // stany końcowe
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /** Status początkowy (przejście 1). */
    public static function initial(): self
    {
        return self::PendingPayment;
    }

    /**
     * Wszystkie pary (from, to) dopuszczalne w order_status_history; from = null tylko dla stanu początkowego.
     *
     * @return list<array{0: ?string, 1: string}>
     */
    public static function transitionPairs(): array
    {
        $pairs = [[null, self::initial()->value]];
        foreach (self::cases() as $from) {
            foreach ($from->allowedTransitions() as $to) {
                $pairs[] = [$from->value, $to->value];
            }
        }

        return $pairs;
    }
}
