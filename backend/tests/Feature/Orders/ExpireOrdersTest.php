<?php

namespace Tests\Feature\Orders;

use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Jobs\ExpireOrdersJob;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Payment\OrderExpiryService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 5.3 Wygaszanie zamówień; FR-PAY-05, FR-TCK-02. */
class ExpireOrdersTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
    }

    public function test_pending_order_expires_after_17_minutes_and_releases_seats(): void
    {
        $screening = $this->screeningWithSeats();
        $ids = $this->seatIds($screening, 2);
        $order = $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $ids, CarbonImmutable::now()->subMinutes(17));

        $this->assertSame(1, app(OrderExpiryService::class)->expirePending());

        $this->assertSame(OrderStatus::Expired, $order->fresh()->status);
        $this->assertSame([ReservationStatus::Cancelled], Reservation::where('order_id', $order->id)->pluck('status')->unique()->values()->all());
        $this->assertSame(PaymentStatus::Abandoned, $this->paymentOf($order)->status);
        $this->assertSame(ChangeSource::System, OrderStatusHistory::where('order_id', $order->id)->latest('id')->first()->changed_by);

        // miejsca ponownie w sprzedaży
        $this->actingAsClient();
        $this->postJson('/api/orders', ['screeningId' => $screening->id, 'seatIds' => $ids])->assertCreated();
    }

    public function test_order_is_not_expired_before_17_minutes(): void
    {
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $this->seatIds($screening, 1), CarbonImmutable::now()->subMinutes(16)->subSeconds(59));

        $this->assertSame(0, app(OrderExpiryService::class)->expirePending());

        $this->assertSame(OrderStatus::PendingPayment, $order->fresh()->status);
    }

    public function test_orders_in_other_statuses_are_left_alone(): void
    {
        $screening = $this->screeningWithSeats(3, 5);
        $old = CarbonImmutable::now()->subHour();
        $paid = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $screening, $this->seatIds($screening, 1, 0), $old);
        $cancelled = $this->makeOrder(OrderStatus::CancelledBeforePayment, User::factory()->create(), $screening, $this->seatIds($screening, 1, 1), $old);

        $this->assertSame(0, app(OrderExpiryService::class)->expirePending());

        $this->assertSame(OrderStatus::Paid, $paid->fresh()->status);
        $this->assertSame(OrderStatus::CancelledBeforePayment, $cancelled->fresh()->status);
    }

    public function test_paid_order_becomes_completed_after_the_screening_ends(): void
    {
        $ended = $this->screeningWithSeats(start: CarbonImmutable::now()->subHours(3));
        $running = $this->screeningWithSeats(start: CarbonImmutable::now()->subHour());   // 2 h seans, kończy się za godzinę
        $pending = $this->screeningWithSeats(start: CarbonImmutable::now()->subHours(3));
        $done = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $ended, $this->seatIds($ended, 1));
        $notYet = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $running, $this->seatIds($running, 1));
        $unpaid = $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $pending, $this->seatIds($pending, 1), CarbonImmutable::now()->subMinutes(5));

        $this->assertSame(1, app(OrderExpiryService::class)->completeFinished());

        $this->assertSame(OrderStatus::Completed, $done->fresh()->status);
        $this->assertSame(OrderStatus::Paid, $notYet->fresh()->status);
        $this->assertSame(OrderStatus::PendingPayment, $unpaid->fresh()->status);
        $this->assertSame(ChangeSource::System, OrderStatusHistory::where('order_id', $done->id)->latest('id')->first()->changed_by);
    }

    public function test_job_and_artisan_command_run_both_steps(): void
    {
        $screening = $this->screeningWithSeats(start: CarbonImmutable::now()->subHours(3));
        $expired = $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $this->seatIds($screening, 1, 0), CarbonImmutable::now()->subMinutes(20));
        $completed = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $screening, $this->seatIds($screening, 1, 1));

        dispatch_sync(new ExpireOrdersJob);
        $this->assertSame(OrderStatus::Expired, $expired->fresh()->status);
        $this->assertSame(OrderStatus::Completed, $completed->fresh()->status);

        $this->artisan('orders:expire')->assertSuccessful();
        $this->assertSame(1, Order::where('status', OrderStatus::Expired)->count());
    }

    public function test_job_is_scheduled_every_minute(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('orders:expire')->assertSuccessful();
    }
}
