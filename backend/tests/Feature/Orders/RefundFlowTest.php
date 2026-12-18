<?php

namespace Tests\Feature\Orders;

use App\Contracts\PaymentGateway;
use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Jobs\ExecuteRefundJob;
use App\Mail\RefundCompletedMail;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Refund;
use App\Models\User;
use App\Services\Payment\RefundService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 5.4: WYKONANIE ZWROTU (3 próby, Z5), POWIADOMIENIE O ZWROCIE, ZWROT NIEUDANY; FR-PAY-08. */
class RefundFlowTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        Bus::fake([ExecuteRefundJob::class]);
        Mail::fake();
    }

    private function orderedRefund(OrderStatus $orderStatus = OrderStatus::CancelledRefundOrdered, RefundReason $reason = RefundReason::ClientCancellation, ?User $user = null): Refund
    {
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder($orderStatus, $user ?? User::factory()->create(), $screening, $this->seatIds($screening, 2));

        return Refund::create(['payment_id' => $this->paymentOf($order)->id, 'reason' => $reason, 'status' => RefundStatus::Ordered, 'attempt_count' => 0]);
    }

    private function orderOf(Refund $refund): Order
    {
        return Order::findOrFail($refund->payment()->value('order_id'));
    }

    private function notifyRefund(Refund $refund, string $status = 'success', array $override = [], string $ip = '127.0.0.1')
    {
        $payload = $this->gateway()->buildRefundNotification($refund->id, 'p24-refund-'.$refund->id, $status);

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/refunds/p24/notification', array_merge($payload, $override));
    }

    // ---- WYKONANIE ZWROTU -------------------------------------------------------------

    public function test_accepted_refund_request_waits_for_notification(): void
    {
        $refund = $this->orderedRefund();

        app(RefundService::class)->executeRefund($refund->id);

        $this->assertSame(1, $refund->fresh()->attempt_count);
        $this->assertSame(RefundStatus::Ordered, $refund->fresh()->status);
        $request = $this->gateway()->refundRequests[0];
        $this->assertSame($refund->id, $request->refundId);
        $this->assertSame(5000, $request->amountGrosze);                     // pełna kwota wpłaty (FR-PAY-08)
        $this->assertSame($refund->payment()->value('p24_order_id'), $request->p24OrderId);
        Bus::assertNotDispatched(ExecuteRefundJob::class);
    }

    public function test_rejected_requests_are_retried_after_five_minutes_and_fail_after_three_attempts(): void
    {
        $refund = $this->orderedRefund();
        $order = $this->orderOf($refund);
        $this->gateway()->rejectRefunds();
        $service = app(RefundService::class);

        $service->executeRefund($refund->id);
        $service->executeRefund($refund->id);

        $this->assertSame(RefundStatus::Ordered, $refund->fresh()->status);
        Bus::assertDispatchedTimes(ExecuteRefundJob::class, 2);
        Bus::assertDispatched(ExecuteRefundJob::class, fn (ExecuteRefundJob $job) => $job->delay->equalTo(CarbonImmutable::now()->addMinutes(5)));

        $service->executeRefund($refund->id);   // trzecia próba (Z5) kończy się niepowodzeniem

        $this->assertSame(3, $refund->fresh()->attempt_count);
        $this->assertSame(RefundStatus::Failed, $refund->fresh()->status);
        $this->assertSame(OrderStatus::RefundFailed, $order->fresh()->status);
        $this->assertSame(ChangeSource::System, OrderStatusHistory::where('order_id', $order->id)->latest('id')->first()->changed_by);
        Bus::assertDispatchedTimes(ExecuteRefundJob::class, 2);   // brak czwartej próby

        $service->executeRefund($refund->id);                      // zadanie uruchomione ponownie nic nie robi
        $this->assertSame(3, $refund->fresh()->attempt_count);
        $this->assertCount(3, $this->gateway()->refundRequests);
    }

    public function test_gateway_exception_counts_as_no_response(): void
    {
        $refund = $this->orderedRefund();
        $this->mock(PaymentGateway::class, fn ($m) => $m->shouldReceive('requestRefund')->andThrow(new RuntimeException('timeout')));

        app(RefundService::class)->executeRefund($refund->id);

        $this->assertSame(1, $refund->fresh()->attempt_count);
        Bus::assertDispatchedTimes(ExecuteRefundJob::class, 1);   // zaplanowano ponowienie
    }

    public function test_finished_refunds_are_not_executed_again(): void
    {
        $refund = $this->orderedRefund();
        $refund->update(['status' => RefundStatus::Completed]);

        app(RefundService::class)->executeRefund($refund->id);
        app(RefundService::class)->executeRefund(999999);

        $this->assertCount(0, $this->gateway()->refundRequests);
    }

    // ---- POWIADOMIENIE O ZWROCIE ------------------------------------------------------

    public function test_success_notification_completes_refund_and_order_and_sends_confirmation_once(): void
    {
        $user = User::factory()->create();
        $refund = $this->orderedRefund(user: $user);
        $order = $this->orderOf($refund);

        $this->notifyRefund($refund)->assertOk();
        $this->notifyRefund($refund)->assertOk();   // powtórzone powiadomienie: 200 bez zmian (NFR-ROZ-02)

        $refund->refresh();
        $this->assertSame(RefundStatus::Completed, $refund->status);
        $this->assertSame('p24-refund-'.$refund->id, $refund->p24_refund_id);
        $this->assertTrue($refund->completed_at->equalTo(CarbonImmutable::now()));
        $this->assertSame(OrderStatus::RefundCompleted, $order->fresh()->status);
        $this->assertSame(ChangeSource::P24, OrderStatusHistory::where('order_id', $order->id)->latest('id')->first()->changed_by);
        Mail::assertQueued(RefundCompletedMail::class, 1);
        Mail::assertQueued(RefundCompletedMail::class, fn ($m) => $m->hasTo($user->email) && $m->amountPln === '50.00' && $m->orderNumber === $order->order_number);
    }

    public function test_late_payment_refund_order_also_ends_as_refund_completed(): void
    {
        $refund = $this->orderedRefund(OrderStatus::LatePaymentRefund, RefundReason::LatePayment);

        $this->notifyRefund($refund)->assertOk();

        $this->assertSame(OrderStatus::RefundCompleted, $this->orderOf($refund)->status);
    }

    public function test_double_payment_refund_does_not_change_order_status(): void
    {
        $refund = $this->orderedRefund(OrderStatus::Paid, RefundReason::DoublePayment);

        $this->notifyRefund($refund)->assertOk();

        $this->assertSame(RefundStatus::Completed, $refund->fresh()->status);
        $this->assertSame(OrderStatus::Paid, $this->orderOf($refund)->status);   // Z4
        Mail::assertQueued(RefundCompletedMail::class, 1);
    }

    public function test_rejected_notification_marks_refund_and_order_failed(): void
    {
        $refund = $this->orderedRefund();

        $this->notifyRefund($refund, 'failed')->assertOk();

        $this->assertSame(RefundStatus::Failed, $refund->fresh()->status);
        $this->assertSame(OrderStatus::RefundFailed, $this->orderOf($refund)->status);
        $this->assertSame(ChangeSource::P24, OrderStatusHistory::where('order_id', $this->orderOf($refund)->id)->latest('id')->first()->changed_by);
        Mail::assertNothingQueued();
    }

    public function test_refund_notification_security(): void
    {
        $refund = $this->orderedRefund();

        $this->notifyRefund($refund, override: ['sign' => str_repeat('b', 96)])->assertStatus(400);
        $this->notifyRefund($refund, ip: '203.0.113.9')->assertStatus(400);
        $this->notifyRefund($refund, override: ['status' => 'failed'])->assertStatus(400);   // zmiana pola → podpis nie pasuje
        $this->postJson('/api/refunds/p24/notification', $this->gateway()->buildRefundNotification(999999, 'x'))->assertStatus(400);
        $this->postJson('/api/refunds/p24/notification', [])->assertStatus(400);

        $this->assertSame(RefundStatus::Ordered, $refund->fresh()->status);
    }

    // ---- ROZLICZENIE RĘCZNE I RĘCZNY ZWROT --------------------------------------------

    public function test_admin_settles_failed_refund_manually(): void
    {
        $refund = $this->orderedRefund();
        $this->notifyRefund($refund, 'failed')->assertOk();
        $admin = $this->actingAsClient(User::factory()->admin()->create());

        $this->postJson("/api/admin/refunds/{$refund->id}/settle")->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.statusLabel', 'Zrealizowany');

        $this->assertSame(RefundStatus::Completed, $refund->fresh()->status);
        $this->assertNotNull($refund->fresh()->completed_at);
        $this->assertSame(OrderStatus::RefundCompleted, $this->orderOf($refund)->status);
        $this->assertSame(ChangeSource::Admin, OrderStatusHistory::where('order_id', $this->orderOf($refund)->id)->latest('id')->first()->changed_by);
        $this->assertTrue($admin->is_active);
    }

    public function test_settle_requires_failed_status_admin_role_and_existing_refund(): void
    {
        $refund = $this->orderedRefund();
        $this->actingAsClient(User::factory()->admin()->create());

        $this->postJson("/api/admin/refunds/{$refund->id}/settle")->assertStatus(409)->assertJsonPath('message', 'Zwrot nie ma statusu Nieudany.');
        $this->postJson('/api/admin/refunds/999999/settle')->assertNotFound();

        $this->actingAsClient();
        $this->postJson("/api/admin/refunds/{$refund->id}/settle")->assertForbidden();
        $this->assertSame(RefundStatus::Ordered, $refund->fresh()->status);
    }

    public function test_admin_manual_refund_cancels_a_paid_order(): void
    {
        $user = User::factory()->create();
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder(OrderStatus::Paid, $user, $screening, $this->seatIds($screening, 1));
        $this->actingAsClient(User::factory()->admin()->create());

        $this->postJson("/api/admin/orders/{$order->id}/refund")->assertOk()->assertJsonPath('data.status', 'cancelled_refund_ordered');

        $refund = Refund::firstOrFail();
        $this->assertSame(RefundReason::AdminManual, $refund->reason);
        $this->assertSame(ChangeSource::Admin, OrderStatusHistory::where('order_id', $order->id)->latest('id')->first()->changed_by);
        Bus::assertDispatched(ExecuteRefundJob::class, fn ($job) => $job->refundId === $refund->id);
    }

    public function test_admin_manual_refund_requires_paid_order_and_admin_role(): void
    {
        $screening = $this->screeningWithSeats();
        $pending = $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $this->actingAsClient(User::factory()->admin()->create());

        $this->postJson("/api/admin/orders/{$pending->id}/refund")->assertStatus(409)->assertJsonPath('message', 'Zamówienie nie jest opłacone.');
        $this->postJson('/api/admin/orders/999999/refund')->assertNotFound();

        $this->actingAsClient(User::factory()->entryStaff()->create());
        $this->postJson("/api/admin/orders/{$pending->id}/refund")->assertForbidden();
        $this->assertSame(0, Refund::count());
    }
}
