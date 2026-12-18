<?php

namespace Tests\Feature\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 4.4: LISTA (akcje zamówienia) i PONOWIENIE PŁATNOŚCI; FR-RES-12, FR-PAY-04, NFR-BEZ-07. */
class ListAndRetryPaymentTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
    }

    /** @return array<string, array{OrderStatus, int, int, list<string>}> status, utworzone N min temu, start seansu za N min, akcje */
    public static function actionsTable(): array
    {
        return [
            'oczekujące w terminie' => [OrderStatus::PendingPayment, 5, 600, ['retry_payment', 'cancel']],
            'oczekujące, 14:59 od utworzenia' => [OrderStatus::PendingPayment, 15, 600, ['cancel']],    // utworzone dokładnie 15 min temu → bez ponowienia
            'oczekujące po terminie (przed wygaśnięciem)' => [OrderStatus::PendingPayment, 16, 600, ['cancel']],
            'opłacone, seans za 3 h' => [OrderStatus::Paid, 20, 180, ['cancel', 'download_tickets']],
            'opłacone, seans za 60 min' => [OrderStatus::Paid, 20, 60, ['cancel', 'download_tickets']],
            'opłacone, seans za 59 min' => [OrderStatus::Paid, 20, 59, ['download_tickets']],
            'zrealizowane' => [OrderStatus::Completed, 600, 300, ['download_tickets']],
            'wygasłe' => [OrderStatus::Expired, 30, 600, []],
            'anulowane (zwrot zlecony)' => [OrderStatus::CancelledRefundOrdered, 30, 600, []],
            'spóźniona wpłata' => [OrderStatus::LatePaymentRefund, 30, 600, []],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('actionsTable')]
    public function test_actions_per_status(OrderStatus $status, int $createdMinutesAgo, int $startsInMinutes, array $expected): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats(start: CarbonImmutable::now()->addMinutes($startsInMinutes));
        $this->makeOrder($status, $user, $screening, $this->seatIds($screening, 1), CarbonImmutable::now()->subMinutes($createdMinutesAgo));

        $actions = array_column($this->getJson('/api/orders')->assertOk()->json('data.0.actions'), 'code');

        $this->assertSame($expected, $actions);
    }

    public function test_lists_only_own_orders_newest_first_with_documented_fields(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats(3, 5);
        $old = $this->makeOrder(OrderStatus::Completed, $user, $screening, $this->seatIds($screening, 1, 0), CarbonImmutable::now()->subDays(2));
        $new = $this->makeOrder(OrderStatus::Paid, $user, $screening, $this->seatIds($screening, 2, 1), CarbonImmutable::now()->subHour());
        $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $screening, $this->seatIds($screening, 1, 4));

        $response = $this->getJson('/api/orders')->assertOk();

        $this->assertSame([$new->id, $old->id], array_column($response->json('data'), 'id'));
        $response->assertJsonPath('data.0.orderNumber', $new->order_number)
            ->assertJsonPath('data.0.status', 'paid')
            ->assertJsonPath('data.0.statusLabel', 'Opłacone')
            ->assertJsonPath('data.0.amountPln', '50.00')
            ->assertJsonPath('data.0.refundStatus', null)
            ->assertJsonStructure(['data' => [['id', 'orderNumber', 'status', 'statusLabel', 'createdAt', 'expiresAt', 'paymentDeadline', 'amountPln',
                'screening' => ['id', 'startsAt', 'endsAt', 'hall' => ['name'], 'movie' => ['title']],
                'seats' => [['reservationId', 'seatId', 'rowLabel', 'seatNumber', 'zoneCode', 'unitPricePln']],
                'refundStatus', 'refundStatusLabel', 'actions']]]);
    }

    public function test_refund_status_is_shown_and_double_payment_refund_is_secondary(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder(OrderStatus::CancelledRefundOrdered, $user, $screening, $this->seatIds($screening, 1));
        $second = Payment::create([
            'order_id' => $order->id, 'p24_session_id' => 'sess-2', 'p24_order_id' => 777, 'amount_pln' => '25.00',
            'status' => PaymentStatus::Approved, 'created_at' => now(), 'approved_at' => now(), 'notification_count' => 1,
        ]);
        Refund::create(['payment_id' => $second->id, 'reason' => RefundReason::DoublePayment, 'status' => RefundStatus::Completed, 'attempt_count' => 1]);
        Refund::create(['payment_id' => $this->paymentOf($order)->id, 'reason' => RefundReason::ClientCancellation, 'status' => RefundStatus::Ordered, 'attempt_count' => 0]);

        $this->getJson("/api/orders/{$order->id}")->assertOk()
            ->assertJsonPath('data.refundStatus', 'ordered')
            ->assertJsonPath('data.refundStatusLabel', 'Zlecony');
    }

    public function test_show_returns_own_order_for_the_payment_result_page(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $own = $this->makeOrder(OrderStatus::Paid, $user, $screening, $this->seatIds($screening, 1, 0));
        $foreign = $this->makeOrder(OrderStatus::Paid, User::factory()->create(), $screening, $this->seatIds($screening, 1, 1));

        $this->getJson("/api/orders/{$own->id}")->assertOk()->assertJsonPath('data.status', 'paid');
        $this->getJson("/api/orders/{$foreign->id}")->assertForbidden();
        $this->getJson('/api/orders/999999')->assertNotFound();
    }

    public function test_list_uses_constant_number_of_queries(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats(3, 5);
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/orders')->assertOk();

            return count(DB::getQueryLog());
        };

        $this->makeOrder(OrderStatus::Paid, $user, $screening, $this->seatIds($screening, 1, 0));
        $one = $count();
        foreach ([1, 2, 3, 4] as $i) {
            $this->makeOrder(OrderStatus::Paid, $user, $screening, $this->seatIds($screening, 1, $i));
        }

        $this->assertSame($one, $count());   // NFR-WYD-06
    }

    // ---- PONOWIENIE PŁATNOŚCI ---------------------------------------------------------

    public function test_retry_abandons_previous_attempt_and_registers_a_new_one(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder(OrderStatus::PendingPayment, $user, $screening, $this->seatIds($screening, 2), CarbonImmutable::now()->subMinutes(14)->subSeconds(59));
        $first = $this->paymentOf($order);

        $this->postJson("/api/orders/{$order->id}/payments")->assertCreated()
            ->assertJsonPath('data.paymentError', null)
            ->assertJsonPath('data.order.status', 'pending_payment');

        $this->assertSame(PaymentStatus::Abandoned, $first->fresh()->status);   // Z1
        $second = Payment::where('order_id', $order->id)->where('status', PaymentStatus::Started)->firstOrFail();
        $this->assertNotSame($first->p24_session_id, $second->p24_session_id);
        $this->assertSame('50.00', $second->amount_pln);
        $this->assertSame(5000, $this->gateway()->registrations[0]->amountGrosze);
    }

    public function test_retry_is_refused_after_15_minutes_and_for_wrong_status(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats(3, 5);
        $late = $this->makeOrder(OrderStatus::PendingPayment, $user, $screening, $this->seatIds($screening, 1, 0), CarbonImmutable::now()->subMinutes(15));
        $paid = $this->makeOrder(OrderStatus::Paid, $user, $screening, $this->seatIds($screening, 1, 1));
        $expired = $this->makeOrder(OrderStatus::Expired, $user, $screening, $this->seatIds($screening, 1, 2));

        foreach ([$late, $paid, $expired] as $order) {
            $this->postJson("/api/orders/{$order->id}/payments")->assertStatus(409);
            $this->assertSame(1, Payment::where('order_id', $order->id)->count());   // nie powstała nowa płatność
        }
        $this->assertCount(0, $this->gateway()->registrations);
    }

    public function test_retry_foreign_order_returns_403(): void
    {
        $screening = $this->screeningWithSeats();
        $foreign = $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $this->actingAsClient();

        $this->postJson("/api/orders/{$foreign->id}/payments")->assertForbidden();
        $this->postJson('/api/orders/999999/payments')->assertNotFound();
        $this->assertSame(1, Order::count());
    }
}
