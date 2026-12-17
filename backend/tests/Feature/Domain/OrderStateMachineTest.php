<?php

namespace Tests\Feature\Domain;

use App\Domain\Orders\InvalidOrderTransition;
use App\Domain\Orders\OrderStateMachine;
use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class OrderStateMachineTest extends TestCase
{
    use RefreshDatabase;

    public function test_transition_updates_status_and_appends_history(): void
    {
        $order = Order::factory()->create();
        $machine = new OrderStateMachine;

        DB::transaction(function () use ($order, $machine) {
            $machine->recordCreation($order);
            $machine->transition($order, OrderStatus::Paid, ChangeSource::P24);
        });

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $history = $order->statusHistory()->orderBy('id')->get();
        $this->assertCount(2, $history);
        $this->assertNull($history[0]->from_status);
        $this->assertSame(OrderStatus::PendingPayment, $history[1]->from_status);
        $this->assertSame(OrderStatus::Paid, $history[1]->to_status);
        $this->assertSame(ChangeSource::P24, $history[1]->changed_by);
    }

    public function test_undocumented_transition_is_rejected(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::Completed]);

        $this->expectException(InvalidOrderTransition::class);
        DB::transaction(fn () => (new OrderStateMachine)->transition($order, OrderStatus::Paid, ChangeSource::System));
    }

    public function test_transition_requires_open_transaction(): void
    {
        $order = Order::factory()->create();

        $this->expectException(LogicException::class);
        (new OrderStateMachine)->transition($order, OrderStatus::Expired, ChangeSource::System);
    }
}
