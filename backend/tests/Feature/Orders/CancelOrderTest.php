<?php

namespace Tests\Feature\Orders;

use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Enums\TicketStatus;
use App\Events\OrderCancelled;
use App\Jobs\ExecuteRefundJob;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 4.3, tablica decyzyjna 4.3 (R1–R5); FR-RES-13, FR-PAY-08. */
class CancelOrderTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        Event::fake([OrderCancelled::class]);
        Bus::fake([ExecuteRefundJob::class]);
    }

    public function test_r1_foreign_order_returns_403_and_unknown_returns_404(): void
    {
        $screening = $this->screeningWithSeats();
        $foreign = $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $this->actingAsClient();

        $this->postJson("/api/orders/{$foreign->id}/cancel")->assertForbidden();
        $this->postJson('/api/orders/999999/cancel')->assertNotFound();
        $this->assertSame(OrderStatus::PendingPayment, $foreign->fresh()->status);
    }

    public function test_r2_pending_order_is_cancelled_without_refund(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder(OrderStatus::PendingPayment, $user, $screening, $this->seatIds($screening, 2));

        $this->postJson("/api/orders/{$order->id}/cancel")->assertOk()
            ->assertExactJson(['data' => [
                'orderNumber' => $order->order_number,
                'status' => 'cancelled_before_payment',
                'statusLabel' => 'Anulowane przed płatnością',
            ]]);

        $this->assertSame(OrderStatus::CancelledBeforePayment, $order->fresh()->status);
        $this->assertSame([ReservationStatus::Cancelled], Reservation::where('order_id', $order->id)->pluck('status')->unique()->values()->all());
        $this->assertSame(PaymentStatus::Abandoned, $this->paymentOf($order)->status);
        $this->assertSame(0, Refund::count());
        Bus::assertNotDispatched(ExecuteRefundJob::class);
        Event::assertNotDispatched(OrderCancelled::class);
        $this->assertSame(ChangeSource::Client, OrderStatusHistory::where('order_id', $order->id)->latest('id')->first()->changed_by);

        // miejsca wracają do sprzedaży
        $this->getJson("/api/screenings/{$screening->id}/seats")
            ->assertJsonPath('data.seats.0.availability', 'free');
    }

    public function test_r3_paid_order_at_least_60_minutes_before_start_orders_a_refund(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats(start: CarbonImmutable::now()->addMinutes(60));   // granica: dokładnie 60 min
        $order = $this->makeOrder(OrderStatus::Paid, $user, $screening, $this->seatIds($screening, 2));

        $this->postJson("/api/orders/{$order->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled_refund_ordered');

        $this->assertSame(OrderStatus::CancelledRefundOrdered, $order->fresh()->status);
        $this->assertSame([ReservationStatus::Cancelled], Reservation::where('order_id', $order->id)->pluck('status')->unique()->values()->all());
        $refund = Refund::firstOrFail();
        $this->assertSame(RefundReason::ClientCancellation, $refund->reason);
        $this->assertSame(RefundStatus::Ordered, $refund->status);
        $this->assertSame($this->paymentOf($order)->id, $refund->payment_id);
        Bus::assertDispatched(ExecuteRefundJob::class, fn ($job) => $job->refundId === $refund->id);
        Event::assertDispatched(OrderCancelled::class);   // sygnał_anulowania → bilety Anulowany (faza 5)
    }

    public function test_r4_paid_order_less_than_60_minutes_before_start_cannot_be_cancelled(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats(start: CarbonImmutable::now()->addMinutes(59));
        $order = $this->makeOrder(OrderStatus::Paid, $user, $screening, $this->seatIds($screening, 1));

        $this->postJson("/api/orders/{$order->id}/cancel")->assertStatus(409)
            ->assertJsonPath('message', 'Anulowanie tego zamówienia jest niedozwolone.');

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(0, Refund::count());
    }

    public function test_r4_paid_order_with_a_used_ticket_cannot_be_cancelled(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder(OrderStatus::Paid, $user, $screening, $this->seatIds($screening, 2));
        $reservations = Reservation::where('order_id', $order->id)->orderBy('id')->get();
        Ticket::create(['reservation_id' => $reservations[0]->id, 'ticket_code' => 'TK-1', 'qr_code_hash' => hash('sha256', 'a'), 'status' => TicketStatus::Active]);
        Ticket::create(['reservation_id' => $reservations[1]->id, 'ticket_code' => 'TK-2', 'qr_code_hash' => hash('sha256', 'b'), 'status' => TicketStatus::Used, 'scanned_at' => now()]);

        $this->postJson("/api/orders/{$order->id}/cancel")->assertStatus(409);   // zeskanowanie jednego biletu blokuje anulowanie całości

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    /** @return array<string, array{OrderStatus}> */
    public static function nonCancellableStatuses(): array
    {
        return [
            'wygasłe' => [OrderStatus::Expired],
            'anulowane przed płatnością' => [OrderStatus::CancelledBeforePayment],
            'spóźniona wpłata' => [OrderStatus::LatePaymentRefund],
            'zwrot zlecony' => [OrderStatus::CancelledRefundOrdered],
            'zwrot zrealizowany' => [OrderStatus::RefundCompleted],
            'zwrot nieudany' => [OrderStatus::RefundFailed],
            'zrealizowane' => [OrderStatus::Completed],
        ];
    }

    #[DataProvider('nonCancellableStatuses')]
    public function test_r5_other_statuses_return_409(OrderStatus $status): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder($status, $user, $screening, $this->seatIds($screening, 1));

        $this->postJson("/api/orders/{$order->id}/cancel")->assertStatus(409);

        $this->assertSame($status, $order->fresh()->status);
        $this->assertSame(0, Refund::count());
    }

    public function test_cancelling_twice_is_safe(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder(OrderStatus::Paid, $user, $screening, $this->seatIds($screening, 1));

        $this->postJson("/api/orders/{$order->id}/cancel")->assertOk();
        $this->postJson("/api/orders/{$order->id}/cancel")->assertStatus(409);

        $this->assertSame(1, Refund::count());
        $this->assertSame(1, Payment::where('status', PaymentStatus::Approved)->count());
    }

    public function test_only_clients_can_cancel(): void
    {
        $this->postJson('/api/orders/1/cancel')->assertUnauthorized();
        $this->actingAsClient(User::factory()->admin()->create());
        $this->postJson('/api/orders/1/cancel')->assertForbidden();
    }
}
