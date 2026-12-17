<?php

namespace Tests\Feature\Orders;

use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Events\OrderCancelled;
use App\Jobs\ExecuteRefundJob;
use App\Mail\ScreeningCancelledMail;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Payment\RefundService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 5.4: REJESTR ZAMÓWIEŃ (FR-ADM-05) i ODWOŁANIE SEANSU (FR-ADM-04). */
class AdminRegistryAndScreeningCancelTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        Bus::fake([ExecuteRefundJob::class]);
        Mail::fake();
        Event::fake([OrderCancelled::class]);
    }

    public function test_registry_lists_orders_with_payments_refunds_and_alerts_without_personal_data(): void
    {
        $screening = $this->screeningWithSeats(3, 5);
        $older = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $screening, $this->seatIds($screening, 2, 0), CarbonImmutable::now()->subDays(1));
        $failed = $this->makeOrder(OrderStatus::RefundFailed, User::factory()->create(), $screening, $this->seatIds($screening, 1, 2), CarbonImmutable::now()->subHours(2));
        $refund = Refund::create(['payment_id' => $this->paymentOf($failed)->id, 'reason' => RefundReason::ClientCancellation, 'status' => RefundStatus::Failed, 'attempt_count' => 3]);
        $this->actingAsClient(User::factory()->admin()->create());

        $response = $this->getJson('/api/admin/orders')->assertOk();

        $this->assertSame([$failed->id, $older->id], array_column($response->json('data'), 'id'));   // malejąco wg created_at
        $response->assertJsonPath('data.0.amountPln', '25.00')
            ->assertJsonPath('data.0.payments.0.refund.status', 'failed')
            ->assertJsonPath('data.0.payments.0.refund.attemptCount', 3)
            ->assertJsonPath('data.1.payments.0.status', 'approved')
            ->assertJsonPath('data.1.payments.0.refund', null)
            ->assertJsonPath('alerts.0.refundId', $refund->id)
            ->assertJsonPath('alerts.0.orderNumber', $failed->order_number)
            ->assertJsonStructure(['meta' => ['current_page', 'total'], 'links']);
        $this->assertStringNotContainsString('@', $response->getContent());   // brak e-maili klientów (NFR-DAN-01)
    }

    public function test_registry_is_admin_only_and_uses_constant_number_of_queries(): void
    {
        $screening = $this->screeningWithSeats(3, 5);
        $this->actingAsClient();
        $this->getJson('/api/admin/orders')->assertForbidden();

        $this->actingAsClient(User::factory()->admin()->create());
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/admin/orders')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $screening, $this->seatIds($screening, 1, 0));
        $one = $count();
        foreach ([1, 2, 3] as $i) {
            $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $screening, $this->seatIds($screening, 1, $i));
        }

        $this->assertSame($one, $count());
    }

    public function test_cancelled_screening_cancels_pending_and_refunds_paid_orders(): void
    {
        $screening = $this->screeningWithSeats(3, 5);
        $other = $this->screeningWithSeats();
        $pendingUser = User::factory()->create();
        $paidUser = User::factory()->create();
        $pending = $this->makeOrder(OrderStatus::PendingPayment, $pendingUser, $screening, $this->seatIds($screening, 1, 0));
        $paid = $this->makeOrder(OrderStatus::Paid, $paidUser, $screening, $this->seatIds($screening, 2, 1));
        $expired = $this->makeOrder(OrderStatus::Expired, User::factory()->create(), $screening, $this->seatIds($screening, 1, 3));
        $untouched = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $other, $this->seatIds($other, 1));
        $screening->update(['status' => 'cancelled']);

        app(RefundService::class)->handleScreeningCancelled($screening->fresh());

        // Oczekujące → Anulowane przed płatnością, bez zwrotu
        $this->assertSame(OrderStatus::CancelledBeforePayment, $pending->fresh()->status);
        $this->assertSame(PaymentStatus::Abandoned, $this->paymentOf($pending)->status);
        // Opłacone → Anulowane (Zwrot zlecony) ze zwrotem Odwołanie_seansu
        $this->assertSame(OrderStatus::CancelledRefundOrdered, $paid->fresh()->status);
        $refund = Refund::firstOrFail();
        $this->assertSame(RefundReason::ScreeningCancelled, $refund->reason);
        $this->assertSame($this->paymentOf($paid)->id, $refund->payment_id);
        $this->assertSame([ReservationStatus::Cancelled], Reservation::where('order_id', $paid->id)->pluck('status')->unique()->values()->all());
        $this->assertSame(ChangeSource::Admin, OrderStatusHistory::where('order_id', $paid->id)->latest('id')->first()->changed_by);
        Event::assertDispatchedTimes(OrderCancelled::class, 1);
        Bus::assertDispatchedTimes(ExecuteRefundJob::class, 1);
        // inne statusy i inne seanse bez zmian
        $this->assertSame(OrderStatus::Expired, $expired->fresh()->status);
        $this->assertSame(OrderStatus::Paid, $untouched->fresh()->status);

        // e-mail do klienta o odwołaniu (FR-ADM-04) – z informacją o zwrocie tylko dla opłaconego
        Mail::assertQueued(ScreeningCancelledMail::class, 2);
        Mail::assertQueued(ScreeningCancelledMail::class, fn ($m) => $m->hasTo($paidUser->email) && $m->refundOrdered && $m->orderNumber === $paid->order_number);
        Mail::assertQueued(ScreeningCancelledMail::class, fn ($m) => $m->hasTo($pendingUser->email) && ! $m->refundOrdered);
    }

    public function test_screening_cancellation_is_idempotent(): void
    {
        $screening = $this->screeningWithSeats();
        $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $screening->update(['status' => 'cancelled']);
        $service = app(RefundService::class);

        $service->handleScreeningCancelled($screening->fresh());
        $service->handleScreeningCancelled($screening->fresh());

        $this->assertSame(1, Refund::count());
        $this->assertSame(1, Order::where('status', OrderStatus::CancelledRefundOrdered)->count());
        Mail::assertQueued(ScreeningCancelledMail::class, 1);
    }
}
