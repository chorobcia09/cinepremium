<?php

namespace Tests\Feature\Orders;

use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Events\OrderPaid;
use App\Jobs\ExecuteRefundJob;
use App\Mail\LatePaymentMail;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Payment\PaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 5.2: tablica decyzyjna Reg1–Reg8, idempotencja (Z2), podpis, IP i kwota (NFR-BEZ-06). */
class PaymentNotificationTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        Event::fake([OrderPaid::class]);
        Bus::fake([ExecuteRefundJob::class]);
        Mail::fake();
    }

    /** @return array<string, array{OrderStatus, bool, bool, OrderStatus, ?RefundReason, ReservationStatus, bool}> */
    public static function decisionTable(): array
    {
        $reserved = ReservationStatus::Reserved;
        $cancelled = ReservationStatus::Cancelled;

        return [
            //                                  status zamówienia,                 w terminie, miejsce zajęte, status po,                   zwrot,                              rezerwacje, OrderPaid
            'Reg1 oczekujące, w terminie' => [OrderStatus::PendingPayment, true, false, OrderStatus::Paid, null, $reserved, true],
            'Reg2 oczekujące, po terminie' => [OrderStatus::PendingPayment, false, false, OrderStatus::LatePaymentRefund, RefundReason::LatePayment, $cancelled, false],
            'Reg3 wygasłe, w terminie, miejsca wolne' => [OrderStatus::Expired, true, false, OrderStatus::Paid, null, $reserved, true],
            'Reg4 wygasłe, w terminie, miejsce zajęte' => [OrderStatus::Expired, true, true, OrderStatus::LatePaymentRefund, RefundReason::LatePayment, $cancelled, false],
            'Reg5 wygasłe, po terminie' => [OrderStatus::Expired, false, false, OrderStatus::LatePaymentRefund, RefundReason::LatePayment, $cancelled, false],
            'Reg6 opłacone (podwójna wpłata)' => [OrderStatus::Paid, true, false, OrderStatus::Paid, RefundReason::DoublePayment, $reserved, false],
            'Reg7 anulowane przed płatnością' => [OrderStatus::CancelledBeforePayment, true, false, OrderStatus::CancelledBeforePayment, RefundReason::ClientCancellation, $cancelled, false],
            'Reg8 zrealizowane' => [OrderStatus::Completed, true, false, OrderStatus::Completed, RefundReason::DoublePayment, $reserved, false],
            'Reg8 spóźniona wpłata – do zwrotu' => [OrderStatus::LatePaymentRefund, true, false, OrderStatus::LatePaymentRefund, RefundReason::DoublePayment, $cancelled, false],
            'Reg8 anulowane (zwrot zlecony)' => [OrderStatus::CancelledRefundOrdered, true, false, OrderStatus::CancelledRefundOrdered, RefundReason::DoublePayment, $cancelled, false],
        ];
    }

    #[DataProvider('decisionTable')]
    public function test_decision_table(OrderStatus $from, bool $inTime, bool $seatTaken, OrderStatus $expected, ?RefundReason $refundReason, ReservationStatus $reservations, bool $paidEvent): void
    {
        $user = User::factory()->create();
        $screening = $this->screeningWithSeats();
        $ids = $this->seatIds($screening, 2);
        $order = $this->makeOrder($from, $user, $screening, $ids);

        // Reg8 / Reg6 / Reg7: nowa (druga) płatność, której dotyczy powiadomienie; w pozostałych przypadkach pierwsza.
        $payment = $this->paymentOf($order);
        if (in_array($from, [OrderStatus::Paid, OrderStatus::Completed, OrderStatus::LatePaymentRefund, OrderStatus::CancelledRefundOrdered], true)) {
            $payment = Payment::create([
                'order_id' => $order->id, 'p24_session_id' => 'sess-second', 'amount_pln' => '50.00',
                'status' => PaymentStatus::Started, 'created_at' => $order->created_at, 'notification_count' => 0,
            ]);
        }
        if ($seatTaken) {
            $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, [$ids[1]]);
        }

        $approvedAt = $order->created_at->addMinutes(15)->addSeconds($inTime ? 0 : 1);   // granica: dokładnie 15:00 jest w terminie
        $this->notifyPayment($payment, $approvedAt)->assertOk();

        $this->assertSame($expected, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Approved, $payment->fresh()->status);
        $this->assertSame(1, $payment->fresh()->notification_count);
        $this->assertTrue($payment->fresh()->approved_at->equalTo($approvedAt));
        $this->assertSame(123456789, $payment->fresh()->p24_order_id);

        $refund = Refund::where('payment_id', $payment->id)->first();
        $this->assertSame($refundReason, $refund?->reason);
        if ($refund !== null) {
            $this->assertSame(RefundStatus::Ordered, $refund->status);
            Bus::assertDispatched(ExecuteRefundJob::class, fn ($job) => $job->refundId === $refund->id);
        } else {
            Bus::assertNotDispatched(ExecuteRefundJob::class);
        }

        $this->assertSame([$reservations], Reservation::where('order_id', $order->id)->pluck('status')->unique()->values()->all());
        $paidEvent ? Event::assertDispatched(OrderPaid::class) : Event::assertNotDispatched(OrderPaid::class);

        // A5: wpis historii ze źródłem „Przelewy24” tylko wtedy, gdy status zamówienia się zmienił
        $changed = $from !== $expected;
        $last = OrderStatusHistory::where('order_id', $order->id)->orderByDesc('id')->first();
        $this->assertSame($changed ? ChangeSource::P24 : null, $last?->changed_by);

        // e-mail do klienta tylko przy spóźnionej wpłacie (A2)
        $expected === OrderStatus::LatePaymentRefund && $from !== OrderStatus::LatePaymentRefund
            ? Mail::assertQueued(LatePaymentMail::class, fn ($m) => $m->hasTo($user->email))
            : Mail::assertNotQueued(LatePaymentMail::class);
    }

    public function test_paying_an_old_abandoned_link_still_pays_the_order_and_abandons_other_attempts(): void
    {
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $old = $this->paymentOf($order);
        $old->update(['status' => PaymentStatus::Abandoned]);
        $current = Payment::create([
            'order_id' => $order->id, 'p24_session_id' => 'sess-current', 'amount_pln' => '25.00',
            'status' => PaymentStatus::Started, 'created_at' => $order->created_at, 'notification_count' => 0,
        ]);

        $this->notifyPayment($old, $order->created_at->addMinutes(3))->assertOk();   // klient zapłacił przez stary link

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Abandoned, $current->fresh()->status);   // A1: inne Rozpoczęta → Porzucona
        Event::assertDispatched(OrderPaid::class);
    }

    public function test_repeated_notification_is_idempotent(): void
    {
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $payment = $this->paymentOf($order);
        $approvedAt = $order->created_at->addMinutes(2);

        $this->notifyPayment($payment, $approvedAt)->assertOk();
        $this->notifyPayment($payment, $approvedAt)->assertOk();
        $this->notifyPayment($payment, $approvedAt)->assertOk();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(3, $payment->fresh()->notification_count);   // Z2
        Event::assertDispatchedTimes(OrderPaid::class, 1);               // bez duplikatów sygnału (NFR-ROZ-02)
        $this->assertSame(0, Refund::count());
        $this->assertSame(1, OrderStatusHistory::where('order_id', $order->id)->count());   // tylko jedna zmiana statusu
    }

    public function test_non_success_status_marks_payment_failed_and_leaves_order_untouched(): void
    {
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $payment = $this->paymentOf($order);

        $this->notifyPayment($payment, $order->created_at->addMinutes(2), status: 'failed')->assertOk();

        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
        $this->assertSame(OrderStatus::PendingPayment, $order->fresh()->status);
        Event::assertNotDispatched(OrderPaid::class);
    }

    public function test_notification_rejected_for_bad_signature_ip_session_amount_or_missing_fields(): void
    {
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $payment = $this->paymentOf($order);
        $at = $order->created_at->addMinutes(2);

        $this->notifyPayment($payment, $at, override: ['sign' => str_repeat('a', 96)])->assertStatus(400);                 // błędny podpis
        $this->notifyPayment($payment, $at, override: ['status' => 'success', 'amount' => 1])->assertStatus(400);          // zmieniona kwota → podpis nie pasuje
        $this->notifyPayment($payment, $at, ip: '203.0.113.9')->assertStatus(400);                                          // IP spoza operatora
        $this->notifyPayment($payment, $at, override: ['sessionId' => 'nieznana'])->assertStatus(400);                      // nieznana sesja (podpis nie pasuje)
        $this->notifyPayment($payment, $at, amount: 100)->assertStatus(400);                                                // poprawny podpis, ale kwota ≠ płatność
        $this->postJson('/api/payments/p24/notification', ['sessionId' => $payment->p24_session_id])->assertStatus(400);   // brak pól

        $this->assertSame(PaymentStatus::Started, $payment->fresh()->status);
        $this->assertSame(OrderStatus::PendingPayment, $order->fresh()->status);
        $this->assertSame(0, $payment->fresh()->notification_count);
    }

    public function test_approval_time_with_a_timezone_offset_is_stored_as_the_same_instant(): void
    {
        $screening = $this->screeningWithSeats();
        $order = $this->makeOrder(OrderStatus::PendingPayment, User::factory()->create(), $screening, $this->seatIds($screening, 1));
        $payment = $this->paymentOf($order);
        $approvedAt = $order->created_at->addMinutes(14);   // w terminie
        $payload = $this->gateway()->buildPaymentNotification($payment->p24_session_id, 123456789, $payment->amountInGrosze(), $approvedAt);
        $payload['approvedAt'] = $approvedAt->setTimezone('Europe/Warsaw')->format('Y-m-d\TH:i:sP');   // np. 2027-03-10T13:14:00+01:00
        // podpis obejmuje czas, więc przeliczamy go dla zmienionego zapisu
        $signed = $this->gateway()->buildPaymentNotification($payment->p24_session_id, 123456789, $payment->amountInGrosze(), $approvedAt);
        $this->assertNotSame($signed['approvedAt'], $payload['approvedAt']);

        $this->app->make(PaymentService::class)->applyNotification($payload);

        $this->assertTrue($payment->fresh()->approved_at->equalTo($approvedAt));   // ten sam moment, nie czas ścienny z przesunięcia
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_properly_signed_notification_for_unknown_session_is_rejected(): void
    {
        $payload = $this->gateway()->buildPaymentNotification('nie-ma-takiej-sesji', 1, 2500, CarbonImmutable::now());

        $this->postJson('/api/payments/p24/notification', $payload)->assertStatus(400);
    }

    public function test_webhook_is_not_subject_to_the_60_per_minute_api_limit(): void
    {
        for ($i = 0; $i < 70; $i++) {
            $this->postJson('/api/payments/p24/notification', [])->assertStatus(400);   // nigdy 429
        }
    }
}
