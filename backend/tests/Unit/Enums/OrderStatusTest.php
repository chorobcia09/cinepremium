<?php

namespace Tests\Unit\Enums;

use App\Enums\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Tabela przejść zamówienia – docs/spec/02-order-state-machine.md. */
class OrderStatusTest extends TestCase
{
    /** @return array<string, array{OrderStatus, OrderStatus}> */
    public static function documentedTransitions(): array
    {
        return [
            '2' => [OrderStatus::PendingPayment, OrderStatus::CancelledBeforePayment],
            '3' => [OrderStatus::PendingPayment, OrderStatus::Paid],
            '4' => [OrderStatus::PendingPayment, OrderStatus::LatePaymentRefund],
            '5' => [OrderStatus::PendingPayment, OrderStatus::Expired],
            '6' => [OrderStatus::Expired, OrderStatus::Paid],
            '7' => [OrderStatus::Expired, OrderStatus::LatePaymentRefund],
            '8' => [OrderStatus::Paid, OrderStatus::CancelledRefundOrdered],
            '9' => [OrderStatus::Paid, OrderStatus::Completed],
            '10' => [OrderStatus::CancelledRefundOrdered, OrderStatus::RefundCompleted],
            '11' => [OrderStatus::CancelledRefundOrdered, OrderStatus::RefundFailed],
            '12' => [OrderStatus::LatePaymentRefund, OrderStatus::RefundCompleted],
            '13' => [OrderStatus::LatePaymentRefund, OrderStatus::RefundFailed],
            '14' => [OrderStatus::RefundFailed, OrderStatus::RefundCompleted],
        ];
    }

    #[DataProvider('documentedTransitions')]
    public function test_documented_transition_is_allowed(OrderStatus $from, OrderStatus $to): void
    {
        $this->assertTrue($from->canTransitionTo($to));
    }

    public function test_only_documented_transitions_exist(): void
    {
        $allowed = 0;
        foreach (OrderStatus::cases() as $from) {
            $allowed += count($from->allowedTransitions());
        }

        $this->assertSame(13, $allowed);
        $this->assertCount(14, OrderStatus::transitionPairs()); // + przejście 1 (początek)
    }

    public function test_final_states_have_no_transitions(): void
    {
        foreach ([OrderStatus::CancelledBeforePayment, OrderStatus::RefundCompleted, OrderStatus::Completed] as $final) {
            $this->assertSame([], $final->allowedTransitions());
        }
    }

    public function test_labels_match_documentation(): void
    {
        $this->assertSame('Oczekujące na płatność', OrderStatus::PendingPayment->label());
        $this->assertSame('Spóźniona wpłata – do zwrotu', OrderStatus::LatePaymentRefund->label());
        $this->assertSame('Anulowane (Zwrot zlecony)', OrderStatus::CancelledRefundOrdered->label());
    }
}
