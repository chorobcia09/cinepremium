<?php

namespace App\Domain\Orders;

use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Jedyne miejsce zmiany orders.status (docs/spec/02-order-state-machine.md).
 * Każda zmiana zapisuje w tej samej transakcji wpis OrderStatusHistory (Z14).
 * Wywołujący odpowiada za blokadę wiersza Order (lockForUpdate) w otwartej transakcji.
 */
class OrderStateMachine
{
    /** Przejście 1: pierwszy wpis historii nowego zamówienia (from_status = NULL). */
    public function recordCreation(Order $order, ChangeSource $by = ChangeSource::Client): void
    {
        $this->assertInTransaction();

        if ($order->status !== OrderStatus::initial()) {
            throw new LogicException('Nowe zamówienie musi mieć status '.OrderStatus::initial()->value.'.');
        }

        $this->writeHistory($order, null, $order->status, $by);
    }

    /** Przejścia 2–14. */
    public function transition(Order $order, OrderStatus $to, ChangeSource $by): void
    {
        $this->assertInTransaction();

        $from = $order->status;
        if (! $from->canTransitionTo($to)) {
            throw InvalidOrderTransition::between($from, $to);
        }

        $order->status = $to;
        $order->save();

        $this->writeHistory($order, $from, $to, $by);
    }

    private function writeHistory(Order $order, ?OrderStatus $from, OrderStatus $to, ChangeSource $by): void
    {
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'changed_by' => $by,
            'changed_at' => CarbonImmutable::now(),
        ]);
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Zmiana statusu zamówienia wymaga otwartej transakcji (Z14).');
        }
    }
}
